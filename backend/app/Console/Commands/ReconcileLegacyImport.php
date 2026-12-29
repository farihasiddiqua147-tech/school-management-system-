<?php

namespace App\\Console\\Commands;

use Illuminate\\Console\\Command;
use Illuminate\\Support\\Facades\\DB;

class ReconcileLegacyImport extends Command
{
    protected $signature = 'school:reconcile-legacy-import {school-id : Destination school ID}';
    protected $description = 'Compare imported legacy module row counts against the saved source manifest.';

    private const CHECKED_TABLES = [
        'settings', 'staff', 'attendance', 'homework', 'exams', 'results', 'fees',
        'fee_payments', 'notices', 'timetable', 'library_books', 'library_loans',
        'inventory_items', 'audit_logs',
    ];

    public function handle(): int
    {
        $schoolId = filter_var($this->argument('school-id'), FILTER_VALIDATE_INT);
        if (!$schoolId || $schoolId < 1) {
            $this->error('A valid school ID is required.');
            return self::FAILURE;
        }

        $marker = DB::table('school_records')
            ->where('school_id', $schoolId)
            ->where('module', 'migration_import')
            ->orderByDesc('id')
            ->first();

        if (!$marker) {
            $this->error('No completed legacy import marker was found for this school.');
            return self::FAILURE;
        }

        $manifest = json_decode((string) $marker->payload, true);
        $expected = $manifest['counts'] ?? null;
        if (!is_array($expected)) {
            $this->error('The import marker does not contain source table counts.');
            return self::FAILURE;
        }

        $actual = array_fill_keys(self::CHECKED_TABLES, 0);
        $records = DB::table('school_records')
            ->where('school_id', $schoolId)
            ->where('id', '<>', $marker->id)
            ->get(['payload']);

        foreach ($records as $record) {
            $payload = json_decode((string) $record->payload, true);
            $sourceTable = $payload['_legacy']['table'] ?? null;
            if (is_string($sourceTable) && array_key_exists($sourceTable, $actual)) {
                $actual[$sourceTable]++;
            }
        }

        $mismatches = [];
        $this->line('Legacy import row-count reconciliation for school '.$schoolId);
        $this->line('Source table | Expected | Imported | Status');
        foreach (self::CHECKED_TABLES as $table) {
            $sourceCount = (int) ($expected[$table] ?? -1);
            $importedCount = $actual[$table];
            $ok = $sourceCount >= 0 && $sourceCount === $importedCount;
            $this->line(sprintf('%s | %d | %d | %s', $table, $sourceCount, $importedCount, $ok ? 'OK' : 'MISMATCH'));
            if (!$ok) $mismatches[] = $table;
        }

        $this->line('Users/students are excluded from exact count comparison because existing matching identities may be reused. Payment gateway settings are intentionally not imported and must be reconfigured.');
        if ($mismatches) {
            $this->error('Reconciliation failed for: '.implode(', ', $mismatches));
            return self::FAILURE;
        }

        $this->info('All checked legacy module row counts match. This does not validate financial totals, normalized-table parity, or every foreign-key relationship.');
        return self::SUCCESS;
    }
}
