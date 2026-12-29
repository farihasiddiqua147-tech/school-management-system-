<?php

namespace Tests\Feature;

use App\Models\ExamRecord;
use App\Models\School;
use App\Models\SchoolRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class ExamBackfillCommandTest extends TestCase
{
    use RefreshDatabase;

    private function legacyExam(array $payload = ['subject' => 'Mathematics', 'total_marks' => 100, 'exam_date' => '2026-12-20']): SchoolRecord
    {
        $school = School::create([
            'name' => 'Exam Backfill School',
            'slug' => 'exam-backfill-school',
            'email' => 'exam-backfill@example.test',
            'country_code' => 'BD',
            'currency' => 'BDT',
            'locale' => 'en',
            'timezone' => 'Asia/Dhaka',
            'status' => 'active',
        ]);

        return SchoolRecord::create([
            'school_id' => $school->id,
            'module' => 'exams',
            'title' => 'Mathematics Final',
            'payload' => $payload,
            'record_date' => '2026-12-20',
            'status' => 'active',
        ]);
    }

    public function test_exam_backfill_supports_dry_run_and_is_idempotent(): void
    {
        $source = $this->legacyExam();

        $this->assertSame(0, Artisan::call('school:backfill-exams', ['--dry-run' => true]));
        $this->assertDatabaseCount('exam_records', 0);

        $this->assertSame(0, Artisan::call('school:backfill-exams'));
        $this->assertDatabaseCount('exam_records', 1);
        $exam = ExamRecord::firstOrFail();
        $this->assertSame($source->id, $exam->source_record_id);
        $this->assertSame('Mathematics', $exam->subject);
        $this->assertSame('2026-12-20', $exam->exam_date->toDateString());

        $this->assertSame(0, Artisan::call('school:backfill-exams'));
        $this->assertDatabaseCount('exam_records', 1);
    }

    public function test_exam_backfill_refuses_invalid_rows_without_partial_writes(): void
    {
        $source = $this->legacyExam();
        SchoolRecord::create([
            'school_id' => $source->school_id,
            'module' => 'exams',
            'title' => 'Invalid exam',
            'payload' => ['subject' => '', 'total_marks' => 0],
            'record_date' => '2026-12-21',
            'status' => 'active',
        ]);

        $this->assertSame(1, Artisan::call('school:backfill-exams'));
        $this->assertDatabaseCount('exam_records', 0);
    }
}
