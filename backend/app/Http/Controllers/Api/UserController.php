<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    private function schoolAdmin(Request $request): int
    {
        $user = $request->user();
        abort_unless($user && $user->role === 'school_admin' && $user->school_id, 403, 'Only a school administrator can manage accounts.');
        abort_unless($user->school && $user->school->status === 'active' && $user->school->subscription?->isAccessible(), 403, 'School access is inactive.');
        return (int) $user->school_id;
    }

    public function index(Request $request): JsonResponse
    {
        $schoolId = $this->schoolAdmin($request);
        $query = User::where('school_id', $schoolId)->where('id', '<>', $request->user()->id)
            ->select('id', 'school_id', 'student_id', 'name', 'email', 'role', 'is_active', 'created_at')
            ->with(['student:id,name,admission_number', 'linkedStudents:id,name,admission_number']);
        if ($request->filled('role')) $query->where('role', $request->query('role'));
        return response()->json($query->orderBy('name')->paginate(50));
    }

    public function store(Request $request): JsonResponse
    {
        $schoolId = $this->schoolAdmin($request);

        // Normalize before validation so account emails are consistently stored.
        $request->merge(['email' => strtolower(trim((string) $request->input('email', '')))]);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190', 'unique:users,email'],
            'password' => ['required', 'string', 'min:12', 'confirmed'],
            'role' => ['required', Rule::in(['school_admin', 'teacher', 'student', 'guardian', 'accountant'])],
            'student_id' => ['nullable', 'integer', Rule::exists('students', 'id')->where('school_id', $schoolId)],
            'student_ids' => ['sometimes', 'array', 'max:50'],
            'student_ids.*' => ['integer', Rule::exists('students', 'id')->where('school_id', $schoolId)],
        ]);

        // PostgreSQL's default unique text comparison is case-sensitive.
        // Guard against legacy mixed-case addresses that would otherwise create
        // a second login identity for the same email address.
        if (User::whereRaw('LOWER(email) = ?', [$data['email']])->exists()) {
            return response()->json([
                'message' => 'An account with this email address already exists.',
                'errors' => ['email' => ['Use a different email address.']],
            ], 422);
        }

        if ($data['role'] === 'student' && empty($data['student_id'])) {
            return response()->json(['message' => 'Link a student account to an existing student record.', 'errors' => ['student_id' => ['Student record is required for student accounts.']]], 422);
        }
        if ($data['role'] === 'student' && !empty($data['student_id'])) {
            $studentIsActive = \App\Models\Student::where('school_id', $schoolId)
                ->whereKey($data['student_id'])
                ->where('status', 'active')
                ->exists();
            if (!$studentIsActive) {
                return response()->json([
                    'message' => 'A student login can only be created for an active student record.',
                    'errors' => ['student_id' => ['Reactivate the student record before creating a login.']],
                ], 422);
            }
        }
        if ($data['role'] === 'guardian' && empty($data['student_ids'])) {
            return response()->json(['message' => 'Select at least one student for the guardian account.', 'errors' => ['student_ids' => ['At least one linked student is required.']]], 422);
        }
        if ($data['role'] !== 'student') $data['student_id'] = null;
        if (!empty($data['student_id']) && User::where('student_id', $data['student_id'])->exists()) {
            return response()->json(['message' => 'This student already has a login account.'], 422);
        }

        // Keep account creation and guardian-to-student linking atomic. If the
        // relation write fails, do not leave behind an unusable guardian login.
        $account = DB::transaction(function () use ($data, $schoolId): User {
            $account = User::create([
                'school_id' => $schoolId,
                'student_id' => $data['student_id'] ?? null,
                'name' => trim($data['name']),
                'email' => strtolower($data['email']),
                'password' => Hash::make($data['password']),
                'role' => $data['role'],
                'is_active' => true,
            ]);
            if ($data['role'] === 'guardian') {
                $account->linkedStudents()->sync($data['student_ids']);
            }
            return $account;
        });

        return response()->json(['data' => $account->load(['student', 'linkedStudents'])->only(['id', 'name', 'email', 'role', 'is_active', 'student_id', 'student', 'linked_students'])], 201);
    }

    public function updateGuardianStudents(Request $request, User $user): JsonResponse
    {
        $schoolId = $this->schoolAdmin($request);
        abort_unless($user->school_id === $schoolId && $user->role === 'guardian', 404, 'Guardian account not found.');

        $data = $request->validate([
            'student_ids' => ['required', 'array', 'min:1', 'max:50'],
            'student_ids.*' => [
                'required',
                'integer',
                'distinct',
                Rule::exists('students', 'id')
                    ->where('school_id', $schoolId)
                    ->where('status', 'active'),
            ],
        ]);

        DB::transaction(function () use ($user, $data): void {
            $user->linkedStudents()->sync($data['student_ids']);
        });

        $guardian = $user->fresh()->load('linkedStudents:id,name,admission_number');

        return response()->json([
            'message' => 'Guardian student links updated.',
            'data' => [
                'id' => $guardian->id,
                'name' => $guardian->name,
                'role' => $guardian->role,
                'linked_students' => $guardian->linkedStudents->map(fn ($student) => [
                    'id' => $student->id,
                    'name' => $student->name,
                    'admission_number' => $student->admission_number,
                ])->values(),
            ],
        ]);
    }

    public function updateStatus(Request $request, User $user): JsonResponse
    {
        $schoolId = $this->schoolAdmin($request);
        abort_unless($user->school_id === $schoolId && $user->id !== $request->user()->id, 404);
        $data = $request->validate(['is_active' => ['required', 'boolean']]);
        if ($data['is_active'] && $user->role === 'student') {
            abort_unless($user->student && $user->student->status === 'active', 422, 'Reactivate the student record before enabling this login.');
        }
        $user->update(['is_active' => $data['is_active']]);
        return response()->json(['message' => 'Account status updated.', 'data' => $user->only(['id', 'name', 'email', 'role', 'is_active'])]);
    }
}
