<?php

namespace Tests\Feature;

use App\Models\ExamResultRecord;
use App\Models\School;
use App\Models\SchoolRecord;
use App\Models\Student;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class ExamResultBackfillCommandTest extends TestCase
{
    use RefreshDatabase;

    private function makeStudent(): Student
    {
        $school = School::create([
            'name' => 'Result Backfill School',
            'slug' => 'result-backfill-school',
            'email' => 'result-backfill@example.test',
            'country_code' => 'BD',
            'currency' => 'BDT',
            'locale' => 'en',
            'timezone' => 'Asia/Dhaka',
            'status' => 'active',
        ]);

        return Student::create([
            'school_id' => $school->id,
            'admission_number' => 'RB-1',
            'name' => 'Result Backfill Student',
            'class_name' => 'Class 5',
            'status' => 'active',
        ]);
    }

    public function test_result_backfill_supports_dry_run_and_is_idempotent(): void
    {
        $student = $this->makeStudent();
        $source = SchoolRecord::create([
            'school_id' => $student->school_id,
            'module' => 'results',
            'title' => 'Mathematics result',
            'payload' => [
                'student_id' => $student->id,
                'subject' => 'Mathematics',
                'marks_obtained' => 87,
                'total_marks' => 100,
                'grade' => 'A+',
                'gpa' => 5,
            ],
            'status' => 'active',
        ]);

        $this->assertSame(0, Artisan::call('school:backfill-exam-results', ['--dry-run' => true]));
        $this->assertDatabaseCount('exam_result_records', 0);

        $this->assertSame(0, Artisan::call('school:backfill-exam-results'));
        $this->assertDatabaseCount('exam_result_records', 1);
        $result = ExamResultRecord::firstOrFail();
        $this->assertSame($source->id, $result->source_record_id);
        $this->assertSame($student->id, $result->student_id);
        $this->assertSame('Mathematics', $result->subject);
        $this->assertSame('87.00', $result->marks_obtained);
        $this->assertSame('87.00', $result->percentage);
        $this->assertSame('A+', $result->grade);

        $this->assertSame(0, Artisan::call('school:backfill-exam-results'));
        $this->assertDatabaseCount('exam_result_records', 1);
    }

    public function test_result_backfill_refuses_invalid_marks_without_partial_writes(): void
    {
        $student = $this->makeStudent();
        SchoolRecord::create([
            'school_id' => $student->school_id,
            'module' => 'results',
            'title' => 'Invalid result',
            'payload' => [
                'student_id' => $student->id,
                'subject' => 'Mathematics',
                'marks_obtained' => 120,
                'total_marks' => 100,
            ],
            'status' => 'active',
        ]);

        $this->assertSame(1, Artisan::call('school:backfill-exam-results'));
        $this->assertDatabaseCount('exam_result_records', 0);
    }
}
