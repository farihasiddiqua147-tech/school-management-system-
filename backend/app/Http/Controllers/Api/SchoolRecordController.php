<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AttendanceRecord;
use App\Models\ExamRecord;
use App\Models\ExamResultRecord;
use App\Models\ClassRoutine;
use App\Models\FeeInvoice;
use App\Models\FeePayment;
use App\Models\HomeworkAssignment;
use App\Models\SchoolClass;
use App\Models\SchoolRecord;
use App\Models\Student;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class SchoolRecordController extends Controller
{
    private const MODULES = ['classes', 'routines', 'attendance', 'homework', 'exams', 'results', 'fees', 'payments', 'notices', 'guardians', 'library', 'inventory'];

    private const ROLE_MODULES = [
        'school_admin' => self::MODULES,
        'teacher' => ['classes', 'routines', 'attendance', 'homework', 'exams', 'results', 'notices'],
        'accountant' => ['fees', 'payments', 'notices', 'inventory'],
        'student' => ['classes', 'routines', 'attendance', 'homework', 'results', 'notices', 'library'],
        'guardian' => ['classes', 'routines', 'attendance', 'homework', 'results', 'notices', 'library'],
    ];


    private function applyResultGrade(Request $request, string $module, array &$data): void
    {
        if ($module !== 'results' || !isset($data['payload']['marks_obtained'], $data['payload']['total_marks'])) return;
        $marks = (float) $data['payload']['marks_obtained'];
        $total = (float) $data['payload']['total_marks'];
        abort_unless($total > 0 && $marks <= $total, 422, 'Marks obtained must not exceed total marks.');
        $percentage = round(($marks / $total) * 100, 2);
        $defaultScheme = [
            ['min' => 80, 'max' => 100, 'grade' => 'A+', 'gpa' => 5.0],
            ['min' => 70, 'max' => 79.99, 'grade' => 'A', 'gpa' => 4.0],
            ['min' => 60, 'max' => 69.99, 'grade' => 'A-', 'gpa' => 3.5],
            ['min' => 50, 'max' => 59.99, 'grade' => 'B', 'gpa' => 3.0],
            ['min' => 40, 'max' => 49.99, 'grade' => 'C', 'gpa' => 2.0],
            ['min' => 33, 'max' => 39.99, 'grade' => 'D', 'gpa' => 1.0],
            ['min' => 0, 'max' => 32.99, 'grade' => 'F', 'gpa' => 0.0],
        ];
        $scheme = $request->user()->school->grading_scheme ?: $defaultScheme;
        $band = collect($scheme)->first(fn ($item) => $percentage >= (float) $item['min'] && $percentage <= (float) $item['max']);
        $data['payload']['percentage'] = $percentage;
        // Grades and GPA are derived from the school's grading scheme. Never trust
        // client-supplied values, otherwise a user could submit full marks with an F
        // (or low marks with an A+) and corrupt reports and transcripts.
        if ($band) {
            $data['payload']['grade'] = $band['grade'];
            $data['payload']['gpa'] = (float) $band['gpa'];
        } else {
            unset($data['payload']['grade'], $data['payload']['gpa']);
        }
    }


    private function validateResultExam(string $module, int $schoolId, array $data): void
    {
        if ($module !== 'results' || !isset($data['payload']['exam_record_id'])) return;

        $exam = SchoolRecord::where('school_id', $schoolId)
            ->where('module', 'exams')
            ->findOrFail((int) $data['payload']['exam_record_id']);

        $examSubject = trim((string) data_get($exam->payload, 'subject', ''));
        $resultSubject = trim((string) data_get($data, 'payload.subject', ''));
        abort_unless($examSubject !== '' && strcasecmp($examSubject, $resultSubject) === 0, 422,
            'The result subject must match the selected exam.');
        abort_unless(
            abs((float) data_get($exam->payload, 'total_marks', 0) - (float) data_get($data, 'payload.total_marks', 0)) < 0.001,
            422,
            'The result total marks must match the selected exam.'
        );
    }

    private function moduleStoreRules(string $module, int $schoolId): array
    {
        return match ($module) {
            'attendance' => [
                'payload.student_id' => ['required', 'integer', Rule::exists('students', 'id')->where('school_id', $schoolId)],
                'status' => ['required', Rule::in(['present', 'absent', 'late'])],
            ],
            'homework' => [
                'payload.description' => ['required', 'string', 'max:5000'],
                'payload.class_name' => ['sometimes', 'nullable', 'string', 'max:100'],
                'payload.student_id' => ['sometimes', 'integer', Rule::exists('students', 'id')->where('school_id', $schoolId)],
            ],
            'exams' => [
                'payload.subject' => ['required', 'string', 'max:120'],
                'payload.total_marks' => ['required', 'numeric', 'min:0.01'],
            ],
            'results' => [
                'payload.student_id' => ['required', 'integer', Rule::exists('students', 'id')->where('school_id', $schoolId)],
                'payload.subject' => ['required', 'string', 'max:120'],
                'payload.marks_obtained' => ['required', 'numeric', 'min:0'],
                'payload.total_marks' => ['required', 'numeric', 'min:0.01'],
                'payload.exam_record_id' => ['sometimes', 'integer', Rule::exists('school_records', 'id')->where('school_id', $schoolId)->where('module', 'exams')],
            ],
            'fees' => [
                'payload.student_id' => ['required', 'integer', Rule::exists('students', 'id')->where('school_id', $schoolId)],
                'payload.fee_type' => ['required', 'string', 'max:120'],
                'status' => ['required', Rule::in(['unpaid', 'active'])],
            ],
            'payments' => [
                'payload.student_id' => ['required', 'integer', Rule::exists('students', 'id')->where('school_id', $schoolId)],
                'payload.fee_record_id' => ['required', 'integer', Rule::exists('school_records', 'id')->where('school_id', $schoolId)->where('module', 'fees')],
                'status' => ['required', Rule::in(['paid'])],
            ],
            'notices' => ['payload.body' => ['required', 'string', 'max:5000'], 'payload.audience' => ['sometimes', Rule::in(['all', 'students', 'guardians', 'teachers', 'accountants', 'staff', 'parents'])]],
            'classes' => ['payload.class_name' => ['required', 'string', 'max:100']],
            'routines' => [
                'payload.class_name' => ['required', 'string', 'max:100'],
                'payload.subject' => ['required', 'string', 'max:120'],
                'payload.start_time' => ['required', 'date_format:H:i'],
                'payload.end_time' => ['required', 'date_format:H:i', 'after:payload.start_time'],
            ],
            'guardians' => [
                'payload.student_id' => ['required', 'integer', Rule::exists('students', 'id')->where('school_id', $schoolId)],
            ],
            'library' => [
                'payload.author' => ['required', 'string', 'max:180'],
                'payload.isbn' => ['nullable', 'string', 'max:40'],
                'payload.copies_total' => ['required', 'integer', 'min:1', 'max:100000'],
                'payload.copies_available' => ['sometimes', 'integer', 'min:0', 'max:100000'],
            ],
            'inventory' => [
                'payload.category' => ['required', 'string', 'max:100'],
                'payload.quantity' => ['required', 'numeric', 'min:0', 'max:999999999.99'],
                'payload.unit' => ['required', 'string', 'max:40'],
                'payload.reorder_level' => ['sometimes', 'numeric', 'min:0', 'max:999999999.99'],
                'payload.supplier' => ['sometimes', 'nullable', 'string', 'max:180'],
            ],
            default => [],
        };
    }

    private function moduleUpdateRules(string $module, int $schoolId): array
    {
        return match ($module) {
            'attendance' => [
                'payload.student_id' => ['sometimes', 'integer', Rule::exists('students', 'id')->where('school_id', $schoolId)],
                'status' => ['sometimes', 'required', Rule::in(['present', 'absent', 'late'])],
            ],
            'homework' => [
                'payload.student_id' => ['sometimes', 'integer', Rule::exists('students', 'id')->where('school_id', $schoolId)],
                'payload.class_name' => ['sometimes', 'nullable', 'string', 'max:100'],
                'payload.description' => ['sometimes', 'required', 'string', 'max:5000'],
                'payload.due_date' => ['sometimes', 'nullable', 'date'],
            ],
            'exams' => [
                'payload.subject' => ['sometimes', 'required', 'string', 'max:120'],
                'payload.total_marks' => ['sometimes', 'required', 'numeric', 'min:0.01'],
                'payload.exam_date' => ['sometimes', 'nullable', 'date'],
            ],
            'results' => [
                'payload.student_id' => ['sometimes', 'integer', Rule::exists('students', 'id')->where('school_id', $schoolId)],
                'payload.subject' => ['sometimes', 'required', 'string', 'max:120'],
                'payload.marks_obtained' => ['sometimes', 'required', 'numeric', 'min:0'],
                'payload.total_marks' => ['sometimes', 'required', 'numeric', 'min:0.01'],
                'payload.grade' => ['sometimes', 'nullable', 'string', 'max:8'],
                'payload.gpa' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:5'],
                'payload.exam_record_id' => ['sometimes', 'integer', Rule::exists('school_records', 'id')->where('school_id', $schoolId)->where('module', 'exams')],
            ],
            'fees' => [
                'payload.student_id' => ['sometimes', 'integer', Rule::exists('students', 'id')->where('school_id', $schoolId)],
                'payload.fee_type' => ['sometimes', 'required', 'string', 'max:120'],
                'payload.due_date' => ['sometimes', 'nullable', 'date'],
                'amount' => ['sometimes', 'required', 'numeric', 'min:0.01', 'max:9999999999.99'],
                'status' => ['sometimes', 'required', Rule::in(['unpaid', 'active', 'paid'])],
            ],
            'payments' => [],
            'notices' => ['payload.body' => ['sometimes', 'required', 'string', 'max:5000'], 'payload.audience' => ['sometimes', Rule::in(['all', 'students', 'guardians', 'teachers', 'accountants', 'staff', 'parents'])]],
            'classes' => ['payload.class_name' => ['sometimes', 'required', 'string', 'max:100']],
            'routines' => [
                'payload.class_name' => ['sometimes', 'required', 'string', 'max:100'],
                'payload.subject' => ['sometimes', 'required', 'string', 'max:120'],
                'payload.start_time' => ['sometimes', 'required', 'date_format:H:i'],
                'payload.end_time' => ['sometimes', 'required', 'date_format:H:i', 'after:payload.start_time'],
            ],
            'guardians' => [
                'payload.student_id' => ['sometimes', 'integer', Rule::exists('students', 'id')->where('school_id', $schoolId)],
            ],
            'library' => [
                'payload.author' => ['sometimes', 'required', 'string', 'max:180'],
                'payload.isbn' => ['sometimes', 'nullable', 'string', 'max:40'],
                'payload.copies_total' => ['sometimes', 'required', 'integer', 'min:1', 'max:100000'],
                'payload.copies_available' => ['sometimes', 'required', 'integer', 'min:0', 'max:100000'],
            ],
            'inventory' => [
                'payload.category' => ['sometimes', 'required', 'string', 'max:100'],
                'payload.quantity' => ['sometimes', 'required', 'numeric', 'min:0', 'max:999999999.99'],
                'payload.unit' => ['sometimes', 'required', 'string', 'max:40'],
                'payload.reorder_level' => ['sometimes', 'numeric', 'min:0', 'max:999999999.99'],
                'payload.supplier' => ['sometimes', 'nullable', 'string', 'max:180'],
            ],
            default => [],
        };
    }

    private function authorizeModule(Request $request, string $module): int
    {
        abort_unless(in_array($module, self::MODULES, true), 404, 'Unknown school module.');
        $user = $request->user();
        abort_unless($user && $user->school_id && in_array($module, self::ROLE_MODULES[$user->role] ?? [], true), 403, 'Your role cannot access this module.');
        $school = $user->school;
        abort_unless($school && $school->status === 'active', 403, 'School is not active.');
        abort_unless($school->subscription && $school->subscription->isAccessible(), 403, 'School subscription is inactive or expired.');
        $features = $school->subscription->plan?->features ?? [];
        $feature = match ($module) {
            'routines' => 'classes',
            'payments' => 'fees',
            default => $module,
        };
        abort_unless(in_array('all_modules', $features, true) || in_array($feature, $features, true), 403, 'This module is not included in the current subscription plan.');
        return (int) $user->school_id;
    }

    public function index(Request $request, string $module): JsonResponse
    {
        $schoolId = $this->authorizeModule($request, $module);
        $filters = $request->validate([
            'from_date' => ['sometimes', 'date'],
            'to_date' => ['sometimes', 'date', 'after_or_equal:from_date'],
            'student_id' => ['sometimes', 'integer', Rule::exists('students', 'id')->where('school_id', $schoolId)],
            'class_name' => ['sometimes', 'string', 'max:100'],
        ]);
        $query = SchoolRecord::where('school_id', $schoolId)->where('module', $module)->orderByDesc('record_date')->orderByDesc('id');
        if ($module === 'attendance') {
            if (!empty($filters['from_date'])) $query->whereDate('record_date', '>=', $filters['from_date']);
            if (!empty($filters['to_date'])) $query->whereDate('record_date', '<=', $filters['to_date']);
            if (!empty($filters['student_id'])) $query->where('payload->student_id', (int) $filters['student_id']);
            if (!empty($filters['class_name'])) {
                $classStudentIds = Student::where('school_id', $schoolId)
                    ->where('status', 'active')
                    ->where('class_name', $filters['class_name'])
                    ->pluck('id');
                $query->whereIn('payload->student_id', $classStudentIds);
            }
        }
        if ($request->filled('search')) {
            $term = '%'.mb_strtolower((string) $request->query('search')).'%';
            $query->where(fn ($q) => $q->whereRaw('LOWER(title) LIKE ?', [$term]));
        }
        if (in_array($request->user()->role, ['student', 'guardian'], true) && in_array($module, ['attendance', 'homework', 'results', 'fees', 'payments'], true)) {
            if ($request->user()->role === 'student') {
                abort_unless($request->user()->student_id, 403, 'This account is not linked to a student record.');
                $studentIds = [(int) $request->user()->student_id];
            } else {
                $studentIds = $request->user()->linkedStudents()->where('students.status', 'active')->pluck('students.id')->map(fn ($id) => (int) $id)->all();
            }
            $classNames = $module === 'homework' && $studentIds
                ? Student::where('school_id', $schoolId)->whereIn('id', $studentIds)->where('status', 'active')
                    ->pluck('class_name')->filter()->unique()->values()->all()
                : [];

            $query->where(function ($q) use ($studentIds, $classNames, $module): void {
                if (!$studentIds) {
                    $q->whereRaw('1 = 0');
                    return;
                }
                foreach ($studentIds as $studentId) $q->orWhere('payload->student_id', $studentId);

                // Homework may target one student, a class, or the whole school.
                // Keep student-targeted work private while showing shared work to
                // the appropriate class (or all students when no class is set).
                if ($module === 'homework') {
                    $q->orWhere(function ($shared) use ($classNames): void {
                        $shared->whereNull('payload->student_id')
                            ->where(function ($scope) use ($classNames): void {
                                if ($classNames) $scope->whereIn('payload->class_name', $classNames);
                                $scope->orWhereNull('payload->class_name');
                            });
                    });
                }
            });
        }
        // Students and guardians may read shared class materials only for
        // classes attached to their own active student records.
        if (in_array($request->user()->role, ['student', 'guardian'], true)
            && in_array($module, ['classes', 'routines'], true)) {
            if ($request->user()->role === 'student') {
                $classNames = $request->user()->student()
                    ->where('status', 'active')
                    ->pluck('class_name')
                    ->filter()
                    ->unique()
                    ->values()
                    ->all();
            } else {
                $classNames = $request->user()->linkedStudents()
                    ->where('students.status', 'active')
                    ->pluck('students.class_name')
                    ->filter()
                    ->unique()
                    ->values()
                    ->all();
            }

            if (!$classNames) {
                $query->whereRaw('1 = 0');
            } else {
                $query->whereIn('payload->class_name', $classNames);
            }
        }
        if (in_array($module, ['classes', 'routines'], true) && in_array($request->user()->role, ['student', 'guardian'], true)) {
            $studentIds = $request->user()->role === 'student'
                ? ($request->user()->student_id ? [(int) $request->user()->student_id] : [])
                : $request->user()->linkedStudents()->where('students.status', 'active')->pluck('students.id')->map(fn ($id) => (int) $id)->all();
            $classNames = $studentIds
                ? Student::where('school_id', $schoolId)->whereIn('id', $studentIds)->where('status', 'active')->pluck('class_name')->filter()->unique()->values()->all()
                : [];
            // Students and guardians should see schedules only for linked
            // students' classes, not every class in the school.
            if (!$classNames) {
                $query->whereRaw('1 = 0');
            } else {
                $query->whereIn('payload->class_name', $classNames);
            }
        }

        if ($module === 'notices' && in_array($request->user()->role, ['student', 'guardian', 'teacher', 'accountant'], true)) {
            $audiences = match ($request->user()->role) {
                'student' => ['all', 'students', 'student'],
                'guardian' => ['all', 'guardians', 'guardian', 'parents'],
                'teacher' => ['all', 'teachers', 'teacher', 'staff'],
                'accountant' => ['all', 'accountants', 'accountant', 'staff'],
            };
            $query->where(function ($q) use ($audiences): void {
                // Older notices without an audience remain visible as general notices.
                $q->whereNull('payload->audience')->orWhereIn('payload->audience', $audiences);
            });
        }

        if ($request->filled('status')) $query->where('status', $request->query('status'));
        $page = $query->paginate(min(max((int) $request->query('per_page', 25), 1), 100));
        if ($module === 'fees' && $page->isNotEmpty()) {
            // Aggregate the current page's ledger in one query instead of one
            // query per fee, and never present a paid/cancelled legacy fee as due.
            $feeIds = $page->getCollection()->pluck('id')->all();
            $paymentsByFee = SchoolRecord::where('school_id', $schoolId)
                ->where('module', 'payments')
                ->where('status', 'paid')
                ->whereIn('payload->fee_record_id', $feeIds)
                ->get(['amount', 'payload'])
                ->groupBy(fn ($payment) => (int) data_get($payment->payload, 'fee_record_id', 0))
                ->map(fn ($payments) => $payments->sum(fn ($payment) => (float) $payment->amount));

            $page->getCollection()->transform(function (SchoolRecord $fee) use ($paymentsByFee): SchoolRecord {
                $paid = round(min((float) ($paymentsByFee[(int) $fee->id] ?? 0), (float) ($fee->amount ?? 0)), 2);
                $balance = in_array($fee->status, ['unpaid', 'partial', 'active'], true)
                    ? max(0, round((float) ($fee->amount ?? 0) - $paid, 2))
                    : 0.0;
                $fee->setAttribute('paid_amount', number_format($paid, 2, '.', ''));
                $fee->setAttribute('balance_due', number_format($balance, 2, '.', ''));
                return $fee;
            });
        }
        return response()->json($page);
    }


    /**
     * Keep the new relational tables in sync while legacy screens still read
     * school_records. Call only inside the same DB transaction as the source write.
     */
    private function syncNormalizedLedger(SchoolRecord $record, int $schoolId): void
    {
        $payload = (array) $record->payload;

        if ($record->module === 'classes') {
            SchoolClass::updateOrCreate(['source_record_id' => $record->id], [
                'school_id' => $schoolId,
                'name' => trim((string) data_get($payload, 'class_name', $record->title)),
                'section' => data_get($payload, 'section'),
                'room' => data_get($payload, 'room'),
            ]);
            return;
        }

        if ($record->module === 'routines') {
            $className = trim((string) data_get($payload, 'class_name', ''));
            $class = SchoolClass::where('school_id', $schoolId)->whereRaw('LOWER(name) = ?', [mb_strtolower($className)])->first();
            abort_unless($class, 422, 'Create the class before assigning its routine.');
            ClassRoutine::updateOrCreate(['source_record_id' => $record->id], [
                'school_id' => $schoolId, 'class_id' => $class->id,
                'subject' => trim((string) data_get($payload, 'subject')),
                'weekday' => ucfirst(mb_strtolower(substr((string) data_get($payload, 'weekday', data_get($payload, 'day', '')), 0, 3))),
                'start_time' => data_get($payload, 'start_time'),
                'end_time' => data_get($payload, 'end_time'),
                'room' => data_get($payload, 'room'),
            ]);
            return;
        }

        if ($record->module === 'homework') {
            $className = trim((string) data_get($payload, 'class_name', ''));
            $class = $className !== ''
                ? SchoolClass::where('school_id', $schoolId)->whereRaw('LOWER(name) = ?', [mb_strtolower($className)])->first()
                : null;
            $studentId = data_get($payload, 'student_id');
            if ($studentId !== null) {
                abort_unless(Student::where('school_id', $schoolId)->whereKey((int) $studentId)->exists(), 422, 'Homework student must belong to this school.');
            }
            HomeworkAssignment::updateOrCreate(['source_record_id' => $record->id], [
                'school_id' => $schoolId, 'class_id' => $class?->id,
                'student_id' => $studentId, 'created_by' => $record->created_by,
                'title' => $record->title, 'description' => data_get($payload, 'description'),
                'due_date' => data_get($payload, 'due_date'),
            ]);
            return;
        }

        if ($record->module === 'fees') {
            FeeInvoice::updateOrCreate(['source_record_id' => $record->id], [
                'school_id' => $schoolId,
                'student_id' => (int) data_get($payload, 'student_id'),
                'title' => $record->title, 'amount' => $record->amount,
                'due_date' => data_get($payload, 'due_date'),
                'status' => in_array($record->status, ['unpaid', 'partial', 'paid'], true) ? $record->status : 'unpaid',
            ]);
            return;
        }

        if ($record->module === 'payments') {
            $feeId = (int) data_get($payload, 'fee_record_id', 0);
            $legacyFee = SchoolRecord::where('school_id', $schoolId)->where('module', 'fees')->findOrFail($feeId);
            $invoice = FeeInvoice::updateOrCreate(['source_record_id' => $legacyFee->id], [
                'school_id' => $schoolId,
                'student_id' => (int) data_get($legacyFee->payload, 'student_id'),
                'title' => $legacyFee->title, 'amount' => $legacyFee->amount,
                'due_date' => data_get($legacyFee->payload, 'due_date'),
                'status' => in_array($legacyFee->status, ['unpaid', 'partial', 'paid'], true) ? $legacyFee->status : 'unpaid',
            ]);
            FeePayment::updateOrCreate(['source_record_id' => $record->id], [
                'school_id' => $schoolId, 'invoice_id' => $invoice->id,
                'student_id' => (int) data_get($payload, 'student_id'),
                'received_by' => $record->created_by, 'amount' => $record->amount,
                'method' => data_get($payload, 'method'),
                'transaction_reference' => data_get($payload, 'transaction_reference'),
                'paid_at' => $record->created_at,
            ]);
            $paid = (float) FeePayment::where('school_id', $schoolId)->where('invoice_id', $invoice->id)->sum('amount');
            $invoice->update(['status' => $paid >= (float) $invoice->amount ? 'paid' : ($paid > 0 ? 'partial' : 'unpaid')]);
        }
    }

    private function removeNormalizedLedger(SchoolRecord $record, int $schoolId): void
    {
        if ($record->module === 'classes') SchoolClass::where('school_id', $schoolId)->where('source_record_id', $record->id)->delete();
        if ($record->module === 'routines') ClassRoutine::where('school_id', $schoolId)->where('source_record_id', $record->id)->delete();
        if ($record->module === 'homework') HomeworkAssignment::where('school_id', $schoolId)->where('source_record_id', $record->id)->delete();
        if ($record->module === 'payments') {
            $payment = FeePayment::where('school_id', $schoolId)->where('source_record_id', $record->id)->first();
            if ($payment) {
                $invoice = FeeInvoice::where('school_id', $schoolId)->whereKey($payment->invoice_id)->lockForUpdate()->first();
                $payment->delete();
                if ($invoice) {
                    $paid = (float) FeePayment::where('school_id', $schoolId)->where('invoice_id', $invoice->id)->sum('amount');
                    $invoice->update(['status' => $paid >= (float) $invoice->amount ? 'paid' : ($paid > 0 ? 'partial' : 'unpaid')]);
                }
            }
        }
        if ($record->module === 'fees') FeeInvoice::where('school_id', $schoolId)->where('source_record_id', $record->id)->delete();
    }

    public function store(Request $request, string $module): JsonResponse
    {
        $schoolId = $this->authorizeModule($request, $module);
        abort_unless(in_array($request->user()->role, ['school_admin', 'teacher', 'accountant'], true), 403, 'This role is read-only for school records.');
        if ($module === 'library') abort_unless($request->user()->role === 'school_admin', 403, 'Only school administrators can manage the library catalogue.');
        if ($module === 'inventory') abort_unless(in_array($request->user()->role, ['school_admin', 'accountant'], true), 403, 'Only school administrators and accountants can manage inventory.');
        $data = $request->validate([
            'title' => ['required', 'string', 'max:180'],
            'payload' => ['nullable', 'array'],
            'payload.student_id' => ['sometimes', 'integer', Rule::exists('students', 'id')->where('school_id', $schoolId)],
            'payload.fee_record_id' => ['sometimes', 'integer', Rule::exists('school_records', 'id')->where('school_id', $schoolId)->where('module', 'fees')],
            'payload.marks_obtained' => ['sometimes', 'numeric', 'min:0'],
            'payload.total_marks' => ['sometimes', 'numeric', 'min:0.01'],
            'payload.grade' => ['sometimes', 'string', 'max:8'],
            'payload.gpa' => ['sometimes', 'numeric', 'min:0', 'max:5'],
            'record_date' => ['nullable', 'date'],
            'amount' => ['nullable', 'numeric', 'min:0', 'max:9999999999.99'],
            'status' => ['sometimes', Rule::in(['active', 'draft', 'paid', 'unpaid', 'partial', 'present', 'absent', 'late', 'cancelled'])],
        ]);
        $moduleData = $request->validate($this->moduleStoreRules($module, $schoolId));
        if (isset($moduleData['payload']) && is_array($moduleData['payload'])) {
            $data['payload'] = array_merge((array) ($data['payload'] ?? []), $moduleData['payload']);
        }
        if ($module === 'library') {
            $data['payload'] = (array) ($data['payload'] ?? []);
            $total = (int) ($data['payload']['copies_total'] ?? 0);
            $available = $request->exists('payload.copies_available')
                ? (int) $request->input('payload.copies_available')
                : $total;
            abort_unless($available <= $total, 422, 'Available copies cannot exceed total copies.');
            $data['payload']['copies_available'] = $available;
        }
        $this->validateResultExam($module, $schoolId, $data);
        $this->applyResultGrade($request, $module, $data);
        if ($module === 'fees') $request->validate(['amount' => ['required', 'numeric', 'min:0.01', 'max:9999999999.99']]);
        $record = DB::transaction(function () use ($data, $module, $schoolId, $request): SchoolRecord {
            if ($module === 'attendance') {
                $studentId = (int) $data['payload']['student_id'];
                // Lock the student row so concurrent requests cannot create
                // duplicate attendance entries for the same student/date.
                Student::where('school_id', $schoolId)->whereKey($studentId)->lockForUpdate()->firstOrFail();
                $attendanceDate = $data['record_date'] ?? now($request->user()->school->timezone ?: config('app.timezone'))->toDateString();
                $duplicate = SchoolRecord::where('school_id', $schoolId)
                    ->where('module', 'attendance')
                    ->whereDate('record_date', $attendanceDate)
                    ->where('payload->student_id', $studentId)
                    ->exists();
                abort_if($duplicate, 409, 'An attendance record already exists for this student on this date.');
                $data['record_date'] = $attendanceDate;
            }

            if ($module === 'payments' && !empty($data['payload']['fee_record_id'])) {
                $fee = SchoolRecord::where('school_id', $schoolId)->where('module', 'fees')->lockForUpdate()->findOrFail($data['payload']['fee_record_id']);
                abort_unless((float) ($fee->amount ?? 0) > 0, 422, 'The selected fee has no valid amount.');
                abort_unless($fee->status !== 'paid', 409, 'This fee has already been paid.');
                abort_unless((int) data_get($fee->payload, 'student_id') === (int) $data['payload']['student_id'], 422, 'The selected student does not match the student on this fee record.');
                $alreadyPaid = (float) SchoolRecord::where('school_id', $schoolId)
                    ->where('module', 'payments')
                    ->where('status', 'paid')
                    ->where('payload->fee_record_id', $fee->id)
                    ->sum('amount');
                $outstanding = round((float) $fee->amount - $alreadyPaid, 2);
                $paymentAmount = round((float) ($data['amount'] ?? $outstanding), 2);
                abort_unless($paymentAmount > 0, 422, 'Payment amount must be greater than zero.');
                abort_unless($paymentAmount <= $outstanding, 422, 'Payment amount exceeds the outstanding fee balance.');
                $data['amount'] = $paymentAmount;
                $data['payload']['balance_after_payment'] = round($outstanding - $paymentAmount, 2);
                $fee->update(['status' => $paymentAmount === $outstanding ? 'paid' : 'partial']);
            }
            $record = SchoolRecord::create($data + [
                'school_id' => $schoolId,
                'created_by' => $request->user()->id,
                'module' => $module,
                'status' => $data['status'] ?? 'active',
            ]);

            // Keep the normalized attendance table in sync while retaining the
            // legacy record as the compatibility source for existing screens.
            if ($module === 'attendance') {
                AttendanceRecord::create([
                    'school_id' => $schoolId,
                    'student_id' => (int) data_get($record->payload, 'student_id'),
                    'created_by' => $request->user()->id,
                    'source_record_id' => $record->id,
                    'attendance_date' => $record->record_date->toDateString(),
                    'status' => $record->status,
                    'title' => $record->title ?: 'Attendance',
                ]);
            } elseif ($module === 'exams') {
                ExamRecord::create([
                    'school_id' => $schoolId,
                    'created_by' => $request->user()->id,
                    'source_record_id' => $record->id,
                    'title' => $record->title ?: (string) data_get($record->payload, 'subject', 'Exam'),
                    'subject' => trim((string) data_get($record->payload, 'subject')),
                    'exam_date' => data_get($record->payload, 'exam_date') ?: $record->record_date?->toDateString(),
                    'total_marks' => (float) data_get($record->payload, 'total_marks'),
                ]);
            } elseif ($module === 'results') {
                $marks = (float) data_get($record->payload, 'marks_obtained');
                $totalMarks = (float) data_get($record->payload, 'total_marks');
                $legacyExamId = data_get($record->payload, 'exam_record_id');
                $examId = $legacyExamId
                    ? ExamRecord::where('source_record_id', (int) $legacyExamId)->where('school_id', $schoolId)->value('id')
                    : null;
                ExamResultRecord::create([
                    'school_id' => $schoolId,
                    'student_id' => (int) data_get($record->payload, 'student_id'),
                    'exam_id' => $examId,
                    'created_by' => $request->user()->id,
                    'source_record_id' => $record->id,
                    'subject' => trim((string) data_get($record->payload, 'subject')),
                    'marks_obtained' => $marks,
                    'total_marks' => $totalMarks,
                    'percentage' => round(($marks / $totalMarks) * 100, 2),
                    'grade' => data_get($record->payload, 'grade'),
                    'gpa' => data_get($record->payload, 'gpa'),
                ]);
            }

            if (in_array($module, ['classes', 'routines', 'homework', 'fees', 'payments'], true)) {
                $this->syncNormalizedLedger($record, $schoolId);
            }
            return $record;
        });
        return response()->json(['data' => $record], 201);
    }

    public function update(Request $request, string $module, SchoolRecord $record): JsonResponse
    {
        $schoolId = $this->authorizeModule($request, $module);
        abort_unless($record->school_id === $schoolId && $record->module === $module, 404);
        abort_if($module === 'payments', 409, 'Payment records are immutable. Delete and recreate only after checking the related fee status.');
        abort_unless(in_array($request->user()->role, ['school_admin', 'teacher', 'accountant'], true), 403, 'This role is read-only for school records.');
        abort_unless($request->user()->role === 'school_admin' || $record->created_by === $request->user()->id, 403, 'You may only edit your own records.');
        $data = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:180'],
            'payload' => ['sometimes', 'nullable', 'array'],
            'payload.student_id' => ['sometimes', 'integer', Rule::exists('students', 'id')->where('school_id', $schoolId)],
            'record_date' => ['sometimes', 'nullable', 'date'],
            'amount' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:9999999999.99'],
            'status' => ['sometimes', Rule::in(['active', 'draft', 'paid', 'unpaid', 'partial', 'present', 'absent', 'late', 'cancelled'])],
        ]);
        $moduleData = $request->validate($this->moduleUpdateRules($module, $schoolId));
        if (isset($moduleData['payload']) && is_array($moduleData['payload'])) {
            $data['payload'] = array_merge((array) ($data['payload'] ?? []), $moduleData['payload']);
        }

        // PATCH requests may update only one payload field. Merge with the
        // stored payload so unrelated student IDs, dates and module data survive.
        if (array_key_exists('payload', $data)) {
            $incomingPayload = (array) $data['payload'];
            $data['payload'] = array_merge((array) $record->payload, $incomingPayload);

            if ($module === 'results') {
                $marksChanged = array_key_exists('marks_obtained', $incomingPayload)
                    && (float) $incomingPayload['marks_obtained'] !== (float) data_get($record->payload, 'marks_obtained', -1);
                $totalChanged = array_key_exists('total_marks', $incomingPayload)
                    && (float) $incomingPayload['total_marks'] !== (float) data_get($record->payload, 'total_marks', -1);
                if ($marksChanged || $totalChanged) {
                    if (!array_key_exists('grade', $incomingPayload)) unset($data['payload']['grade']);
                    if (!array_key_exists('gpa', $incomingPayload)) unset($data['payload']['gpa']);
                }
            }
        }

        if ($module === 'library') {
            $payload = array_merge((array) $record->payload, (array) ($data['payload'] ?? []));
            $total = (int) data_get($payload, 'copies_total', 0);
            $available = (int) data_get($payload, 'copies_available', $total);
            abort_unless($total > 0 && $available <= $total, 422, 'Available copies cannot exceed total copies.');
        }

        $this->validateResultExam($module, $schoolId, $data);
        $this->applyResultGrade($request, $module, $data);

        if ($module === 'results') {
            $payload = array_merge((array) $record->payload, (array) ($data['payload'] ?? []));
            if (isset($payload['marks_obtained'], $payload['total_marks'])) {
                abort_unless((float) $payload['total_marks'] > 0 && (float) $payload['marks_obtained'] <= (float) $payload['total_marks'], 422, 'Marks obtained must not exceed total marks.');
            }
        }

        if ($module === 'fees') {
            // Lock the fee while checking the ledger and writing changes. Payment
            // creation uses the same lock, preventing a payment/edit race.
            DB::transaction(function () use (&$data, $record, $schoolId): void {
                $lockedFee = SchoolRecord::where('school_id', $schoolId)
                    ->where('module', 'fees')
                    ->lockForUpdate()
                    ->findOrFail($record->id);
                $hasPayment = SchoolRecord::where('school_id', $schoolId)
                    ->where('module', 'payments')
                    ->where('payload->fee_record_id', $lockedFee->id)
                    ->exists();

                if (array_key_exists('status', $data)) {
                    abort_unless(!$hasPayment, 409, 'Fee status is calculated from payment records and cannot be edited manually.');
                    abort_unless(in_array($data['status'], ['unpaid', 'active'], true), 422, 'Create a payment record to change a fee to partial or paid.');
                }

                $oldStudentId = (int) data_get($lockedFee->payload, 'student_id', 0);
                $newStudentId = (int) data_get($data['payload'] ?? [], 'student_id', $oldStudentId);
                $studentChanged = $newStudentId !== $oldStudentId;
                if ($hasPayment && (array_key_exists('amount', $data) || $studentChanged)) {
                    abort(409, 'This fee has a payment record. Delete the payment record before changing its amount or student.');
                }

                $lockedFee->update($data);
                $lockedFee->refresh();
                $this->syncNormalizedLedger($lockedFee, $schoolId);
            });
        } elseif ($module === 'exams') {
            DB::transaction(function () use (&$data, $record, $schoolId): void {
                $record->update($data);
                $record->refresh();
                ExamRecord::updateOrCreate(
                    ['source_record_id' => $record->id],
                    [
                        'school_id' => $schoolId,
                        'created_by' => $record->created_by,
                        'title' => $record->title ?: (string) data_get($record->payload, 'subject', 'Exam'),
                        'subject' => trim((string) data_get($record->payload, 'subject')),
                        'exam_date' => data_get($record->payload, 'exam_date') ?: $record->record_date?->toDateString(),
                        'total_marks' => (float) data_get($record->payload, 'total_marks'),
                    ]
                );
            });
        } elseif ($module === 'results') {
            DB::transaction(function () use (&$data, $record, $schoolId): void {
                $record->update($data);
                $record->refresh();
                $marks = (float) data_get($record->payload, 'marks_obtained');
                $totalMarks = (float) data_get($record->payload, 'total_marks');
                $legacyExamId = data_get($record->payload, 'exam_record_id');
                $examId = $legacyExamId
                    ? ExamRecord::where('source_record_id', (int) $legacyExamId)->where('school_id', $schoolId)->value('id')
                    : null;
                ExamResultRecord::updateOrCreate(
                    ['source_record_id' => $record->id],
                    [
                        'school_id' => $schoolId,
                        'student_id' => (int) data_get($record->payload, 'student_id'),
                        'exam_id' => $examId,
                        'created_by' => $record->created_by,
                        'subject' => trim((string) data_get($record->payload, 'subject')),
                        'marks_obtained' => $marks,
                        'total_marks' => $totalMarks,
                        'percentage' => round(($marks / $totalMarks) * 100, 2),
                        'grade' => data_get($record->payload, 'grade'),
                        'gpa' => data_get($record->payload, 'gpa'),
                    ]
                );
            });
        } elseif ($module === 'attendance') {
            DB::transaction(function () use (&$data, $record, $schoolId): void {
                $studentId = (int) data_get($data, 'payload.student_id', data_get($record->payload, 'student_id'));
                Student::where('school_id', $schoolId)->whereKey($studentId)->lockForUpdate()->firstOrFail();
                $attendanceDate = $data['record_date'] ?? $record->record_date?->toDateString() ?? now()->toDateString();
                $duplicate = SchoolRecord::where('school_id', $schoolId)
                    ->where('module', 'attendance')
                    ->whereDate('record_date', $attendanceDate)
                    ->where('payload->student_id', $studentId)
                    ->where('id', '!=', $record->id)
                    ->exists();
                abort_if($duplicate, 409, 'Attendance dates must be unique per student.');
                $data['record_date'] = $attendanceDate;
                $record->update($data);
                $record->refresh();

                // Update the normalized row in the same transaction. This also
                // handles legacy attendance records that have just been edited.
                AttendanceRecord::updateOrCreate(
                    ['source_record_id' => $record->id],
                    [
                        'school_id' => $schoolId,
                        'student_id' => $studentId,
                        'created_by' => $record->created_by,
                        'attendance_date' => $attendanceDate,
                        'status' => $record->status,
                        'title' => $record->title ?: 'Attendance',
                    ]
                );
            });
        } elseif (in_array($module, ['classes', 'routines', 'homework'], true)) {
            DB::transaction(function () use (&$data, $record, $schoolId): void {
                $record->update($data);
                $record->refresh();
                $this->syncNormalizedLedger($record, $schoolId);
            });
        } elseif ($module !== 'fees') {
            $record->update($data);
        }
        return response()->json(['data' => $record->fresh()]);
    }

    public function destroy(Request $request, string $module, SchoolRecord $record): JsonResponse
    {
        $schoolId = $this->authorizeModule($request, $module);
        abort_unless($record->school_id === $schoolId && $record->module === $module, 404);
        abort_unless($request->user()->role === 'school_admin', 403, 'Only a school administrator can delete records.');
        DB::transaction(function () use ($module, $record, $schoolId): void {
            if ($module === 'fees') {
                // Serialize fee deletion with payment creation/deletion. Without
                // this lock, a payment and fee deletion could race and leave an
                // orphaned receipt pointing to a missing fee.
                $lockedFee = SchoolRecord::where('school_id', $schoolId)
                    ->where('module', 'fees')
                    ->lockForUpdate()
                    ->findOrFail($record->id);
                // Check the ledger regardless of status to protect legacy data.
                $hasPayment = SchoolRecord::where('school_id', $schoolId)
                    ->where('module', 'payments')
                    ->where('payload->fee_record_id', $lockedFee->id)
                    ->exists();
                abort_if($hasPayment, 409, 'A fee with a payment record cannot be deleted.');
                $lockedFee->delete();
                return;
            }

            if ($module === 'payments' && !empty($record->payload['fee_record_id'])) {
                $fee = SchoolRecord::where('school_id', $schoolId)
                    ->where('module', 'fees')
                    ->lockForUpdate()
                    ->find($record->payload['fee_record_id']);
                if ($fee) {
                    $paid = (float) SchoolRecord::where('school_id', $schoolId)
                        ->where('module', 'payments')
                        ->where('status', 'paid')
                        ->where('payload->fee_record_id', $fee->id)
                        ->where('id', '!=', $record->id)
                        ->sum('amount');
                    $amount = (float) ($fee->amount ?? 0);
                    $status = $paid >= $amount && $amount > 0 ? 'paid' : ($paid > 0 ? 'partial' : 'unpaid');
                    $fee->update(['status' => $status]);
                }
            }

            if (in_array($module, ['classes', 'routines', 'homework', 'fees', 'payments'], true)) {
                $this->removeNormalizedLedger($record, $schoolId);
            }
            if ($module === 'attendance') {
                AttendanceRecord::where('source_record_id', $record->id)->delete();
            } elseif ($module === 'exams') {
                ExamRecord::where('source_record_id', $record->id)->delete();
            } elseif ($module === 'results') {
                ExamResultRecord::where('source_record_id', $record->id)->delete();
            }

            $record->delete();
        });
        return response()->json(['message' => 'Record deleted.']);
    }
}
