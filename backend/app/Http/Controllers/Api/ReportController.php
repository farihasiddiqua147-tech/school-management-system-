<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SchoolRecord;
use App\Models\Student;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReportController extends Controller
{
    public function student(Request $request, Student $student): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->school_id && $user->school && $user->school->status === 'active' && $user->school->subscription?->isAccessible(), 403, 'School access is inactive.');
        abort_unless($student->school_id === $user->school_id && $student->status === 'active', 404, 'Student record not found.');

        if ($user->role === 'student') {
            abort_unless((int) $user->student_id === (int) $student->id, 403, 'You can only view your own report.');
        } elseif ($user->role === 'guardian') {
            abort_unless($user->linkedStudents()->where('students.id', $student->id)->where('students.status', 'active')->exists(), 403, 'You can only view reports for linked students.');
        } else {
            abort_unless(in_array($user->role, ['school_admin', 'teacher', 'accountant'], true), 403, 'Your role cannot view student reports.');
        }

        $roleModules = match ($user->role) {
            'teacher' => ['attendance', 'homework', 'exams', 'results'],
            'accountant' => ['fees', 'payments'],
            'student', 'guardian' => ['attendance', 'homework', 'exams', 'results', 'fees'],
            default => ['attendance', 'homework', 'exams', 'results', 'fees', 'payments'],
        };
        $features = $user->school->subscription->plan?->features ?? [];
        $records = [];
        foreach (['attendance', 'homework', 'exams', 'results', 'fees', 'payments'] as $module) {
            $feature = $module === 'payments' ? 'fees' : $module;
            if (!in_array($module, $roleModules, true) || (!in_array('all_modules', $features, true) && !in_array($feature, $features, true))) {
                $records[$module] = collect();
                continue;
            }
            $records[$module] = SchoolRecord::where('school_id', $user->school_id)
                ->where('module', $module)
                ->where('payload->student_id', $student->id)
                ->orderByDesc('record_date')
                ->orderByDesc('id')
                ->get();
        }

        $results = $records['results'];
        $marksObtained = $results->sum(fn ($record) => (float) data_get($record->payload, 'marks_obtained', 0));
        $totalPossible = $results->sum(fn ($record) => (float) data_get($record->payload, 'total_marks', 0));
        $gpas = $results->map(fn ($record) => data_get($record->payload, 'gpa'))->filter(fn ($gpa) => is_numeric($gpa))->map(fn ($gpa) => (float) $gpa);
        $attendance = $records['attendance'];

        return response()->json([
            'student' => $student,
            'school' => $user->school->load('subscription.plan'),
            'summary' => [
                'attendance_records' => $attendance->count(),
                'present' => $attendance->where('status', 'present')->count(),
                'absent' => $attendance->where('status', 'absent')->count(),
                'late' => $attendance->where('status', 'late')->count(),
                'results_count' => $results->count(),
                'marks_obtained' => round($marksObtained, 2),
                'total_possible_marks' => round($totalPossible, 2),
                'percentage' => $totalPossible > 0 ? round(($marksObtained / $totalPossible) * 100, 2) : null,
                'average_gpa' => $gpas->isNotEmpty() ? round($gpas->avg(), 2) : null,
                'unpaid_fees' => $records['fees']->whereIn('status', ['unpaid', 'active'])->sum('amount'),
                'paid_amount' => $records['payments']->where('status', 'paid')->sum('amount'),
            ],
            'records' => $records,
        ]);
    }
}
