<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SchoolRecord;
use App\Models\Student;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReportController extends Controller
{
    public function feeReceipt(Request $request, SchoolRecord $payment): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->school_id && $user->school && $user->school->status === 'active' && $user->school->subscription?->isAccessible(), 403, 'School access is inactive.');
        abort_unless(in_array($user->role, ['school_admin', 'accountant'], true), 403, 'Only school administrators and accountants can print fee receipts.');
        abort_unless($payment->school_id === $user->school_id && $payment->module === 'payments' && $payment->status === 'paid', 404, 'Paid payment record not found.');
        $studentId = (int) data_get($payment->payload, 'student_id', 0);
        $feeId = (int) data_get($payment->payload, 'fee_record_id', 0);
        abort_unless($studentId > 0 && $feeId > 0, 422, 'Payment is missing its student or fee reference.');
        $student = Student::where('school_id', $user->school_id)->whereKey($studentId)->firstOrFail();
        $fee = SchoolRecord::where('school_id', $user->school_id)->where('module', 'fees')->whereKey($feeId)->firstOrFail();
        abort_unless((int) data_get($fee->payload, 'student_id', 0) === (int) $student->id, 422, 'Payment student does not match the fee record.');
        $paidAmount = round((float) SchoolRecord::where('school_id', $user->school_id)
            ->where('module', 'payments')
            ->where('status', 'paid')
            ->where('payload->fee_record_id', $fee->id)
            ->sum('amount'), 2);
        $balanceDue = in_array($fee->status, ['unpaid', 'partial', 'active'], true)
            ? round(max(0, (float) ($fee->amount ?? 0) - $paidAmount), 2)
            : 0.0;
        return response()->json(['data' => [
            'receipt_number' => strtoupper($user->school->slug).'-RCPT-'.$payment->id,
            'issued_at' => now()->toISOString(),
            'school' => ['name' => $user->school->name, 'email' => $user->school->email, 'phone' => $user->school->phone, 'currency' => $user->school->currency],
            'student' => ['name' => $student->name, 'admission_number' => $student->admission_number, 'class_name' => $student->class_name, 'section' => $student->section],
            'fee' => ['title' => $fee->title, 'amount' => $fee->amount, 'paid_amount' => $paidAmount, 'balance_due' => $balanceDue, 'status' => $fee->status, 'due_date' => data_get($fee->payload, 'due_date')],
            'payment' => ['amount' => $payment->amount, 'record_date' => $payment->record_date, 'title' => $payment->title, 'transaction_reference' => data_get($payment->payload, 'transaction_reference'), 'payment_method' => data_get($payment->payload, 'payment_method')],
        ]]);
    }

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
                ->when($module === 'payments', fn ($query) => $query->where('status', 'paid'))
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

        // Calculate outstanding balances from the payment ledger rather than
        // relying on the fee status alone. Partial payments must reduce the
        // balance shown to students, guardians and school staff alike.
        $paymentsForBalance = SchoolRecord::where('school_id', $user->school_id)
            ->where('module', 'payments')
            ->where('status', 'paid')
            ->where('payload->student_id', $student->id)
            ->get(['amount', 'payload']);
        $paidByFee = $paymentsForBalance
            ->groupBy(fn ($payment) => (int) data_get($payment->payload, 'fee_record_id', 0))
            ->map(fn ($payments) => $payments->sum(fn ($payment) => (float) $payment->amount));
        $unpaidFees = $records['fees']->sum(function ($fee) use ($paidByFee): float {
            if (!in_array($fee->status, ['unpaid', 'partial', 'active'], true)) return 0;
            $paid = (float) ($paidByFee[(int) $fee->id] ?? 0);
            return max(0, round((float) ($fee->amount ?? 0) - $paid, 2));
        });
        $paidAmount = round($paymentsForBalance->sum(fn ($payment) => (float) $payment->amount), 2);

        return response()->json([
            'student' => $student,
            'school' => $user->school->only(['id', 'name', 'slug', 'email', 'phone', 'country_code', 'currency', 'locale', 'logo_path', 'cover_path']),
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
                'unpaid_fees' => round($unpaidFees, 2),
                'paid_amount' => $paidAmount,
            ],
            'records' => $records,
        ]);
    }
}
