<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\School;
use App\Models\SchoolRecord;
use App\Models\Student;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class FeeEditLedgerSafetyTest extends TestCase
{
    use RefreshDatabase;

    public function test_fee_metadata_can_change_after_payment_but_financial_identity_cannot(): void
    {
        $plan = Plan::create([
            'name' => 'Complete', 'code' => 'fee-edit-safety', 'monthly_price' => 499,
            'currency' => 'BDT', 'student_limit' => 300,
            'features' => ['all_modules'], 'is_active' => true,
        ]);
        $school = School::create([
            'name' => 'Fee Edit School', 'slug' => 'fee-edit-school',
            'email' => 'fee-edit-school@example.test', 'country_code' => 'BD',
            'currency' => 'BDT', 'locale' => 'en', 'timezone' => 'Asia/Dhaka',
            'status' => 'active',
        ]);
        Subscription::create([
            'school_id' => $school->id, 'plan_id' => $plan->id, 'status' => 'trial',
            'starts_at' => now()->subDay(), 'trial_ends_at' => now()->addDays(29),
        ]);
        $admin = User::create([
            'school_id' => $school->id, 'name' => 'School Admin',
            'email' => 'fee-edit-admin@example.test',
            'password' => Hash::make('StrongPassword123!'),
            'role' => 'school_admin', 'is_active' => true,
        ]);
        $student = Student::create([
            'school_id' => $school->id, 'admission_number' => 'FE-1',
            'name' => 'Fee Edit Student', 'class_name' => 'Class 1', 'status' => 'active',
        ]);
        $otherStudent = Student::create([
            'school_id' => $school->id, 'admission_number' => 'FE-2',
            'name' => 'Other Student', 'class_name' => 'Class 1', 'status' => 'active',
        ]);
        $fee = SchoolRecord::create([
            'school_id' => $school->id, 'created_by' => $admin->id, 'module' => 'fees',
            'title' => 'Tuition fee', 'payload' => ['student_id' => $student->id, 'due_date' => '2026-12-31'],
            'amount' => 500, 'status' => 'unpaid',
        ]);

        $this->actingAs($admin, 'sanctum')->postJson('/api/records/payments', [
            'title' => 'Tuition instalment', 'amount' => 100, 'status' => 'paid',
            'payload' => ['student_id' => $student->id, 'fee_record_id' => $fee->id],
        ])->assertCreated();

        $this->patchJson('/api/records/fees/'.$fee->id, [
            'payload' => ['due_date' => '2027-01-15'],
        ])->assertOk()->assertJsonPath('data.payload.due_date', '2027-01-15');

        $this->patchJson('/api/records/fees/'.$fee->id, ['amount' => 600])->assertStatus(409);
        $this->patchJson('/api/records/fees/'.$fee->id, [
            'payload' => ['student_id' => $otherStudent->id],
        ])->assertStatus(409);
        $this->patchJson('/api/records/fees/'.$fee->id, ['status' => 'unpaid'])->assertStatus(409);

        $this->assertDatabaseHas('school_records', [
            'id' => $fee->id, 'amount' => 500, 'status' => 'partial',
        ]);
    }
}
