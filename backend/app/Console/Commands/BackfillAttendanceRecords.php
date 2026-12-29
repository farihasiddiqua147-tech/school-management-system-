<?php

namespace App\Console\Commands;

use App\Models\AttendanceRecord;
use App\Models\SchoolRecord;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class BackfillAttendanceRecords extends Command
{
    protected $signature = 'school:backfill-attendance {--dry-run : Validate and count source rows without writing}';

    protected $description = 'Copy legacy attendance records into the normalized attendance_records table safely and idempotently.';

    public function handle(): int
    {
        $expression = $this->studentIdExpression();
        $duplicates = DB::table('school_records')
            ->select('school_id', 'record_date', DB::raw($expression.' as student_id'), DB::raw('COUNT(*) as total'))
            ->where('module', 'attendance')
            ->whereNotNull('record_date')
            ->whereRaw($expression.' IS NOT NULL')
            ->groupBy('school_id', 'record_date')
            ->groupBy(DB::raw($expression))
            ->havingRaw('COUNT(*) > 1')
            ->limit(5)
            ->get();

        if ($duplicates->isNotEmpty()) {
            $this->error('Backfill stopped: duplicate legacy attendance rows exist for the same school, student, and date.');
            foreach ($duplicates as $duplicate) {
                $this->line("school_id={$duplicate->school_id}, student_id={$duplicate->student_id}, date={$duplicate->record_date}, rows={$duplicate->total}");
            }
            $this->line('Resolve these conflicts manually before running the backfill again.');
            return self::FAILURE;
        }

        // Preflight the entire source before writing anything. This avoids a
        // partially imported table when a malformed row appears near the end.
        $invalid = [];
        $total = 0;
        SchoolRecord::query()->where('module', 'attendance')->orderBy('id')->chunkById(200, function ($records) use (&$invalid, &$total): void {
            foreach ($records as $record) {
                $total++;
                $studentId = (int) data_get($record->payload, 'student_id', 0);
                $date = $record->record_date?->toDateString();
                $status = (string) $record->status;

                if ($studentId < 1 || !$date || !in_array($status, ['present', 'absent', 'late'], true)
                    || !DB::table('students')->where('id', $studentId)->where('school_id', $record->school_id)->exists()) {
                    $invalid[] = "record_id={$record->id}: missing/invalid student, date, status, or school relationship";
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
            $this->info("Validated {$total} legacy attendance rows.");
            $this->line('Dry run complete; no rows were written.');
            return self::SUCCESS;
        }

        $written = 0;
        DB::transaction(function () use (&$written): void {
            SchoolRecord::query()->where('module', 'attendance')->orderBy('id')->chunkById(200, function ($records) use (&$written): void {
                foreach ($records as $record) {
                    AttendanceRecord::updateOrCreate(
                        ['source_record_id' => $record->id],
                        [
                            'school_id' => $record->school_id,
                            'student_id' => (int) data_get($record->payload, 'student_id'),
                            'created_by' => $record->created_by,
                            'attendance_date' => $record->record_date->toDateString(),
                            'status' => $record->status,
                            'title' => $record->title ?: 'Attendance',
                        ]
                    );
                    $written++;
                }
            });
        });

        $this->info("Processed {$total} legacy attendance rows. Wrote/updated {$written} normalized rows.");
        return self::SUCCESS;
    }

    private function studentIdExpression(): string
    {
        return match (DB::getDriverName()) {
            'pgsql' => "payload->>'student_id'",
            'sqlite' => "json_extract(payload, '$.student_id')",
            default => throw new \RuntimeException('Attendance backfill supports PostgreSQL and SQLite only.'),
        };
    }
}
