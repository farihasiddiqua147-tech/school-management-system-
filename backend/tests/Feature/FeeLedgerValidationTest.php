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

class FeeLedgerValidationTest extends TestCase
{
    use RefreshDatabase;

    public function test_fee_cannot_be_created_as_partial_or_paid_without_ledger_payments(): void
    {
        $plan = Plan::create([
            'name' => 'Basic', 'code' => 'basic', 'monthly_price' => 499,
            'currency' => 'BDT', 'student_limit' => 300,
            'features' => ['all_modules'], 'is_active' => true,
        ]);
        $school = School::create([
            'name' => 'Fee Integrity School', 'slug' => 'fee-integrity-school',
            'email' => 'fee-integrity-school@example.test', 'country_code' => 'BD',
            'currency' => 'BDT', 'locale' => 'en', 'timezone' => 'Asia/Dhaka',
            'status' => 'active',
        ]);
        Subscription::create([
            'school_id' => $school->id, 'plan_id' => $plan->id, 'status' => 'trial',
            'starts_at' => now()->subDay(), 'trial_ends_at' => now()->addDays(29),
        ]);
        $admin = User::create([
            'school_id' => $school->id, 'name' => 'School Admin',
            'email' => 'fee-integrity-admin@example.test',
            'password' => Hash::make('StrongPassword123!'),
            'role' => 'school_admin', 'is_active' => true,
        ]);
        $student = Student::create([
            'school_id' => $school->id, 'admission_number' => 'FI-1',
            'name' => 'Fee Integrity Student', 'class_name' => 'Class 1', 'status' => 'active',
        ]);

        $this->actingAs($admin, 'sanctum')->postJson('/api/records/fees', [
            'title' => 'Invalid partial fee', 'amount' => 500, 'status' => 'partial',
            'payload' => ['student_id' => $student->id, 'fee_type' => 'tuition'],
        ])->assertUnprocessable()->assertJsonValidationErrors(['status']);

        $fee = SchoolRecord::create([
            'school_id' => $school->id, 'created_by' => $admin->id, 'module' => 'fees',
            'title' => 'Valid unpaid fee', 'payload' => ['student_id' => $student->id, 'fee_type' => 'tuition'],
            'amount' => 500, 'status' => 'unpaid',
        ]);

        $this->patchJson('/api/records/fees/'.$fee->id, ['status' => 'paid'])
            ->assertUnprocessable();
        $this->assertSame('unpaid', $fee->fresh()->status);
        $this->assertSame(0, SchoolRecord::where('school_id', $school->id)->where('module', 'payments')->count());
    }
}
