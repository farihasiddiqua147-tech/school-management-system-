<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Student;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class StudentController extends Controller
{
    private function ensureSchoolAccess(Request $request): int
    {
        $user = $request->user();
        abort_unless($user->school_id && in_array($user->role, ['school_admin', 'teacher', 'accountant'], true), 403, 'A school account with the required role is required.');
        $school = $user->school;
        abort_unless($school && $school->status === 'active', 403, 'School is not active.');
        abort_unless($school->subscription && $school->subscription->isAccessible(), 403, 'School subscription is inactive or expired.');
        return (int) $user->school_id;
    }

    private function rules(int $schoolId, ?int $ignoreId = null): array
    {
        return [
            'admission_number' => ['sometimes', 'required', 'string', 'max:60', Rule::unique('students', 'admission_number')->where('school_id', $schoolId)->ignore($ignoreId)],
            'name' => ['sometimes', 'required', 'string', 'max:160'],
            'class_name' => ['sometimes', 'required', 'string', 'max:80'],
            'section' => ['sometimes', 'nullable', 'string', 'max:60'],
            'roll_number' => ['sometimes', 'nullable', 'string', 'max:40'],
            'date_of_birth' => ['sometimes', 'nullable', 'date', 'before:today'],
            'guardian_name' => ['sometimes', 'nullable', 'string', 'max:160'],
            'guardian_phone' => ['sometimes', 'nullable', 'string', 'max:40'],
            'status' => ['sometimes', Rule::in(['active', 'inactive', 'graduated', 'transferred'])],
        ];
    }

    public function index(Request $request): JsonResponse
    {
        $schoolId = $this->ensureSchoolAccess($request);
        $query = Student::where('school_id', $schoolId)->orderBy('name');
        if ($request->filled('status')) {
            $filters = $request->validate(['status' => ['string', Rule::in(['active', 'inactive', 'graduated', 'transferred'])]]);
            $query->where('status', $filters['status']);
        }
        if ($request->filled('class_name')) $query->where('class_name', $request->query('class_name'));
        if ($request->filled('search')) {
            $term = '%'.mb_strtolower((string) $request->query('search')).'%';
            $query->where(fn ($q) => $q->whereRaw('LOWER(name) LIKE ?', [$term])->orWhereRaw('LOWER(admission_number) LIKE ?', [$term]));
        }
        return response()->json($query->paginate(min(max((int) $request->query('per_page', 25), 1), 100)));
    }

    public function store(Request $request): JsonResponse
    {
        $schoolId = $this->ensureSchoolAccess($request);
        abort_unless(in_array($request->user()->role, ['school_admin', 'teacher'], true), 403, 'Your role cannot create student records.');
        $data = $request->validate(array_merge($this->rules($schoolId), ['admission_number' => ['required', 'string', 'max:60', Rule::unique('students', 'admission_number')->where('school_id', $schoolId)], 'name' => ['required', 'string', 'max:160'], 'class_name' => ['required', 'string', 'max:80']]));

        // Serialize student creation per school so concurrent requests cannot
        // both pass the plan limit check and overfill the subscription.
        $student = DB::transaction(function () use ($request, $schoolId, $data): Student {
            $school = $request->user()->school()->lockForUpdate()->firstOrFail();
            $plan = $school->subscription?->plan;
            if ($plan?->student_limit !== null && Student::where('school_id', $schoolId)->where('status', 'active')->count() >= $plan->student_limit) {
                abort(422, 'Your current plan student limit has been reached. Upgrade the plan to add more students.');
            }

            return Student::create($data + ['school_id' => $schoolId, 'status' => 'active']);
        });

        return response()->json(['data' => $student], 201);
    }

    public function show(Request $request, Student $student): JsonResponse
    {
        $schoolId = $this->ensureSchoolAccess($request);
        abort_unless($student->school_id === $schoolId, 404);
        return response()->json(['data' => $student]);
    }

    public function update(Request $request, Student $student): JsonResponse
    {
        $schoolId = $this->ensureSchoolAccess($request);
        abort_unless(in_array($request->user()->role, ['school_admin', 'teacher'], true), 403, 'Your role cannot edit student records.');
        abort_unless($student->school_id === $schoolId, 404);
        $data = $request->validate($this->rules($schoolId, $student->id));

        // Serialize status changes with student creation so reactivating an
        // inactive student cannot bypass the subscription's active-student cap.
        DB::transaction(function () use ($request, $schoolId, $student, $data): void {
            $school = $request->user()->school()->lockForUpdate()->firstOrFail();
            $lockedStudent = Student::where('school_id', $schoolId)
                ->lockForUpdate()
                ->findOrFail($student->id);

            if (($data['status'] ?? null) === 'active' && $lockedStudent->status !== 'active') {
                $plan = $school->subscription?->plan;
                if ($plan?->student_limit !== null
                    && Student::where('school_id', $schoolId)->where('status', 'active')->count() >= $plan->student_limit) {
                    abort(422, 'Your current plan student limit has been reached. Upgrade the plan to reactivate this student.');
                }
            }

            $lockedStudent->update($data);

            // Keep linked login status atomic with the student status update.
            if (array_key_exists('status', $data)) {
                User::where('student_id', $lockedStudent->id)
                    ->update(['is_active' => $data['status'] === 'active']);
            }
        });

        return response()->json(['data' => $student->fresh()]);
    }

    public function destroy(Request $request, Student $student): JsonResponse
    {
        $schoolId = $this->ensureSchoolAccess($request);
        abort_unless($request->user()->role === 'school_admin', 403, 'Only a school administrator can delete students.');
        abort_unless($student->school_id === $schoolId, 404);
        $student->update(['status' => 'inactive']);
        User::where('student_id', $student->id)->update(['is_active' => false]);
        return response()->json(['message' => 'Student marked inactive; the record was retained and its linked login was disabled.']);
    }
}
