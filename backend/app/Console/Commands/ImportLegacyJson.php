<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ImportLegacyJson extends Command
{
    protected $signature = 'school:import-legacy-json
        {file : Path to a verified school-saas-sqlite-export-v1 JSON file}
        {--school-id= : Existing destination school ID}
        {--dry-run : Validate and report without writing}';

    protected $description = 'Validate and import a verified legacy SQLite export into one existing Laravel school.';

    private const TABLES = [
        'users', 'settings', 'students', 'staff', 'attendance', 'homework', 'exams',
        'results', 'fees', 'fee_payments', 'notices', 'timetable', 'library_books',
        'library_loans', 'inventory_items', 'audit_logs', 'payment_gateway_settings',
    ];

    public function handle(): int
    {
        $file = $this->argument('file');
        $schoolId = filter_var($this->option('school-id'), FILTER_VALIDATE_INT);
        if (!$schoolId || $schoolId < 1 || !Schema::hasTable('schools')
            || !DB::table('schools')->where('id', $schoolId)->exists()) {
            $this->error('Provide --school-id for an existing destination school. No school is created automatically.');
            return self::FAILURE;
        }
        if (!is_file($file) || !is_readable($file)) {
            $this->error('Export file does not exist or is not readable.');
            return self::FAILURE;
        }

        try {
            $document = json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        } catch (\Throwable $e) {
            $this->error('Export is not valid JSON: '.$e->getMessage());
            return self::FAILURE;
        }
        if (($document['format'] ?? null) !== 'school-saas-sqlite-export-v1'
            || ($document['integrity_check'] ?? null) !== 'ok'
            || (int) ($document['foreign_key_violations'] ?? -1) !== 0
            || !is_array($document['tables'] ?? null)) {
            $this->error('Export manifest/integrity metadata is missing or invalid.');
            return self::FAILURE;
        }

        $tables = $document['tables'];
        foreach (self::TABLES as $table) {
            if (!isset($tables[$table]) || !is_array($tables[$table])) {
                $this->error("Export is missing allowlisted table: {$table}");
                return self::FAILURE;
            }
            foreach ($tables[$table] as $row) {
                if (!is_array($row)) {
                    $this->error("Export contains a malformed row in {$table}.");
                    return self::FAILURE;
                }
            }
        }

        $errors = $this->validate($tables);
        if ($errors) {
            $this->error('Preflight failed; no database rows were written.');
            foreach (array_slice($errors, 0, 25) as $error) $this->line($error);
            if (count($errors) > 25) $this->line('Additional errors: '.(count($errors) - 25));
            return self::FAILURE;
        }

        $fingerprint = hash_file('sha256', $file);
        $alreadyImported = DB::table('school_records')->where('school_id', $schoolId)
            ->where('module', 'migration_import')
            ->whereJsonContains('payload', ['sha256' => $fingerprint])->exists();
        if ($alreadyImported) {
            $this->error('This exact export file has already been imported into this school. No rows were written.');
            return self::FAILURE;
        }

        $counts = [];
        foreach (self::TABLES as $table) $counts[$table] = count($tables[$table]);
        $this->info('Preflight passed for school ID '.$schoolId.'. Export row counts: '.json_encode($counts));
        if ($this->option('dry-run')) {
            $this->line('Dry run only: destination database was not changed.');
            return self::SUCCESS;
        }

        try {
            $written = DB::transaction(function () use ($tables, $schoolId, $fingerprint): array {
                $userMap = [];
                foreach ($tables['users'] as $row) {
                    $email = mb_strtolower(trim((string) ($row['email'] ?? '')));
                    $existing = DB::table('users')->whereRaw('LOWER(email) = ?', [$email])->first();
                    if ($existing) {
                        if ((int) ($existing->school_id ?? 0) !== $schoolId) {
                            throw new \RuntimeException("Email {$email} already belongs to a different school.");
                        }
                        $userMap[(string) $row['id']] = (int) $existing->id;
                        continue;
                    }
                    $passwordHash = (string) ($row['password_hash'] ?? '');
                    if (!preg_match('/^\$2[ayb]\$\d{2}\$[.\/A-Za-z0-9]{53}$|^\$argon2(id|i|d)\$/', $passwordHash)) {
                        throw new \RuntimeException("User {$email} has an unsupported password hash; import stopped to avoid locking the account.");
                    }
                    $newId = DB::table('users')->insertGetId([
                        'school_id' => $schoolId,
                        'name' => mb_substr(trim((string) $row['name']), 0, 120),
                        'email' => $email,
                        'password' => $passwordHash,
                        'role' => $this->mapRole((string) $row['role']),
                        'is_active' => (bool) ($row['active'] ?? true),
                        'created_at' => $row['created_at'] ?? now(),
                        'updated_at' => now(),
                    ]);
                    $userMap[(string) $row['id']] = (int) $newId;
                }

                $studentMap = [];
                foreach ($tables['students'] as $row) {
                    $oldId = (string) $row['id'];
                    $code = trim((string) ($row['student_code'] ?? '')) ?: 'LEGACY-'.$oldId;
                    $existing = DB::table('students')->where('school_id', $schoolId)->where('admission_number', $code)->first();
                    if ($existing) {
                        $studentMap[$oldId] = (int) $existing->id;
                        continue;
                    }
                    $newId = DB::table('students')->insertGetId([
                        'school_id' => $schoolId,
                        'admission_number' => mb_substr($code, 0, 60),
                        'name' => mb_substr(trim((string) $row['name']), 0, 160),
                        'class_name' => mb_substr(trim((string) $row['class_name']), 0, 80),
                        'section' => null,
                        'roll_number' => mb_substr((string) ($row['roll'] ?? ''), 0, 40) ?: null,
                        'guardian_name' => mb_substr((string) ($row['guardian_name'] ?? ''), 0, 160) ?: null,
                        'guardian_phone' => mb_substr((string) ($row['guardian_phone'] ?? ''), 0, 40) ?: null,
                        'status' => in_array(($row['status'] ?? 'active'), ['active','inactive','graduated','transferred'], true) ? $row['status'] : 'active',
                        'created_at' => $row['created_at'] ?? now(),
                        'updated_at' => now(),
                    ]);
                    $studentMap[$oldId] = (int) $newId;
                }

                $recordMap = [];
                $moduleRows = [
                    'attendance' => $tables['attendance'], 'homework' => $tables['homework'],
                    'exams' => $tables['exams'], 'results' => $tables['results'],
                    'fees' => $tables['fees'], 'notices' => $tables['notices'],
                    'timetable' => $tables['timetable'], 'library_books' => $tables['library_books'],
                    'library_loans' => $tables['library_loans'], 'inventory_items' => $tables['inventory_items'],
                    'staff' => $tables['staff'], 'audit_logs' => $tables['audit_logs'],
                ];
                foreach ($moduleRows as $module => $rows) {
                    foreach ($rows as $row) {
                        $payload = $row;
                        $payload['_legacy'] = ['table' => $module, 'id' => $row['id'] ?? null];
                        foreach (['student_id', 'guardian_user_id', 'created_by', 'marked_by', 'issued_by', 'actor_user_id', 'user_id', 'received_by'] as $key) {
                            if (isset($payload[$key])) {
                                $map = str_contains($key, 'student') ? $studentMap : $userMap;
                                $payload[$key] = $map[(string) $payload[$key]] ?? null;
                            }
                        }
                        if (isset($payload['exam_id'])) $payload['exam_id'] = $recordMap['exams'][(string) $payload['exam_id']] ?? null;
                        if ($module === 'results') {
                            $payload['marks_obtained'] = $row['marks'] ?? null;
                            $payload['total_marks'] = $row['max_marks'] ?? 100;
                            $payload['exam_record_id'] = $recordMap['exams'][(string) ($row['exam_id'] ?? '')] ?? null;
                        }
                        if ($module === 'timetable') {
                            $payload['class_name'] = $row['class_name'] ?? null;
                            $payload['start_time'] = $row['starts_at'] ?? null;
                            $payload['end_time'] = $row['ends_at'] ?? null;
                        }
                        if ($module === 'library_books') {
                            $payload['legacy_record_type'] = 'book';
                            $payload['copies_total'] = $row['copies_total'] ?? 1;
                            $payload['copies_available'] = $row['copies_available'] ?? 1;
                        }
                        if ($module === 'library_loans') $payload['legacy_record_type'] = 'loan';
                        if ($module === 'inventory_items') $payload['quantity'] = $row['quantity'] ?? 0;
                        $targetModule = match ($module) {
                            'timetable' => 'routines',
                            'library_books', 'library_loans' => 'library',
                            'inventory_items' => 'inventory',
                            default => $module,
                        };
                        $title = (string) ($row['title'] ?? $row['name'] ?? $row['description'] ?? $row['item_name'] ?? ucfirst($module));
                        if ($module === 'library_loans') $title = 'Legacy library loan #'.($row['id'] ?? 'unknown');
                        $date = $row['attendance_date'] ?? $row['due_date'] ?? $row['exam_date'] ?? $row['created_at'] ?? null;
                        $date = is_string($date) && preg_match('/^\d{4}-\d{2}-\d{2}/', $date) ? substr($date, 0, 10) : null;
                        $amount = is_numeric($row['amount'] ?? null) ? max(0, (float) $row['amount']) : null;
                        $recordId = DB::table('school_records')->insertGetId([
                            'school_id' => $schoolId,
                            'created_by' => isset($row['created_by']) ? ($userMap[(string) $row['created_by']] ?? null) : null,
                            'module' => mb_substr($targetModule, 0, 32),
                            'title' => mb_substr($title ?: ucfirst($module), 0, 180),
                            'payload' => json_encode($payload, JSON_THROW_ON_ERROR),
                            'record_date' => $date,
                            'amount' => $amount,
                            'status' => mb_substr((string) ($row['status'] ?? 'active'), 0, 32),
                            'created_at' => $row['created_at'] ?? now(),
                            'updated_at' => now(),
                        ]);
                        $recordMap[$module][(string) ($row['id'] ?? count($recordMap[$module] ?? []))] = (int) $recordId;
                    }
                }

                foreach ($tables['fee_payments'] as $row) {
                    $oldId = (string) ($row['id'] ?? '');
                    $payload = $row;
                    $payload['_legacy'] = ['table' => 'fee_payments', 'id' => $row['id'] ?? null];
                    $legacyFee = collect($tables['fees'])->firstWhere('id', $row['fee_id'] ?? null);
                    $payload['student_id'] = isset($legacyFee['student_id']) ? ($studentMap[(string) $legacyFee['student_id']] ?? null) : null;
                    $payload['fee_record_id'] = isset($row['fee_id']) ? ($recordMap['fees'][(string) $row['fee_id']] ?? null) : null;
                    $title = 'Fee payment'.($oldId !== '' ? ' #'.$oldId : '');
                    DB::table('school_records')->insert([
                        'school_id' => $schoolId, 'module' => 'payments', 'title' => $title,
                        'payload' => json_encode($payload, JSON_THROW_ON_ERROR),
                        'record_date' => isset($row['paid_at']) && preg_match('/^\d{4}-\d{2}-\d{2}/', (string) $row['paid_at']) ? substr((string) $row['paid_at'], 0, 10) : null,
                        'amount' => is_numeric($row['amount'] ?? null) ? max(0, (float) $row['amount']) : null,
                        'status' => 'paid', 'created_at' => $row['created_at'] ?? now(), 'updated_at' => now(),
                    ]);
                }

                foreach ($tables['settings'] as $row) {
                    DB::table('school_records')->insert([
                        'school_id' => $schoolId,
                        'module' => 'settings',
                        'title' => 'Legacy setting: '.mb_substr((string) ($row['key'] ?? 'unknown'), 0, 100),
                        'payload' => json_encode(['_legacy' => ['table' => 'settings'], 'key' => $row['key'] ?? null, 'value' => $row['value'] ?? null], JSON_THROW_ON_ERROR),
                        'status' => 'imported',
                        'created_at' => $row['updated_at'] ?? now(),
                        'updated_at' => now(),
                    ]);
                }
                DB::table('school_records')->insert([
                    'school_id' => $schoolId, 'module' => 'migration_import',
                    'title' => 'Legacy import '.substr($fingerprint, 0, 12),
                    'payload' => json_encode(['sha256' => $fingerprint, 'format' => 'school-saas-sqlite-export-v1', 'counts' => array_map('count', $tables)], JSON_THROW_ON_ERROR),
                    'status' => 'completed', 'created_at' => now(), 'updated_at' => now(),
                ]);
                return ['users' => count($userMap), 'students' => count($studentMap), 'school_records' => array_sum(array_map('count', $recordMap)) + count($tables['fee_payments'])];
            }, 3);
        } catch (\Throwable $e) {
            $this->error('Import transaction rolled back: '.$e->getMessage());
            return self::FAILURE;
        }

        $this->info('Import transaction committed: '.json_encode($written));
        $this->warn('Imported module rows are retained in school_records with _legacy source markers. Run normalized backfills only after reviewing the mapping and dry-run output.');
        $this->warn('This command does not migrate gateway credentials, subscriptions, or external provider state.');
        return self::SUCCESS;
    }

    private function validate(array $tables): array
    {
        $errors = [];
        $userEmails = [];
        $userIdsSeen = [];
        foreach ($tables['users'] as $row) {
            if (empty($row['id']) || empty($row['name']) || !filter_var($row['email'] ?? '', FILTER_VALIDATE_EMAIL) || empty($row['password_hash'])) {
                $errors[] = 'users: missing ID/name/valid email/password hash';
            }
            if (!in_array($row['role'] ?? '', ['admin', 'teacher', 'student', 'guardian', 'accountant'], true)) {
                $errors[] = 'users: unsupported role; import will not promote unknown roles to school admin';
            }
            $email = mb_strtolower(trim((string) ($row['email'] ?? '')));
            if ($email !== '' && isset($userEmails[$email])) $errors[] = 'users: duplicate email in export';
            if (isset($row['id']) && isset($userIdsSeen[(string) $row['id']])) $errors[] = 'users: duplicate source ID';
            $userEmails[$email] = true;
            $userIdsSeen[(string) ($row['id'] ?? '')] = true;
        }
        foreach ($tables['students'] as $row) {
            if (empty($row['id']) || empty($row['name']) || empty($row['class_name'])) $errors[] = 'students: missing ID/name/class_name';
        }
        $userIds = array_fill_keys(array_map(fn ($row) => (string) ($row['id'] ?? ''), $tables['users']), true);
        $studentIds = array_fill_keys(array_map(fn ($row) => (string) ($row['id'] ?? ''), $tables['students']), true);
        $examIds = array_fill_keys(array_map(fn ($row) => (string) ($row['id'] ?? ''), $tables['exams']), true);
        $feeIds = array_fill_keys(array_map(fn ($row) => (string) ($row['id'] ?? ''), $tables['fees']), true);
        $bookIds = array_fill_keys(array_map(fn ($row) => (string) ($row['id'] ?? ''), $tables['library_books']), true);
        foreach ($tables['attendance'] as $row) {
            if (!isset($studentIds[(string) ($row['student_id'] ?? '')]) || !in_array($row['status'] ?? '', ['present','absent','late','leave'], true)) {
                $errors[] = 'attendance: student reference is missing or status is invalid';
            }
        }
        foreach ($tables['results'] as $row) {
            if (!isset($studentIds[(string) ($row['student_id'] ?? '')]) || !isset($examIds[(string) ($row['exam_id'] ?? '')])) {
                $errors[] = 'results: student or exam reference is missing';
            }
            if (!is_numeric($row['marks'] ?? null) || !is_numeric($row['max_marks'] ?? null)
                || (float) $row['marks'] < 0 || (float) $row['max_marks'] <= 0
                || (float) $row['marks'] > (float) $row['max_marks']) {
                $errors[] = 'results: marks must be non-negative and not exceed max_marks';
            }
        }
        foreach ($tables['fee_payments'] as $row) {
            if (!isset($feeIds[(string) ($row['fee_id'] ?? '')]) || !is_numeric($row['amount'] ?? null) || (float) $row['amount'] <= 0) {
                $errors[] = 'fee_payments: fee reference is missing or payment amount is invalid';
            }
        }
        foreach ($tables['library_loans'] as $row) {
            if (!isset($studentIds[(string) ($row['student_id'] ?? '')]) || !isset($bookIds[(string) ($row['book_id'] ?? '')])) {
                $errors[] = 'library_loans: student or book reference is missing';
            }
        }
        foreach ($tables['staff'] as $row) {
            if (isset($row['user_id']) && !isset($userIds[(string) $row['user_id']])) $errors[] = 'staff: user reference is missing';
        }
        return $errors;
    }

    private function mapRole(string $role): string
    {
        return match ($role) {
            'admin' => 'school_admin',
            'teacher', 'student', 'guardian', 'accountant' => $role,
            default => throw new \\InvalidArgumentException('Unsupported legacy role: '.$role),
        };
    }
}
