<?php

namespace App\Console\Commands;

use App\Models\ExamRecord;
use App\Models\SchoolRecord;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class BackfillExamRecords extends Command
{
    protected $signature = 'school:backfill-exams {--dry-run : Validate and count source rows without writing}';

    protected $description = 'Validate and copy legacy exam records into the normalized exam_records table.';

    public function handle(): int
    {
        $total = 0;
        $invalid = [];

        SchoolRecord::query()->where('module', 'exams')->orderBy('id')->chunkById(200, function ($records) use (&$total, &$invalid): void {
            foreach ($records as $record) {
                $total++;
                $subject = trim((string) data_get($record->payload, 'subject', ''));
                $marks = data_get($record->payload, 'total_marks');
                $date = data_get($record->payload, 'exam_date');

                if ($subject === '' || mb_strlen($subject) > 120 || !is_numeric($marks) || (float) $marks <= 0 || (float) $marks > 999999.99
                    || ($date !== null && $date !== '' && !strtotime((string) $date))) {
                    $invalid[] = "record_id={$record->id}: missing/invalid subject, total marks, or exam date";
                }
            }
        });

        if ($invalid) {
            $this->error('Backfill stopped: invalid source rows were found. No rows were written.');
            foreach (array_slice($invalid, 0, 20) as $issue) $this->line($issue);
            if (count($invalid) > 20) $this->line('Additional invalid rows: '.(count($invalid) - 20));
            return self::FAILURE;
        }

        if ($this->option('dry-run')) {
            $this->info("Validated {$total} legacy exam rows.");
            $this->line('Dry run complete; no rows were written.');
            return self::SUCCESS;
        }

        $written = 0;
        DB::transaction(function () use (&$written): void {
            SchoolRecord::query()->where('module', 'exams')->orderBy('id')->chunkById(200, function ($records) use (&$written): void {
                foreach ($records as $record) {
                    ExamRecord::updateOrCreate(
                        ['source_record_id' => $record->id],
                        [
                            'school_id' => $record->school_id,
                            'created_by' => $record->created_by,
                            'title' => $record->title ?: (string) data_get($record->payload, 'subject', 'Exam'),
                            'subject' => trim((string) data_get($record->payload, 'subject')),
                            'exam_date' => data_get($record->payload, 'exam_date') ?: $record->record_date?->toDateString(),
                            'total_marks' => (float) data_get($record->payload, 'total_marks'),
                        ]
                    );
                    $written++;
                }
            });
        });

        $this->info("Processed {$total} legacy exam rows. Wrote/updated {$written} normalized rows.");
        return self::SUCCESS;
    }
}
