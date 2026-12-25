<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $driver = DB::getDriverName();

        if ($driver === 'pgsql') {
            $duplicates = DB::select(<<<'SQL'
                SELECT school_id, payload->>'student_id' AS student_id, record_date, COUNT(*) AS total
                FROM school_records
                WHERE module = 'attendance'
                  AND record_date IS NOT NULL
                  AND payload->>'student_id' IS NOT NULL
                GROUP BY school_id, payload->>'student_id', record_date
                HAVING COUNT(*) > 1
                LIMIT 1
            SQL);

            if ($duplicates) {
                throw new \RuntimeException('Cannot enforce unique attendance: duplicate student/date records already exist.');
            }

            DB::statement(<<<'SQL'
                CREATE UNIQUE INDEX school_attendance_student_date_unique
                ON school_records (school_id, (payload->>'student_id'), record_date)
                WHERE module = 'attendance'
                  AND record_date IS NOT NULL
                  AND payload->>'student_id' IS NOT NULL
            SQL);

            return;
        }

        if ($driver === 'sqlite') {
            $duplicates = DB::select(<<<'SQL'
                SELECT school_id, json_extract(payload, '$.student_id') AS student_id, record_date, COUNT(*) AS total
                FROM school_records
                WHERE module = 'attendance'
                  AND record_date IS NOT NULL
                  AND json_extract(payload, '$.student_id') IS NOT NULL
                GROUP BY school_id, json_extract(payload, '$.student_id'), record_date
                HAVING COUNT(*) > 1
                LIMIT 1
            SQL);

            if ($duplicates) {
                throw new \RuntimeException('Cannot enforce unique attendance: duplicate student/date records already exist.');
            }

            DB::statement(<<<'SQL'
                CREATE UNIQUE INDEX school_attendance_student_date_unique
                ON school_records (school_id, json_extract(payload, '$.student_id'), record_date)
                WHERE module = 'attendance'
                  AND record_date IS NOT NULL
                  AND json_extract(payload, '$.student_id') IS NOT NULL
            SQL);

            return;
        }

        throw new \RuntimeException('Attendance uniqueness requires PostgreSQL or SQLite.');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS school_attendance_student_date_unique');
    }
};
