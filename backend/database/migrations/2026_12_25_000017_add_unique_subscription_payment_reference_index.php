<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        // Provider references are case-insensitive after trimming. The provider
        // is part of the key because separate payment providers may issue
        // identical-looking references.
        DB::statement(
            'CREATE UNIQUE INDEX subscription_payment_method_reference_unique '
            .'ON subscription_payment_requests (method, LOWER(TRIM(transaction_reference)))'
        );
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS subscription_payment_method_reference_unique');
    }
};
