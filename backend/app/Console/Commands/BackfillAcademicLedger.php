<?php

namespace App\Console\Commands;

use App\Models\ClassRoutine;
use App\Models\FeeInvoice;
use App\Models\FeePayment;
use App\Models\HomeworkAssignment;
use App\Models\SchoolClass;
use App\Models\SchoolRecord;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class BackfillAcademicLedger extends Command
{
    protected $signature = 'school:backfill-academic-ledger {--dry-run : Validate source rows without writing}';
    protected $description = 'Validate and backfill classes, routines, homework, fees and payments from legacy school records.';

    public function handle(): int
    {
        $records = SchoolRecord::query()->whereIn('module', ['classes', 'routines', 'homework', 'fees', 'payments'])
            ->orderBy('school_id')->orderBy('id')->get();
        $errors = [];
        $classKeys = [];

        foreach ($records->where('module', 'classes') as $record) {
            $name = trim((string) data_get($record->payload, 'class_name', $record->title));
            $section = trim((string) data_get($record->payload, 'section', ''));
            if ($name === '' || mb_strlen($name) > 100) $errors[] = "record_id={$record->id}: invalid class name";
            $key = $record->school_id.'|'.mb_strtolower($name).'|'.mb_strtolower($section);
            if (isset($classKeys[$key])) $errors[] = "record_id={$record->id}: duplicate class name/section";
            $classKeys[$key] = true;
        }

        foreach ($records->where('module', 'routines') as $record) {
            $name = trim((string) data_get($record->payload, 'class_name', ''));
            $subject = trim((string) data_get($record->payload, 'subject', ''));
            $start = (string) data_get($record->payload, 'start_time', '');
            $end = (string) data_get($record->payload, 'end_time', '');
            $weekday = trim((string) data_get($record->payload, 'weekday', data_get($record->payload, 'day', '')));
            if ($name === '' || $subject === '' || !preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', $start)
                || !preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', $end) || $end <= $start
                || !in_array(mb_strtolower($weekday), ['monday','tuesday','wednesday','thursday','friday','saturday','sunday','mon','tue','wed','thu','fri','sat','sun'], true)) {
                $errors[] = "record_id={$record->id}: invalid routine day, class, subject, or time";
                continue;
            }
            if (!$this->classExists($records, (int) $record->school_id, $name, (string) data_get($record->payload, 'section', ''))) {
                $errors[] = "record_id={$record->id}: routine refers to a class that cannot be mapped";
            }
        }

        foreach ($records->where('module', 'homework') as $record) {
            $studentId = data_get($record->payload, 'student_id');
            if ($studentId && !DB::table('students')->where('school_id', $record->school_id)->where('id', $studentId)->exists()) {
                $errors[] = "record_id={$record->id}: homework student is missing or belongs to another school";
            }
            $className = trim((string) data_get($record->payload, 'class_name', ''));
            if ($className !== '' && !$this->classExists($records, (int) $record->school_id, $className, (string) data_get($record->payload, 'section', ''))) {
                $errors[] = "record_id={$record->id}: homework class cannot be mapped";
            }
        }

        foreach ($records->where('module', 'fees') as $record) {
            $studentId = (int) data_get($record->payload, 'student_id', 0);
            if ($studentId < 1 || !DB::table('students')->where('school_id', $record->school_id)->where('id', $studentId)->exists()
                || !is_numeric($record->amount) || (float) $record->amount <= 0) {
                $errors[] = "record_id={$record->id}: invalid fee student or amount";
            }
        }

        $paidByFee = [];
        foreach ($records->where('module', 'payments') as $record) {
            $feeId = (int) data_get($record->payload, 'fee_record_id', 0);
            $fee = $records->first(fn ($item) => $item->id === $feeId && $item->school_id === $record->school_id && $item->module === 'fees');
            $studentId = (int) data_get($record->payload, 'student_id', 0);
            $amount = (float) $record->amount;
            if (!$fee || $studentId < 1 || $studentId !== (int) data_get($fee->payload, 'student_id', 0)
                || !DB::table('students')->where('school_id', $record->school_id)->where('id', $studentId)->exists()
                || $amount <= 0 || $record->status !== 'paid') {
                $errors[] = "record_id={$record->id}: invalid payment, fee link, student, or status";
                continue;
            }
            $paidByFee[$feeId] = round(($paidByFee[$feeId] ?? 0) + $amount, 2);
            if ($paidByFee[$feeId] > (float) $fee->amount + 0.001) $errors[] = "record_id={$record->id}: cumulative payments exceed the fee amount";
        }

        if ($errors) {
            $this->error('Backfill stopped: invalid legacy rows found. No rows were written.');
            foreach (array_slice($errors, 0, 25) as $error) $this->line($error);
            if (count($errors) > 25) $this->line('Additional invalid rows: '.(count($errors) - 25));
            return self::FAILURE;
        }
        if ($this->option('dry-run')) {
            $this->info('Validated '.$records->count().' legacy class, routine, homework, fee and payment rows.');
            $this->line('Dry run complete; no rows were written.');
            return self::SUCCESS;
        }

        DB::transaction(function () use ($records): void {
            foreach ($records->where('module', 'classes') as $record) {
                SchoolClass::updateOrCreate(['source_record_id' => $record->id], [
                    'school_id' => $record->school_id,
                    'name' => trim((string) data_get($record->payload, 'class_name', $record->title)),
                    'section' => data_get($record->payload, 'section'),
                    'room' => data_get($record->payload, 'room'),
                ]);
            }
            foreach ($records->where('module', 'routines') as $record) {
                $class = $this->findClass($records, (int) $record->school_id, (string) data_get($record->payload, 'class_name', ''), (string) data_get($record->payload, 'section', ''));
                if (!$class) continue;
                ClassRoutine::updateOrCreate(['source_record_id' => $record->id], [
                    'school_id' => $record->school_id, 'class_id' => $class->id,
                    'subject' => trim((string) data_get($record->payload, 'subject')),
                    'weekday' => ucfirst(mb_strtolower(substr((string) data_get($record->payload, 'weekday', data_get($record->payload, 'day', '')), 0, 3))),
                    'start_time' => data_get($record->payload, 'start_time'),
                    'end_time' => data_get($record->payload, 'end_time'),
                    'room' => data_get($record->payload, 'room'),
                ]);
            }
            foreach ($records->where('module', 'homework') as $record) {
                $className = (string) data_get($record->payload, 'class_name', '');
                $class = $className !== '' ? $this->findClass($records, (int) $record->school_id, $className, (string) data_get($record->payload, 'section', '')) : null;
                HomeworkAssignment::updateOrCreate(['source_record_id' => $record->id], [
                    'school_id' => $record->school_id, 'class_id' => $class?->id,
                    'student_id' => data_get($record->payload, 'student_id'),
                    'created_by' => $record->created_by, 'title' => $record->title,
                    'description' => data_get($record->payload, 'description'),
                    'due_date' => data_get($record->payload, 'due_date'),
                ]);
            }
            foreach ($records->where('module', 'fees') as $record) {
                FeeInvoice::updateOrCreate(['source_record_id' => $record->id], [
                    'school_id' => $record->school_id, 'student_id' => (int) data_get($record->payload, 'student_id'),
                    'title' => $record->title, 'amount' => $record->amount,
                    'due_date' => data_get($record->payload, 'due_date'),
                    'status' => in_array($record->status, ['unpaid','partial','paid'], true) ? $record->status : 'unpaid',
                ]);
            }
            foreach ($records->where('module', 'payments') as $record) {
                $feeId = (int) data_get($record->payload, 'fee_record_id');
                $invoice = FeeInvoice::where('school_id', $record->school_id)->where('source_record_id', $feeId)->first();
                if (!$invoice) continue;
                FeePayment::updateOrCreate(['source_record_id' => $record->id], [
                    'school_id' => $record->school_id, 'invoice_id' => $invoice->id,
                    'student_id' => (int) data_get($record->payload, 'student_id'),
                    'received_by' => $record->created_by, 'amount' => $record->amount,
                    'method' => data_get($record->payload, 'method'),
                    'transaction_reference' => data_get($record->payload, 'transaction_reference'),
                    'paid_at' => $record->created_at,
                ]);
            }
        });

        $this->info('Processed '.$records->count().' legacy rows; normalized backfill completed.');
        return self::SUCCESS;
    }

    private function matchingClassSources($records, int $schoolId, string $name, string $section = '')
    {
        $matches = $records->filter(fn ($item) => $item->school_id === $schoolId && $item->module === 'classes'
            && mb_strtolower(trim((string) data_get($item->payload, 'class_name', $item->title))) === mb_strtolower(trim($name)));

        $section = mb_strtolower(trim($section));
        if ($section !== '') {
            return $matches->filter(fn ($item) => mb_strtolower(trim((string) data_get($item->payload, 'section', ''))) === $section)->values();
        }

        // Without a section, only resolve a class name when it is unambiguous.
        return $matches->count() <= 1 ? $matches->values() : collect();
    }

    private function classExists($records, int $schoolId, string $name, string $section = ''): bool
    {
        return $name !== '' && $this->matchingClassSources($records, $schoolId, $name, $section)->isNotEmpty();
    }

    private function findClass($records, int $schoolId, string $name, string $section = ''): ?SchoolClass
    {
        $source = $this->matchingClassSources($records, $schoolId, $name, $section)->first();
        return $source ? SchoolClass::where('source_record_id', $source->id)->first() : null;
    }
}
