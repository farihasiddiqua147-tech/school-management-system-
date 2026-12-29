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
        $invalid = [];
        $duplicates = DB::table('school_records')
            ->select('school_id', 'record_date', DB::raw($this->studentIdExpression().' as student_id'), DB::raw('COUNT(*) as total'))
            ->where('module', 'attendance')
            ->whereNotNull('record_date')
            ->whereNotNull(DB::raw($this->studentIdExpression()))
            ->groupBy('school_id', 'record_date')
            ->groupBy(DB::raw($this->studentIdExpression()))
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

        $total = 0;
        $written = 0;
        SchoolRecord::query()->where('module', 'attendance')->orderBy('id')->chunkById(200, function ($records) use (&$invalid, &$total, &$written): void {
            foreach ($records as $record) {
                $total++;
                $studentId = (int) data_get($record->payload, 'student_id', 0);
                $date = $record->record_date?->toDateString();
                $status = (string) $record->status;

                if ($studentId < 1 || !$date || !in_array($status, ['present', 'absent', 'late'], true)
                    || !DB::table('students')->where('id', $studentId)->where('school_id', $record->school_id)->exists()) {
                    $invalid[] = "record_id={$record->id}: missing/invalid student, date, status, or school relationship";
                    continue;
                }

                if ($this->option('dry-run')) continue;

                AttendanceRecord::updateOrCreate(
                    ['source_record_id' => $record->id],
                    [
                        'school_id' => $record->school_id,
                        'student_id' => $studentId,
                        'created_by' => $record->created_by,
                        'attendance_date' => $date,
                        'status' => $status,
                        'title' => $record->title ?: 'Attendance',
                    ]
                );
                $written++;
            }
        });

        if ($invalid) {
            $this->error('Backfill stopped: invalid source rows were found. No automatic data repair was attempted.');
            foreach (array_slice($invalid, 0, 20) as $issue) $this->line($issue);
            if (count($invalid) > 20) $this->line('Additional invalid rows: '.(count($invalid) - 20));
            return self::FAILURE;
        }

        $verb = $this->option('dry-run') ? 'Validated' : 'Processed';
        $this->info("{$verb} {$total} legacy attendance rows.".($this->option('dry-run') ? '' : " Wrote/updated {$written} normalized rows."));
        if ($this->option('dry-run')) $this->line('No rows were written.');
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
