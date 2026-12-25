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

class FeeBalanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_fee_list_exposes_ledger_based_balance_after_an_installment(): void
    {
        $plan = Plan::create([
            'name' => 'Complete', 'code' => 'complete', 'monthly_price' => 999,
            'currency' => 'BDT', 'student_limit' => 500,
            'features' => ['all_modules'], 'is_active' => true,
        ]);
        $school = School::create([
            'name' => 'Fee Balance School', 'slug' => 'fee-balance-school',
            'email' => 'fee-balance@example.test', 'country_code' => 'BD',
            'currency' => 'BDT', 'locale' => 'en', 'timezone' => 'Asia/Dhaka',
            'status' => 'active',
        ]);
        Subscription::create([
            'school_id' => $school->id, 'plan_id' => $plan->id, 'status' => 'trial',
            'starts_at' => now()->subDay(), 'trial_ends_at' => now()->addDays(29),
        ]);
        $admin = User::create([
            'school_id' => $school->id, 'name' => 'School Admin',
            'email' => 'fee-balance-admin@example.test',
            'password' => Hash::make('StrongPassword123!'),
            'role' => 'school_admin', 'is_active' => true,
        ]);
        $student = Student::create([
            'school_id' => $school->id, 'admission_number' => 'FB-1',
            'name' => 'Fee Balance Student', 'class_name' => 'Class 1', 'status' => 'active',
        ]);
        $fee = SchoolRecord::create([
            'school_id' => $school->id, 'created_by' => $admin->id, 'module' => 'fees',
            'title' => 'Term fee', 'payload' => ['student_id' => $student->id],
            'amount' => 250, 'status' => 'unpaid',
        ]);

        $payment = $this->actingAs($admin, 'sanctum')->postJson('/api/records/payments', [
            'title' => 'Term fee instalment', 'amount' => 100, 'status' => 'paid',
            'payload' => ['student_id' => $student->id, 'fee_record_id' => $fee->id],
        ])->assertCreated();

        $this->assertSame('partial', $fee->fresh()->status);

        $this->getJson('/api/records/fees')
            ->assertOk()
            ->assertJsonPath('data.0.paid_amount', '100.00')
            ->assertJsonPath('data.0.balance_due', '150.00');

        $this->getJson('/api/reports/fee-receipts/'.$payment->json('data.id'))
            ->assertOk()
            ->assertJsonPath('data.fee.paid_amount', '100.00')
            ->assertJsonPath('data.fee.balance_due', '150.00')
            ->assertJsonPath('data.payment.amount', '100.00');
    }

    public function test_fully_paid_fee_is_not_returned_with_a_positive_balance(): void
    {
        $plan = Plan::create([
            'name' => 'Complete', 'code' => 'complete-paid', 'monthly_price' => 999,
            'currency' => 'BDT', 'student_limit' => 500,
            'features' => ['all_modules'], 'is_active' => true,
        ]);
        $school = School::create([
            'name' => 'Paid Fee School', 'slug' => 'paid-fee-school',
            'email' => 'paid-fee@example.test', 'country_code' => 'BD',
            'currency' => 'BDT', 'locale' => 'en', 'timezone' => 'Asia/Dhaka',
            'status' => 'active',
        ]);
        Subscription::create([
            'school_id' => $school->id, 'plan_id' => $plan->id, 'status' => 'trial',
            'starts_at' => now()->subDay(), 'trial_ends_at' => now()->addDays(29),
        ]);
        $admin = User::create([
            'school_id' => $school->id, 'name' => 'School Admin',
            'email' => 'paid-fee-admin@example.test',
            'password' => Hash::make('StrongPassword123!'),
            'role' => 'school_admin', 'is_active' => true,
        ]);
        $student = Student::create([
            'school_id' => $school->id, 'admission_number' => 'PF-1',
            'name' => 'Paid Fee Student', 'class_name' => 'Class 1', 'status' => 'active',
        ]);
        $fee = SchoolRecord::create([
            'school_id' => $school->id, 'created_by' => $admin->id, 'module' => 'fees',
            'title' => 'Annual fee', 'payload' => ['student_id' => $student->id],
            'amount' => 250, 'status' => 'paid',
        ]);

        $this->actingAs($admin, 'sanctum')->getJson('/api/records/fees')
            ->assertOk()
            ->assertJsonPath('data.0.id', $fee->id)
            ->assertJsonPath('data.0.balance_due', '0.00');
    }
}
