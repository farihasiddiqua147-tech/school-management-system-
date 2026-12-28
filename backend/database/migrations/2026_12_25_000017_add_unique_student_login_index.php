<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // A student record may be linked to at most one login account. The
        // partial index allows ordinary staff/guardian accounts to keep NULL.
        // IF NOT EXISTS makes this safe when an earlier schema already added it.
        DB::statement('CREATE UNIQUE INDEX IF NOT EXISTS users_student_id_unique ON users (student_id) WHERE student_id IS NOT NULL');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS users_student_id_unique');
    }
};
