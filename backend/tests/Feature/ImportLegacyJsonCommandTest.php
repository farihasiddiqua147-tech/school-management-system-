<?php

namespace Tests\Feature;

use App\Models\School;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class ImportLegacyJsonCommandTest extends TestCase
{
    use RefreshDatabase;

    private string $exportPath;

    protected function tearDown(): void
    {
        if (isset($this->exportPath) && is_file($this->exportPath)) @unlink($this->exportPath);
        parent::tearDown();
    }

    public function test_import_dry_run_does_not_write_and_real_import_is_repeat_safe(): void
    {
        $school = School::create([
            'name' => 'Legacy Import School', 'slug' => 'legacy-import-school',
            'email' => 'legacy-school@example.test', 'country_code' => 'BD',
            'currency' => 'BDT', 'locale' => 'en', 'timezone' => 'Asia/Dhaka',
            'status' => 'active',
        ]);
        $tables = [];
        foreach (['users','settings','students','staff','attendance','homework','exams','results','fees','fee_payments','notices','timetable','library_books','library_loans','inventory_items','audit_logs','payment_gateway_settings'] as $name) {
            $tables[$name] = [];
        }
        $tables['users'] = [[
            'id' => 41, 'name' => 'Legacy Admin', 'email' => 'legacy-admin@example.test',
            'password_hash' => password_hash('temporary-test-password', PASSWORD_BCRYPT),
            'role' => 'admin', 'active' => 1, 'created_at' => '2026-01-01 00:00:00',
        ]];
        $tables['students'] = [[
            'id' => 71, 'student_code' => 'OLD-71', 'name' => 'Legacy Student',
            'class_name' => 'Class 1', 'roll' => '5', 'status' => 'active',
            'created_at' => '2026-01-01 00:00:00',
        ]];
        $this->exportPath = tempnam(sys_get_temp_dir(), 'school-import-');
        file_put_contents($this->exportPath, json_encode([
            'format' => 'school-saas-sqlite-export-v1',
            'exported_at' => '2026-01-01T00:00:00Z',
            'source' => 'school.sqlite',
            'integrity_check' => 'ok',
            'foreign_key_violations' => 0,
            'counts' => array_map('count', $tables),
            'tables' => $tables,
        ], JSON_THROW_ON_ERROR));

        $args = ['file' => $this->exportPath, '--school-id' => $school->id, '--dry-run' => true];
        $this->assertSame(0, Artisan::call('school:import-legacy-json', $args));
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('students', 0);

        $this->assertSame(0, Artisan::call('school:import-legacy-json', [
            'file' => $this->exportPath, '--school-id' => $school->id,
        ]));
        $this->assertDatabaseHas('users', ['email' => 'legacy-admin@example.test', 'school_id' => $school->id, 'role' => 'school_admin']);
        $this->assertDatabaseHas('students', ['admission_number' => 'OLD-71', 'school_id' => $school->id]);
        $this->assertDatabaseHas('school_records', ['module' => 'migration_import', 'school_id' => $school->id]);

        $this->assertSame(1, Artisan::call('school:import-legacy-json', [
            'file' => $this->exportPath, '--school-id' => $school->id,
        ]));
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('students', 1);
    }

    public function test_import_rejects_invalid_manifest_before_writing(): void
    {
        $school = School::create([
            'name' => 'Bad Manifest School', 'slug' => 'bad-manifest-school',
            'email' => 'bad-manifest@example.test', 'country_code' => 'BD',
            'currency' => 'BDT', 'locale' => 'en', 'timezone' => 'Asia/Dhaka',
            'status' => 'active',
        ]);
        $this->exportPath = tempnam(sys_get_temp_dir(), 'school-import-invalid-');
        file_put_contents($this->exportPath, json_encode(['format' => 'wrong']));
        $this->assertSame(1, Artisan::call('school:import-legacy-json', [
            'file' => $this->exportPath, '--school-id' => $school->id,
        ]));
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('school_records', 0);
    }
}
