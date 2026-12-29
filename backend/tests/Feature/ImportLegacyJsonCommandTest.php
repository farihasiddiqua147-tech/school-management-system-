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
        $tables['attendance'] = [[
            'id' => 81, 'student_id' => 71, 'attendance_date' => '2026-01-02',
            'status' => 'present', 'marked_by' => 41, 'created_at' => '2026-01-02 08:00:00',
        ]];
        $tables['exams'] = [[
            'id' => 91, 'name' => 'Term Exam', 'class_name' => 'Class 1',
            'exam_date' => '2026-01-10', 'created_at' => '2026-01-03 00:00:00',
        ]];
        $tables['results'] = [[
            'id' => 101, 'exam_id' => 91, 'student_id' => 71, 'subject' => 'Math',
            'marks' => 80, 'max_marks' => 100, 'created_at' => '2026-01-11 00:00:00',
        ]];
        $tables['fees'] = [[
            'id' => 111, 'student_id' => 71, 'description' => 'Tuition fee',
            'amount' => 1000, 'paid_amount' => 300, 'due_date' => '2026-01-15',
            'status' => 'partial', 'created_at' => '2026-01-01 00:00:00',
        ]];
        $tables['fee_payments'] = [[
            'id' => 121, 'fee_id' => 111, 'receipt_no' => 'R-121', 'amount' => 300,
            'method' => 'cash', 'reference' => null, 'received_by' => 41,
            'created_at' => '2026-01-05 00:00:00',
        ]];
        $tables['timetable'] = [[
            'id' => 131, 'class_name' => 'Class 1', 'weekday' => 'Monday', 'period' => 1,
            'subject' => 'Math', 'teacher_id' => null, 'starts_at' => '09:00',
            'ends_at' => '09:45', 'room' => 'A1', 'created_at' => '2026-01-01 00:00:00',
        ]];
        $tables['library_books'] = [[
            'id' => 141, 'isbn' => 'ISBN-141', 'title' => 'Math Book', 'author' => 'A. Writer',
            'category' => 'Textbook', 'copies_total' => 2, 'copies_available' => 2,
            'created_at' => '2026-01-01 00:00:00',
        ]];
        $tables['inventory_items'] = [[
            'id' => 151, 'item_name' => 'Chalk', 'category' => 'Classroom',
            'quantity' => 10, 'unit' => 'box', 'notes' => null, 'updated_at' => '2026-01-01 00:00:00',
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
        $this->assertDatabaseHas('school_records', ['module' => 'attendance', 'school_id' => $school->id]);
        $this->assertDatabaseHas('school_records', ['module' => 'exams', 'school_id' => $school->id]);
        $this->assertDatabaseHas('school_records', ['module' => 'results', 'school_id' => $school->id]);
        $this->assertDatabaseHas('school_records', ['module' => 'fees', 'school_id' => $school->id]);
        $this->assertDatabaseHas('school_records', ['module' => 'payments', 'school_id' => $school->id]);
        $this->assertDatabaseHas('school_records', ['module' => 'routines', 'school_id' => $school->id]);
        $this->assertDatabaseHas('school_records', ['module' => 'library', 'school_id' => $school->id]);
        $this->assertDatabaseHas('school_records', ['module' => 'inventory', 'school_id' => $school->id]);
        $this->assertDatabaseHas('school_records', ['module' => 'migration_import', 'school_id' => $school->id]);

        $this->assertSame(0, Artisan::call('school:reconcile-legacy-import', ['school-id' => $school->id]));
        $this->assertStringContainsString('All checked legacy module row counts match', Artisan::output());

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
