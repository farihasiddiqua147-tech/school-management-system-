<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\School;
use App\Models\Subscription;
use App\Models\SubscriptionPaymentRequest;
use App\Models\Student;
use App\Models\User;
use App\Notifications\SchoolStatusChanged;
use Illuminate\Support\Facades\Notification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Database\QueryException;
use Tests\TestCase;

class RegistrationApprovalTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Plan::create([
            'name' => 'Basic', 'code' => 'basic', 'monthly_price' => 499,
            'currency' => 'BDT', 'student_limit' => 300,
            'features' => ['students', 'attendance', 'classes', 'notices'], 'is_active' => true,
        ]);
    }

    public function test_database_rejects_case_insensitive_duplicate_email(): void
    {
        User::create([
            'school_id' => null,
            'name' => 'First Account',
            'email' => 'db.unique@example.test',
            'password' => Hash::make('StrongPassword123!'),
            'role' => 'super_admin',
            'is_active' => true,
        ]);

        $this->expectException(QueryException::class);

        User::create([
            'school_id' => null,
            'name' => 'Second Account',
            'email' => 'DB.UNIQUE@example.test',
            'password' => Hash::make('StrongPassword123!'),
            'role' => 'super_admin',
            'is_active' => true,
        ]);
    }

    public function test_database_prevents_multiple_login_accounts_for_one_student(): void
    {
        $school = School::create([
            'name' => 'Student Account School',
            'slug' => 'student-account-school',
            'email' => 'student-school@example.test',
            'country_code' => 'BD',
            'currency' => 'BDT',
            'locale' => 'en',
            'timezone' => 'Asia/Dhaka',
            'status' => 'active',
        ]);
        $student = Student::create([
            'school_id' => $school->id,
            'admission_number' => 'STU-UNIQUE-1',
            'name' => 'One Student',
            'class_name' => 'Class 1',
            'status' => 'active',
        ]);

        User::create([
            'school_id' => $school->id,
            'student_id' => $student->id,
            'name' => 'First Student Login',
            'email' => 'student-one@example.test',
            'password' => Hash::make('StrongPassword123!'),
            'role' => 'student',
            'is_active' => true,
        ]);

        $this->expectException(QueryException::class);

        User::create([
            'school_id' => $school->id,
            'student_id' => $student->id,
            'name' => 'Second Student Login',
            'email' => 'student-two@example.test',
            'password' => Hash::make('StrongPassword123!'),
            'role' => 'student',
            'is_active' => true,
        ]);
    }

    public function test_login_normalizes_email_case_and_surrounding_whitespace(): void
    {
        $school = School::create([
            'name' => 'Login Normalization School',
            'slug' => 'login-normalization-school',
            'email' => 'school-login@example.test',
            'country_code' => 'BD',
            'currency' => 'BDT',
            'locale' => 'en',
            'timezone' => 'Asia/Dhaka',
            'status' => 'active',
        ]);
        Subscription::create([
            'school_id' => $school->id,
            'plan_id' => Plan::firstOrFail()->id,
            'status' => 'trial',
            'trial_ends_at' => now()->addDays(20),
        ]);
        User::create([
            'school_id' => $school->id,
            'name' => 'Case Normalization Owner',
            'email' => 'Mixed.Case.Owner@example.test',
            'password' => Hash::make('StrongPassword123!'),
            'role' => 'school_admin',
            'is_active' => true,
        ]);

        $this->postJson('/api/login', [
            'email' => '  mixed.case.owner@EXAMPLE.test  ',
            'password' => 'StrongPassword123!',
        ])->assertOk()
            ->assertJsonStructure(['token', 'user' => ['id', 'name', 'email', 'role']]);
    }

    public function test_registration_rejects_case_insensitive_duplicate_email(): void
    {
        User::create([
            'school_id' => null,
            'name' => 'Existing Account',
            'email' => 'Owner.MixedCase@example.test',
            'password' => Hash::make('StrongPassword123!'),
            'role' => 'super_admin',
            'is_active' => true,
        ]);

        $this->postJson('/api/register-school', [
            'school_name' => 'Duplicate Email School',
            'owner_name' => 'Another Owner',
            'email' => 'owner.mixedcase@example.test',
            'password' => 'StrongPassword123!',
            'password_confirmation' => 'StrongPassword123!',
            'plan_code' => 'basic',
        ])->assertUnprocessable()->assertJsonValidationErrors(['email']);
    }

    public function test_school_registration_waits_for_approval_and_does_not_issue_a_token(): void
    {
        $response = $this->postJson('/api/register-school', [
            'school_name' => 'New Learning School',
            'owner_name' => 'School Owner',
            'email' => 'owner@example.test',
            'password' => 'StrongPassword123!',
            'password_confirmation' => 'StrongPassword123!',
            'country_code' => 'BD',
            'currency' => 'BDT',
            'locale' => 'en',
            'plan_code' => 'basic',
        ]);

        $response->assertCreated()
            ->assertJsonMissingPath('token')
            ->assertJsonPath('school.status', 'pending');

        $school = School::where('slug', 'new-learning-school')->firstOrFail();
        $this->assertSame('pending_approval', $school->subscription->status);
        $this->assertSame('owner@example.test', User::where('school_id', $school->id)->value('email'));
        $this->postJson('/api/login', ['email' => 'owner@example.test', 'password' => 'StrongPassword123!'])->assertForbidden();
    }

    public function test_super_admin_approval_starts_a_30_day_trial_and_notifies_school_admin(): void
    {
        Notification::fake();

        $school = School::create([
            'name' => 'Approved School', 'slug' => 'approved-school', 'email' => 'approved@example.test',
            'country_code' => 'BD', 'currency' => 'BDT', 'locale' => 'en', 'timezone' => 'Asia/Dhaka', 'status' => 'pending',
        ]);
        $schoolAdmin = User::create([
            'school_id' => $school->id, 'name' => 'Owner', 'email' => 'owner-approved@example.test',
            'password' => Hash::make('StrongPassword123!'), 'role' => 'school_admin', 'is_active' => true,
        ]);
        Subscription::create(['school_id' => $school->id, 'plan_id' => Plan::firstOrFail()->id, 'status' => 'pending_approval']);
        $superAdmin = User::create([
            'school_id' => null, 'name' => 'Platform Admin', 'email' => 'platform@example.test',
            'password' => Hash::make('StrongPassword123!'), 'role' => 'super_admin', 'is_active' => true,
        ]);

        $this->actingAs($superAdmin, 'sanctum')->postJson('/api/super-admin/schools/'.$school->id.'/approve')
            ->assertOk()
            ->assertJsonPath('school.status', 'active');

        $subscription = $school->fresh()->subscription;
        $this->assertSame('trial', $subscription->status);
        $this->assertTrue($subscription->trial_ends_at->between(now()->addDays(29), now()->addDays(31)));
        Notification::assertSentTo($schoolAdmin, SchoolStatusChanged::class, function (SchoolStatusChanged $notification): bool {
            return $notification->status === 'approved' && $notification->schoolName === 'Approved School';
        });
    }


    public function test_super_admin_suspension_notifies_school_admin(): void
    {
        Notification::fake();

        $school = School::create([
            'name' => 'Suspended School', 'slug' => 'suspended-school', 'email' => 'suspended@example.test',
            'country_code' => 'BD', 'currency' => 'BDT', 'locale' => 'en', 'timezone' => 'Asia/Dhaka', 'status' => 'active',
        ]);
        $schoolAdmin = User::create([
            'school_id' => $school->id, 'name' => 'Suspended Owner', 'email' => 'suspended-owner@example.test',
            'password' => Hash::make('StrongPassword123!'), 'role' => 'school_admin', 'is_active' => true,
        ]);
        Subscription::create([
            'school_id' => $school->id, 'plan_id' => Plan::firstOrFail()->id, 'status' => 'active',
            'starts_at' => now(), 'ends_at' => now()->addDays(30),
        ]);
        $superAdmin = User::create([
            'school_id' => null, 'name' => 'Platform Admin', 'email' => 'platform-suspend@example.test',
            'password' => Hash::make('StrongPassword123!'), 'role' => 'super_admin', 'is_active' => true,
        ]);

        $this->actingAs($superAdmin, 'sanctum')
            ->postJson('/api/super-admin/schools/'.$school->id.'/suspend')
            ->assertOk();

        $this->assertSame('suspended', $school->fresh()->status);
        Notification::assertSentTo($schoolAdmin, SchoolStatusChanged::class, function (SchoolStatusChanged $notification): bool {
            return $notification->status === 'suspended' && $notification->schoolName === 'Suspended School';
        });
    }

    public function test_super_admin_payment_approval_renews_suspended_school_for_thirty_days(): void
    {
        $plan = Plan::firstOrFail();
        $school = School::create([
            'name' => 'Renewal School', 'slug' => 'renewal-school', 'email' => 'renewal@example.test',
            'country_code' => 'BD', 'currency' => 'BDT', 'locale' => 'en', 'timezone' => 'Asia/Dhaka', 'status' => 'suspended',
        ]);
        Subscription::create([
            'school_id' => $school->id, 'plan_id' => $plan->id, 'status' => 'expired',
            'starts_at' => now()->subDays(31), 'ends_at' => now()->subDay(),
        ]);
        User::create([
            'school_id' => $school->id, 'name' => 'Renewal Owner', 'email' => 'renewal-owner@example.test',
            'password' => Hash::make('StrongPassword123!'), 'role' => 'school_admin', 'is_active' => true,
        ]);
        $superAdmin = User::create([
            'school_id' => null, 'name' => 'Platform Admin', 'email' => 'platform-renewal@example.test',
            'password' => Hash::make('StrongPassword123!'), 'role' => 'super_admin', 'is_active' => true,
        ]);
        $payment = SubscriptionPaymentRequest::create([
            'school_id' => $school->id, 'plan_id' => $plan->id, 'method' => 'bkash',
            'transaction_reference' => 'TXN-RENEWAL-001', 'amount' => 499, 'currency' => 'BDT', 'status' => 'pending',
        ]);

        $this->actingAs($superAdmin, 'sanctum')->postJson('/api/super-admin/subscription-payments/'.$payment->id.'/review', [
            'decision' => 'approve', 'review_note' => 'Transaction verified',
        ])->assertOk()->assertJsonPath('data.status', 'approved');

        $this->assertSame('active', $school->fresh()->status);
        $this->assertSame('active', $school->fresh()->subscription->status);
        $this->assertTrue($school->fresh()->subscription->ends_at->isFuture());

        // A reviewed reference must not be approved twice or renew the plan again.
        $this->actingAs($superAdmin, 'sanctum')->postJson('/api/super-admin/subscription-payments/'.$payment->id.'/review', [
            'decision' => 'approve', 'review_note' => 'Duplicate review attempt',
        ])->assertStatus(409);
    }



    public function test_expired_paid_subscription_suspends_school_without_deleting_records(): void
    {
        $plan = Plan::firstOrFail();
        $school = School::create([
            'name' => 'Expired Paid School', 'slug' => 'expired-paid-school', 'email' => 'expired-paid@example.test',
            'country_code' => 'BD', 'currency' => 'BDT', 'locale' => 'en', 'timezone' => 'Asia/Dhaka', 'status' => 'active',
        ]);
        Subscription::create([
            'school_id' => $school->id, 'plan_id' => $plan->id, 'status' => 'active',
            'starts_at' => now()->subDays(31), 'ends_at' => now()->subMinute(),
        ]);

        $this->artisan('schools:expire-subscriptions')->assertExitCode(0);
        $this->assertSame('suspended', $school->fresh()->status);
        $this->assertSame('expired', $school->fresh()->subscription->status);
    }

    public function test_login_normalizes_email_case_and_whitespace(): void
    {
        User::create([
            'school_id' => null,
            'name' => 'Platform Admin',
            'email' => 'MixedCase.Login@example.test',
            'password' => Hash::make('StrongPassword123!'),
            'role' => 'super_admin',
            'is_active' => true,
        ]);

        $this->postJson('/api/login', [
            'email' => '  MIXEDCASE.LOGIN@EXAMPLE.TEST  ',
            'password' => 'StrongPassword123!',
        ])->assertOk()->assertJsonStructure(['token', 'user' => ['id', 'email', 'role']])
            ->assertJsonPath('user.email', 'MixedCase.Login@example.test');
    }

}
