<?php

namespace App\Console\Commands;

use App\Models\ExamRecord;
use App\Models\ExamResultRecord;
use App\Models\SchoolRecord;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class BackfillExamResultRecords extends Command
{
    protected $signature = 'school:backfill-exam-results {--dry-run : Validate and count source rows without writing}';

    protected $description = 'Validate and copy legacy result rows into the normalized exam_result_records table.';

    public function handle(): int
    {
        $total = 0;
        $invalid = [];

        SchoolRecord::query()->where('module', 'results')->orderBy('id')->chunkById(200, function ($records) use (&$total, &$invalid): void {
            foreach ($records as $record) {
                $total++;
                $studentId = (int) data_get($record->payload, 'student_id', 0);
                $subject = trim((string) data_get($record->payload, 'subject', ''));
                $marks = data_get($record->payload, 'marks_obtained');
                $totalMarks = data_get($record->payload, 'total_marks');
                $legacyExamId = data_get($record->payload, 'exam_record_id');

                $valid = $studentId > 0
                    && DB::table('students')->where('id', $studentId)->where('school_id', $record->school_id)->exists()
                    && $subject !== '' && mb_strlen($subject) <= 120
                    && is_numeric($marks) && is_numeric($totalMarks)
                    && (float) $marks >= 0 && (float) $totalMarks > 0
                    && (float) $marks <= (float) $totalMarks
                    && (float) $totalMarks <= 999999.99;

                if ($valid && $legacyExamId !== null && $legacyExamId !== '') {
                    $valid = SchoolRecord::where('id', (int) $legacyExamId)
                        ->where('school_id', $record->school_id)
                        ->where('module', 'exams')->exists()
                        && ExamRecord::where('source_record_id', (int) $legacyExamId)
                            ->where('school_id', $record->school_id)->exists();
                }

                if (!$valid) $invalid[] = "record_id={$record->id}: invalid student, marks, subject, or exam relationship";
            }
        });

        if ($invalid) {
            $this->error('Backfill stopped: invalid source rows were found. No rows were written.');
            foreach (array_slice($invalid, 0, 20) as $issue) $this->line($issue);
            if (count($invalid) > 20) $this->line('Additional invalid rows: '.(count($invalid) - 20));
            return self::FAILURE;
        }

        if ($this->option('dry-run')) {
            $this->info("Validated {$total} legacy result rows.");
            $this->line('Dry run complete; no rows were written.');
            return self::SUCCESS;
        }

        $written = 0;
        DB::transaction(function () use (&$written): void {
            SchoolRecord::query()->where('module', 'results')->orderBy('id')->chunkById(200, function ($records) use (&$written): void {
                foreach ($records as $record) {
                    $marks = (float) data_get($record->payload, 'marks_obtained');
                    $totalMarks = (float) data_get($record->payload, 'total_marks');
                    $legacyExamId = data_get($record->payload, 'exam_record_id');
                    $examId = $legacyExamId
                        ? ExamRecord::where('source_record_id', (int) $legacyExamId)->where('school_id', $record->school_id)->value('id')
                        : null;

                    ExamResultRecord::updateOrCreate(
                        ['source_record_id' => $record->id],
                        [
                            'school_id' => $record->school_id,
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
                    $written++;
                }
            });
        });

        $this->info("Processed {$total} legacy result rows. Wrote/updated {$written} normalized rows.");
        return self::SUCCESS;
    }
}
