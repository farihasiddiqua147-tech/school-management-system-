<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Prevent duplicate login identities that differ only by email casing.
     *
     * PostgreSQL and SQLite both support expression indexes, which covers the
     * production database and the project's automated-test database.
     */
    public function up(): void
    {
        $duplicates = DB::table('users')
            ->selectRaw('LOWER(email) AS normalized_email, COUNT(*) AS duplicate_count')
            ->groupByRaw('LOWER(email)')
            ->havingRaw('COUNT(*) > 1')
            ->limit(5)
            ->get();

        if ($duplicates->isNotEmpty()) {
            $emails = $duplicates->pluck('normalized_email')->implode(', ');
            throw new \RuntimeException(
                'Cannot add case-insensitive user email uniqueness: duplicate email identities already exist. '
                .'Resolve these addresses before migrating: '.$emails
            );
        }

        DB::statement('CREATE UNIQUE INDEX IF NOT EXISTS users_email_lower_unique ON users (LOWER(email))');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX users_email_lower_unique');
    }
};
