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

class PartialFeePaymentTest extends TestCase
{
    use RefreshDatabase;

    public function test_partial_fee_payments_track_outstanding_balance_and_reconcile_on_deletion(): void
    {
        $plan = Plan::create([
            'name' => 'Basic', 'code' => 'basic', 'monthly_price' => 499,
            'currency' => 'BDT', 'student_limit' => 300,
            'features' => ['all_modules'], 'is_active' => true,
        ]);
        $school = School::create([
            'name' => 'Partial Fee School', 'slug' => 'partial-fee-school',
            'email' => 'partial-fee-school@example.test', 'country_code' => 'BD',
            'currency' => 'BDT', 'locale' => 'en', 'timezone' => 'Asia/Dhaka',
            'status' => 'active',
        ]);
        Subscription::create([
            'school_id' => $school->id, 'plan_id' => $plan->id, 'status' => 'trial',
            'starts_at' => now()->subDay(), 'trial_ends_at' => now()->addDays(29),
        ]);
        $admin = User::create([
            'school_id' => $school->id, 'name' => 'School Admin',
            'email' => 'partial-fee-admin@example.test',
            'password' => Hash::make('StrongPassword123!'),
            'role' => 'school_admin', 'is_active' => true,
        ]);
        $student = Student::create([
            'school_id' => $school->id, 'admission_number' => 'PF-1',
            'name' => 'Partial Fee Student', 'class_name' => 'Class 1', 'status' => 'active',
        ]);
        $fee = SchoolRecord::create([
            'school_id' => $school->id, 'created_by' => $admin->id, 'module' => 'fees',
            'title' => 'Annual tuition', 'payload' => ['student_id' => $student->id],
            'amount' => 1000, 'status' => 'unpaid',
        ]);

        $firstPayment = $this->actingAs($admin, 'sanctum')->postJson('/api/records/payments', [
            'title' => 'First instalment', 'amount' => 400, 'status' => 'paid',
            'payload' => ['student_id' => $student->id, 'fee_record_id' => $fee->id],
        ])->assertCreated()
          ->assertJsonPath('data.payload.balance_after_payment', 600);
        $firstPaymentId = $firstPayment->json('data.id');
        $this->assertSame('partial', $fee->fresh()->status);

        $secondPayment = $this->postJson('/api/records/payments', [
            'title' => 'Second instalment', 'amount' => 300, 'status' => 'paid',
            'payload' => ['student_id' => $student->id, 'fee_record_id' => $fee->id],
        ])->assertCreated()
          ->assertJsonPath('data.payload.balance_after_payment', 300);
        $secondPaymentId = $secondPayment->json('data.id');
        $this->assertSame('partial', $fee->fresh()->status);

        $this->postJson('/api/records/payments', [
            'title' => 'Overpayment attempt', 'amount' => 301, 'status' => 'paid',
            'payload' => ['student_id' => $student->id, 'fee_record_id' => $fee->id],
        ])->assertUnprocessable();

        $this->deleteJson('/api/records/payments/'.$secondPaymentId)->assertOk();
        $this->assertSame('partial', $fee->fresh()->status);

        $this->deleteJson('/api/records/payments/'.$firstPaymentId)->assertOk();
        $this->assertSame('unpaid', $fee->fresh()->status);
    }
}
