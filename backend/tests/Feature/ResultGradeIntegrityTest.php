<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\School;
use App\Models\Student;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ResultGradeIntegrityTest extends TestCase
{
    use RefreshDatabase;

    public function test_result_grade_and_gpa_are_calculated_instead_of_trusting_client_values(): void
    {
        $plan = Plan::create([
            'name' => 'Complete', 'code' => 'result-integrity', 'monthly_price' => 999,
            'currency' => 'BDT', 'student_limit' => 500,
            'features' => ['all_modules'], 'is_active' => true,
        ]);
        $school = School::create([
            'name' => 'Result Integrity School', 'slug' => 'result-integrity-school',
            'email' => 'result-integrity@example.test', 'country_code' => 'BD',
            'currency' => 'BDT', 'locale' => 'en', 'timezone' => 'Asia/Dhaka',
            'status' => 'active',
        ]);
        Subscription::create([
            'school_id' => $school->id, 'plan_id' => $plan->id, 'status' => 'trial',
            'starts_at' => now()->subDay(), 'trial_ends_at' => now()->addDays(29),
        ]);
        $admin = User::create([
            'school_id' => $school->id, 'name' => 'School Admin',
            'email' => 'result-integrity-admin@example.test',
            'password' => Hash::make('StrongPassword123!'),
            'role' => 'school_admin', 'is_active' => true,
        ]);
        $student = Student::create([
            'school_id' => $school->id, 'admission_number' => 'RI-1',
            'name' => 'Result Integrity Student', 'class_name' => 'Class 5', 'status' => 'active',
        ]);

        $examId = $this->actingAs($admin, 'sanctum')->postJson('/api/records/exams', [
            'title' => 'Mathematics Midterm',
            'payload' => ['subject' => 'Mathematics', 'total_marks' => 100],
        ])->assertCreated()->json('data.id');

        $this->postJson('/api/records/results', [
            'title' => 'Math result',
            'payload' => [
                'student_id' => $student->id,
                'exam_record_id' => $examId,
                'subject' => 'Mathematics',
                'marks_obtained' => 85,
                'total_marks' => 100,
                'grade' => 'F',
                'gpa' => 0,
            ],
        ])->assertCreated()
            ->assertJsonPath('data.payload.grade', 'A+')
            ->assertJsonPath('data.payload.gpa', 5)
            ->assertJsonPath('data.payload.exam_record_id', $examId);

        $this->postJson('/api/records/results', [
            'title' => 'Mismatched exam result',
            'payload' => [
                'student_id' => $student->id,
                'exam_record_id' => $examId,
                'subject' => 'Mathematics',
                'marks_obtained' => 85,
                'total_marks' => 50,
            ],
        ])->assertStatus(422)
            ->assertJsonFragment(['message' => 'The result total marks must match the selected exam.']);

        $this->postJson('/api/records/results', [
            'title' => 'Mismatched subject result',
            'payload' => [
                'student_id' => $student->id,
                'exam_record_id' => $examId,
                'subject' => 'Science',
                'marks_obtained' => 85,
                'total_marks' => 100,
            ],
        ])->assertStatus(422)
            ->assertJsonFragment(['message' => 'The result subject must match the selected exam.']);

        $resultId = $this->getJson('/api/records/results')
            ->assertOk()
            ->json('data.0.id');

        $this->patchJson('/api/records/results/'.$resultId, [
            'payload' => ['marks_obtained' => 25, 'grade' => 'A+', 'gpa' => 5],
        ])->assertOk()
            ->assertJsonPath('data.payload.grade', 'F')
            ->assertJsonPath('data.payload.gpa', 0);
    }
}
