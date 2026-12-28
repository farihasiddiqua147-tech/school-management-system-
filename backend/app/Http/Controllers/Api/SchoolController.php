<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SchoolRecord;
use App\Models\Student;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SchoolController extends Controller
{
    private function school(Request $request)
    {
        $user = $request->user();
        abort_unless($user && $user->school_id && $user->school, 403, 'A school account is required.');
        abort_unless(in_array($user->role, ['school_admin', 'teacher', 'accountant', 'student', 'guardian'], true), 403, 'Your role cannot access this school.');
        abort_unless($user->school->status === 'active' && $user->school->subscription?->isAccessible(), 403, 'School access is inactive.');
        return $user->school;
    }

    public function show(Request $request): JsonResponse
    {
        return response()->json(['school' => $this->school($request)->load('subscription.plan')]);
    }

    private function outstandingFeeTotal(int $schoolId, ?array $studentIds = null): float
    {
        if ($studentIds !== null && !$studentIds) return 0.0;

        $feesQuery = SchoolRecord::where('school_id', $schoolId)
            ->where('module', 'fees')
            ->whereIn('status', ['unpaid', 'active', 'partial']);
        $fees = $feesQuery->get(['id', 'amount', 'payload']);
        if ($studentIds !== null) {
            $fees = $fees->filter(fn (SchoolRecord $fee) => in_array((int) data_get($fee->payload, 'student_id'), $studentIds, true));
        }
        if ($fees->isEmpty()) return 0.0;

        // Aggregate payment rows once instead of issuing one query per fee.
        $feeIds = $fees->pluck('id')->map(fn ($id) => (int) $id)->all();
        $paidByFee = SchoolRecord::where('school_id', $schoolId)
            ->where('module', 'payments')
            ->where('status', 'paid')
            ->get(['amount', 'payload'])
            ->filter(fn (SchoolRecord $payment) => in_array((int) data_get($payment->payload, 'fee_record_id'), $feeIds, true))
            ->groupBy(fn (SchoolRecord $payment) => (int) data_get($payment->payload, 'fee_record_id'))
            ->map(fn ($payments) => $payments->sum(fn (SchoolRecord $payment) => (float) $payment->amount));

        return (float) $fees->sum(function (SchoolRecord $fee) use ($paidByFee): float {
            $paid = (float) ($paidByFee[(int) $fee->id] ?? 0);
            return max(0, round((float) $fee->amount - $paid, 2));
        });
    }

    public function dashboard(Request $request): JsonResponse
    {
        $school = $this->school($request)->load('subscription.plan');
        $schoolId = $school->id;
        $schoolToday = now($school->timezone ?: config('app.timezone'))->toDateString();
        $user = $request->user();
        if (in_array($user->role, ['student', 'guardian'], true)) {
            $studentIds = $user->role === 'student'
                ? ($user->student_id ? [(int) $user->student_id] : [])
                : $user->linkedStudents()->where('students.status', 'active')->pluck('students.id')->map(fn ($id) => (int) $id)->all();
            $attendance = SchoolRecord::where('school_id', $schoolId)->where('module', 'attendance')->whereDate('record_date', $schoolToday);
            if ($studentIds) {
                $attendance->where(function ($q) use ($studentIds): void {
                    foreach ($studentIds as $studentId) $q->orWhere('payload->student_id', $studentId);
                });
            } else {
                $attendance->whereRaw('1 = 0');
            }
            $counts = [
                'students' => count($studentIds),
                'attendance_today' => $attendance->count(),
                'unpaid_fees' => $this->outstandingFeeTotal($schoolId, $studentIds),
                'notices' => SchoolRecord::where('school_id', $schoolId)
                    ->where('module', 'notices')
                    ->where('status', 'active')
                    ->where(function ($query) use ($user): void {
                        $audiences = $user->role === 'student'
                            ? ['all', 'students', 'student']
                            : ['all', 'guardians', 'guardian', 'parents'];
                        $query->whereNull('payload->audience')->orWhereIn('payload->audience', $audiences);
                    })
                    ->count(),
            ];
            return response()->json(['school' => $school, 'counts' => $counts]);
        }
        $counts = [
            'students' => Student::where('school_id', $schoolId)->where('status', 'active')->count(),
            'notices' => SchoolRecord::where('school_id', $schoolId)->where('module', 'notices')->where('status', 'active')->count(),
        ];

        // Return only dashboard metrics relevant to the signed-in role. In
        // particular, teachers do not need school-wide financial totals.
        if ($user->role === 'school_admin') {
            $counts['staff'] = User::where('school_id', $schoolId)
                ->whereIn('role', ['teacher', 'accountant', 'guardian'])
                ->where('is_active', true)->count();
            $counts['attendance_today'] = SchoolRecord::where('school_id', $schoolId)
                ->where('module', 'attendance')->whereDate('record_date', $schoolToday)->count();
            $counts['unpaid_fees'] = $this->outstandingFeeTotal($schoolId);
        } elseif ($user->role === 'teacher') {
            $counts['attendance_today'] = SchoolRecord::where('school_id', $schoolId)
                ->where('module', 'attendance')->whereDate('record_date', $schoolToday)->count();
        } elseif ($user->role === 'accountant') {
            $counts['unpaid_fees'] = $this->outstandingFeeTotal($schoolId);
        }

        return response()->json(['school' => $school, 'counts' => $counts]);
    }

    public function update(Request $request): JsonResponse
    {
        $school = $this->school($request);
        abort_unless($request->user()->role === 'school_admin', 403, 'Only school administrators can update settings.');
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:160'],
            'email' => ['sometimes', 'required', 'email', 'max:190'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:40'],
            'country_code' => ['sometimes', 'required', 'string', 'size:2'],
            'currency' => ['sometimes', 'required', 'string', 'size:3'],
            'locale' => ['sometimes', 'required', Rule::in(['en', 'bn'])],
            'timezone' => ['sometimes', 'required', 'timezone'],
            'grading_scheme' => ['sometimes', 'array', 'max:20'],
            'grading_scheme.*.min' => ['required_with:grading_scheme', 'numeric', 'min:0', 'max:100'],
            'grading_scheme.*.max' => ['required_with:grading_scheme', 'numeric', 'min:0', 'max:100'],
            'grading_scheme.*.grade' => ['required_with:grading_scheme', 'string', 'max:8'],
            'grading_scheme.*.gpa' => ['required_with:grading_scheme', 'numeric', 'min:0', 'max:5'],
        ]);
        if (isset($data['grading_scheme'])) {
            $bands = collect($data['grading_scheme'])
                ->sortBy(fn (array $band) => (float) $band['min'])
                ->values();
            $previousMax = null;

            if ($bands->isNotEmpty()) {
                abort_unless((float) $bands->first()['min'] === 0.0, 422, 'The grading scheme must include marks starting at 0%.');
                abort_unless((float) $bands->last()['max'] === 100.0, 422, 'The grading scheme must include marks up to 100%.');
            }

            foreach ($bands as $band) {
                $minimum = (float) $band['min'];
                $maximum = (float) $band['max'];
                abort_unless($maximum >= $minimum, 422, 'Each grading band maximum must be greater than or equal to its minimum.');
                abort_unless(
                    $previousMax === null || $minimum > $previousMax,
                    422,
                    'Grading bands cannot overlap. Adjust the minimum percentage for each band.'
                );
                // Percentages are rounded to two decimals before grade lookup,
                // so permit at most a 0.01 boundary step between adjacent bands.
                abort_unless(
                    $previousMax === null || round($minimum - $previousMax, 2) <= 0.01,
                    422,
                    'The grading scheme must not leave gaps between grade bands.'
                );
                $previousMax = $maximum;
            }
        }
        $school->update(array_map(fn ($value) => is_string($value) ? trim($value) : $value, $data));
        return response()->json(['message' => 'School settings saved.', 'school' => $school->fresh()]);
    }

    public function uploadBranding(Request $request): JsonResponse
    {
        $school = $this->school($request);
        abort_unless($request->user()->role === 'school_admin', 403, 'Only school administrators can update branding.');
        $data = $request->validate([
            'logo' => ['sometimes', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'cover' => ['sometimes', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);
        if (isset($data['logo'])) $school->logo_path = $data['logo']->store('schools/'.$school->id.'/branding', 'public');
        if (isset($data['cover'])) $school->cover_path = $data['cover']->store('schools/'.$school->id.'/branding', 'public');
        $school->save();
        return response()->json([
            'message' => 'School branding saved.',
            'school' => $school->fresh(),
            'logo_url' => $school->logo_path ? asset('storage/'.$school->logo_path) : null,
            'cover_url' => $school->cover_path ? asset('storage/'.$school->cover_path) : null,
        ]);
    }
}
