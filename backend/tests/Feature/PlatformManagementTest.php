<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\PlatformCoupon;
use App\Models\PlatformSetting;
use App\Models\PlatformSecurityAlert;
use App\Models\School;
use App\Models\SubscriptionPaymentRequest;
use Illuminate\Database\QueryException;
use App\Models\SchoolIdentityVerificationRequest;
use App\Models\SchoolRecord;
use App\Models\Student;
use App\Models\SchoolSupportTicket;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class PlatformManagementTest extends TestCase
{
    use RefreshDatabase;

    private function plan(array $overrides = []): Plan
    {
        return Plan::create(array_merge([
            'name' => 'Basic',
            'code' => 'basic',
            'monthly_price' => 499,
            'currency' => 'BDT',
            'student_limit' => 300,
            'features' => ['students', 'attendance'],
            'country_prices' => null,
            'is_active' => true,
        ], $overrides));
    }

    private function school(string $slug, string $country = 'BD', string $currency = 'BDT'): School
    {
        $school = School::create([
            'name' => ucfirst($slug),
            'slug' => $slug,
            'email' => $slug.'@example.test',
            'country_code' => $country,
            'currency' => $currency,
            'locale' => 'en',
            'timezone' => $country === 'BD' ? 'Asia/Dhaka' : 'UTC',
            'status' => 'active',
        ]);
        Subscription::create([
            'school_id' => $school->id,
            'plan_id' => Plan::firstOrFail()->id,
            'status' => 'trial',
            'starts_at' => now(),
            'trial_ends_at' => now()->addDays(20),
        ]);
        return $school;
    }

    private function user(?int $schoolId, string $email, string $role): User
    {
        return User::create([
            'school_id' => $schoolId,
            'name' => 'Test User',
            'email' => $email,
            'password' => Hash::make('StrongPassword123!'),
            'role' => $role,
            'is_active' => true,
        ]);
    }

    public function test_all_laravel_portal_pages_render(): void
    {
        $this->get('/')->assertOk()->assertSee('School SaaS');
        $this->get('/school-portal')->assertOk();
        $this->get('/subscription')->assertOk();
        $this->get('/super-admin-dashboard')->assertOk();
    }

    public function test_super_admin_can_save_platform_settings_and_create_a_coupon(): void
    {
        $this->plan();
        $admin = $this->user(null, 'admin-platform@example.test', 'super_admin');

        $this->actingAs($admin, 'sanctum')->patchJson('/api/super-admin/settings', [
            'product_name' => 'Learning Cloud',
            'company_name' => 'SF-Core',
            'default_locale' => 'bn',
            'default_currency' => 'BDT',
            'maintenance_mode' => false,
            'payment_methods' => ['bkash' => true, 'bank_transfer' => true, 'nagad' => false],
            'primary_color' => '#123abc',
        ])->assertOk()->assertJsonPath('data.product_name', 'Learning Cloud');

        $this->actingAs($admin, 'sanctum')->postJson('/api/super-admin/coupons', [
            'code' => 'WELCOME10',
            'discount_type' => 'percent',
            'discount_value' => 10,
            'currency' => 'BDT',
            'max_redemptions' => 20,
            'is_active' => true,
        ])->assertCreated()->assertJsonPath('data.code', 'WELCOME10');

        $this->assertDatabaseHas('platform_coupons', ['code' => 'WELCOME10', 'discount_value' => 10]);
    }

    public function test_super_admin_can_save_email_notification_and_public_site_settings(): void
    {
        $admin = $this->user(null, 'extended-settings-admin@example.test', 'super_admin');

        $this->actingAs($admin, 'sanctum')->patchJson('/api/super-admin/settings', [
            'email_settings' => ['from_name' => 'Learning Cloud', 'from_address' => 'noreply@example.test', 'reply_to' => 'support@example.test'],
            'notification_settings' => ['email_enabled' => true, 'sms_enabled' => false, 'in_app_enabled' => true, 'registration_alerts' => true, 'payment_alerts' => false],
            'public_site_settings' => ['site_title' => 'Learning Cloud', 'hero_title' => 'A better school day', 'hero_description' => 'School tools in one place.', 'about_text' => 'About our platform.', 'contact_url' => 'https://example.test/contact', 'show_plans' => false, 'show_registration' => true],
        ])->assertOk()
            ->assertJsonPath('data.email_settings.from_name', 'Learning Cloud')
            ->assertJsonPath('data.notification_settings.payment_alerts', false)
            ->assertJsonPath('data.public_site_settings.show_plans', false);

        $this->getJson('/api/platform-info')
            ->assertOk()
            ->assertJsonPath('public_site_settings.hero_title', 'A better school day')
            ->assertJsonMissingPath('email_settings.from_address');
    }

    public function test_super_admin_can_upload_app_icon_and_it_is_available_in_public_info(): void
    {
        Storage::fake('public');
        $admin = $this->user(null, 'app-icon-admin@example.test', 'super_admin');

        $response = $this->actingAs($admin, 'sanctum')->post('/api/super-admin/settings/branding', [
            'app_icon' => UploadedFile::fake()->image('app-icon.png', 64, 64),
        ]);

        $response->assertOk()->assertJsonPath('data.app_icon_path', fn ($path) => is_string($path) && str_ends_with($path, '.png'));
        $path = $response->json('data.app_icon_path');
        Storage::disk('public')->assertExists($path);
        $this->getJson('/api/platform-info')->assertOk()->assertJsonPath('app_icon_path', $path);
    }

    public function test_super_admin_can_configure_country_vat_overrides(): void
    {
        $admin = $this->user(null, 'vat-settings-admin@example.test', 'super_admin');

        $this->actingAs($admin, 'sanctum')->patchJson('/api/super-admin/settings', [
            'country_vat_rates' => ['us' => 5, 'GB' => 20],
        ])->assertOk()
            ->assertJsonPath('data.country_vat_rates.US', 5)
            ->assertJsonPath('data.country_vat_rates.GB', 20);

        $this->actingAs($admin, 'sanctum')->patchJson('/api/super-admin/settings', [
            'country_vat_rates' => ['USA' => 5],
        ])->assertUnprocessable();

        $this->assertSame(['US' => 5, 'GB' => 20], PlatformSetting::firstOrFail()->country_vat_rates);
    }

    public function test_country_pricing_normalizes_codes_and_rejects_invalid_currency_values(): void
    {
        $admin = $this->user(null, 'country-pricing-admin@example.test', 'super_admin');

        $this->actingAs($admin, 'sanctum')->patchJson('/api/super-admin/settings', [
            'default_currency' => 'bdt',
            'country_pricing' => [
                'bd' => ['currency' => 'bdt', 'symbol' => '৳'],
                'us' => ['currency' => 'usd', 'symbol' => '    {
        $this->plan(['country_prices' => ['US' => ['monthly_price' => 9.99, 'currency' => 'USD']]]);
        $school = $this->school('global-school', 'US', 'USD');
        $owner = $this->user($school->id, 'global-owner@example.test', 'school_admin');
        PlatformSetting::whereKey(1)->update(['vat_rate' => 10]);
        PlatformCoupon::create([
            'code' => 'SAVE10',
            'discount_type' => 'percent',
            'discount_value' => 10,
            'currency' => 'USD',
            'is_active' => true,
        ]);

        $this->actingAs($owner, 'sanctum')->postJson('/api/coupons/validate', [
            'plan_id' => Plan::firstOrFail()->id,
            'coupon_code' => 'save10',
        ])->assertOk()
            ->assertJsonPath('data.original_amount', 9.99)
            ->assertJsonPath('data.discount_amount', 1)
            ->assertJsonPath('data.vat_amount', 0.9)
            ->assertJsonPath('data.amount', 9.89)
            ->assertJsonPath('data.currency', 'USD');
    }

    public function test_country_vat_override_is_used_in_quotes_and_payment_validation(): void
    {
        $plan = $this->plan([
            'country_prices' => ['US' => ['monthly_price' => 9.99, 'currency' => 'USD']],
        ]);
        $school = $this->school('country-vat-school', 'US', 'USD');
        $owner = $this->user($school->id, 'country-vat-owner@example.test', 'school_admin');

        $settings = PlatformSetting::firstOrCreate(['id' => 1], [
            'product_name' => 'School SaaS',
            'company_name' => 'SF-Core',
            'default_locale' => 'en',
            'default_currency' => 'BDT',
            'vat_rate' => 10,
        ]);
        $settings->update(['vat_rate' => 10, 'country_vat_rates' => ['US' => 5]]);

        $this->getJson('/api/plans?country_code=US')
            ->assertOk()
            ->assertJsonPath('data.0.vat_rate', 5)
            ->assertJsonPath('data.0.vat_amount', '0.50')
            ->assertJsonPath('data.0.total_amount', '10.49');

        $this->getJson('/api/platform-info?country_code=US')
            ->assertOk()
            ->assertJsonPath('vat_rate', 5);

        PlatformCoupon::create([
            'code' => 'USVAT10',
            'discount_type' => 'percent',
            'discount_value' => 10,
            'currency' => 'USD',
            'is_active' => true,
        ]);

        $this->actingAs($owner, 'sanctum')->postJson('/api/coupons/validate', [
            'plan_id' => $plan->id,
            'coupon_code' => 'USVAT10',
        ])->assertOk()
            ->assertJsonPath('data.discount_amount', 1)
            ->assertJsonPath('data.vat_rate', 5)
            ->assertJsonPath('data.vat_amount', 0.45)
            ->assertJsonPath('data.amount', 9.44);

        $this->actingAs($owner, 'sanctum')->postJson('/api/subscription-payments', [
            'plan_id' => $plan->id,
            'method' => 'bkash',
            'transaction_reference' => 'US-VAT-REFERENCE-001',
            'amount' => 9.44,
            'currency' => 'USD',
            'coupon_code' => 'USVAT10',
        ])->assertCreated()->assertJsonPath('data.vat_amount', '0.45');
    }

    public function test_school_support_tickets_are_tenant_scoped_and_admin_can_reply(): void
    {
        $this->plan();
        $first = $this->school('first-school');
        $second = $this->school('second-school');
        $owner = $this->user($first->id, 'first-owner@example.test', 'school_admin');
        $otherOwner = $this->user($second->id, 'second-owner@example.test', 'school_admin');
        $ticket = SchoolSupportTicket::create([
            'school_id' => $first->id,
            'created_by' => $owner->id,
            'ticket_number' => 1001,
            'subject' => 'Need attendance help',
            'description' => 'Attendance module needs assistance.',
            'category' => 'technical',
            'priority' => 'normal',
            'status' => 'open',
        ]);
        SchoolSupportTicket::create([
            'school_id' => $second->id,
            'created_by' => $otherOwner->id,
            'ticket_number' => 1002,
            'subject' => 'Other school issue',
            'description' => 'Private issue for another school.',
            'category' => 'technical',
            'priority' => 'normal',
            'status' => 'open',
        ]);

        $this->actingAs($owner, 'sanctum')->getJson('/api/support-tickets')
            ->assertOk()
            ->assertJsonPath('data.data.0.subject', 'Need attendance help')
            ->assertJsonMissing(['subject' => 'Other school issue']);

        $admin = $this->user(null, 'support-admin@example.test', 'super_admin');
        $this->actingAs($admin, 'sanctum')->patchJson('/api/super-admin/support-tickets/'.$ticket->id, [
            'status' => 'in_progress',
            'priority' => 'high',
            'reply' => 'We are reviewing the issue.',
        ])->assertOk()->assertJsonPath('data.status', 'in_progress');

        $this->assertDatabaseHas('school_support_ticket_messages', [
            'ticket_id' => $ticket->id,
            'message' => 'We are reviewing the issue.',
            'author_role' => 'super_admin',
        ]);
    }

    public function test_subscription_payment_creates_invoice_and_approval_marks_it_paid(): void
    {
        $plan = $this->plan();
        $school = $this->school('invoice-school');
        $owner = $this->user($school->id, 'invoice-owner@example.test', 'school_admin');
        $admin = $this->user(null, 'invoice-reviewer@example.test', 'super_admin');

        $submitted = $this->actingAs($owner, 'sanctum')->postJson('/api/subscription-payments', [
            'plan_id' => $plan->id,
            'method' => 'bkash',
            'transaction_reference' => 'BKASH-INV-001',
            'amount' => 499,
            'currency' => 'BDT',
        ])->assertCreated()->assertJsonPath('data.status', 'pending');

        $invoiceId = $submitted->json('data.invoice_id');
        $this->assertNotEmpty($invoiceId);
        $this->assertDatabaseHas('school_subscription_invoices', ['id' => $invoiceId, 'status' => 'issued']);

        $this->actingAs($owner, 'sanctum')->postJson('/api/subscription-payments', [
            'plan_id' => $plan->id,
            'method' => 'bkash',
            'transaction_reference' => 'BKASH-INV-002',
            'amount' => 499,
            'currency' => 'BDT',
        ])->assertStatus(409);

        $paymentId = $submitted->json('data.id');
        $this->actingAs($admin, 'sanctum')->postJson('/api/super-admin/subscription-payments/'.$paymentId.'/review', [
            'decision' => 'approve',
            'review_note' => 'Reference verified.',
        ])->assertOk();

        $this->assertDatabaseHas('school_subscription_invoices', ['id' => $invoiceId, 'status' => 'paid']);
    }

    public function test_subscription_payment_reference_cannot_be_reused_across_schools(): void
    {
        $plan = $this->plan();
        $firstSchool = $this->school('reference-first-school');
        $secondSchool = $this->school('reference-second-school');
        $firstOwner = $this->user($firstSchool->id, 'reference-first-owner@example.test', 'school_admin');
        $secondOwner = $this->user($secondSchool->id, 'reference-second-owner@example.test', 'school_admin');

        $this->actingAs($firstOwner, 'sanctum')->postJson('/api/subscription-payments', [
            'plan_id' => $plan->id,
            'method' => 'bkash',
            'transaction_reference' => 'BKASH-DUPLICATE-001',
            'amount' => 499,
            'currency' => 'BDT',
        ])->assertCreated();

        $this->actingAs($secondOwner, 'sanctum')->postJson('/api/subscription-payments', [
            'plan_id' => $plan->id,
            'method' => 'bkash',
            'transaction_reference' => '  bkash-duplicate-001  ',
            'amount' => 499,
            'currency' => 'BDT',
        ])->assertStatus(409)
            ->assertJsonPath('message', 'This transaction reference has already been submitted for this payment method.');

        $this->assertDatabaseCount('subscription_payment_requests', 1);
    }

    public function test_database_unique_index_rejects_case_insensitive_payment_reference_duplicates(): void
    {
        $plan = $this->plan();
        $firstSchool = $this->school('db-reference-first');
        $secondSchool = $this->school('db-reference-second');

        SubscriptionPaymentRequest::create([
            'school_id' => $firstSchool->id,
            'plan_id' => $plan->id,
            'method' => 'bkash',
            'transaction_reference' => 'DB-REFERENCE-001',
            'amount' => 499,
            'currency' => 'BDT',
            'status' => 'pending',
        ]);

        $this->expectException(QueryException::class);

        SubscriptionPaymentRequest::create([
            'school_id' => $secondSchool->id,
            'plan_id' => $plan->id,
            'method' => 'bkash',
            'transaction_reference' => '  db-reference-001  ',
            'amount' => 499,
            'currency' => 'BDT',
            'status' => 'pending',
        ]);
    }

    public function test_accountant_can_get_a_tenant_scoped_printable_fee_receipt(): void
    {
        $this->plan();
        $school = $this->school('receipt-school');
        $accountant = $this->user($school->id, 'receipt-accountant@example.test', 'accountant');
        $student = Student::create([
            'school_id' => $school->id,
            'admission_number' => 'ADM-001',
            'name' => 'Receipt Student',
            'class_name' => 'Class 5',
            'section' => 'A',
            'status' => 'active',
        ]);
        $fee = SchoolRecord::create([
            'school_id' => $school->id,
            'created_by' => $accountant->id,
            'module' => 'fees',
            'title' => 'Monthly fee',
            'payload' => ['student_id' => $student->id, 'fee_type' => 'Monthly'],
            'record_date' => now()->toDateString(),
            'amount' => 500,
            'status' => 'paid',
        ]);
        $payment = SchoolRecord::create([
            'school_id' => $school->id,
            'created_by' => $accountant->id,
            'module' => 'payments',
            'title' => 'Monthly fee payment',
            'payload' => ['student_id' => $student->id, 'fee_record_id' => $fee->id, 'transaction_reference' => 'CASH-001', 'payment_method' => 'cash'],
            'record_date' => now()->toDateString(),
            'amount' => 500,
            'status' => 'paid',
        ]);

        $this->actingAs($accountant, 'sanctum')->getJson('/api/reports/fee-receipts/'.$payment->id)
            ->assertOk()
            ->assertJsonPath('data.student.name', 'Receipt Student')
            ->assertJsonPath('data.fee.title', 'Monthly fee')
            ->assertJsonPath('data.payment.amount', '500.00');
    }

    public function test_super_admin_can_change_school_plan_and_extend_subscription(): void
    {
        $this->plan();
        $premium = $this->plan([
            'name' => 'Premium',
            'code' => 'premium',
            'monthly_price' => 1299,
            'student_limit' => null,
            'features' => ['all_modules'],
        ]);
        $school = $this->school('subscription-admin-school');
        $admin = $this->user(null, 'subscription-admin@example.test', 'super_admin');

        $this->actingAs($admin, 'sanctum')->patchJson('/api/super-admin/schools/'.$school->id.'/subscription', [
            'plan_id' => $premium->id,
            'status' => 'active',
            'days' => 45,
            'note' => 'Admin approved an extension.',
        ])->assertOk()->assertJsonPath('school.subscription.plan_id', $premium->id)
            ->assertJsonPath('school.subscription.status', 'active');

        $this->assertDatabaseHas('subscriptions', [
            'school_id' => $school->id,
            'plan_id' => $premium->id,
            'status' => 'active',
        ]);
        $this->assertTrue(Subscription::where('school_id', $school->id)->firstOrFail()->ends_at->isFuture());
    }

    public function test_super_admin_can_review_school_identity_verification_and_security_alerts(): void
    {
        $this->plan();
        $school = $this->school('verify-school');
        $admin = $this->user(null, 'verification-admin@example.test', 'super_admin');
        $request = SchoolIdentityVerificationRequest::create([
            'school_id' => $school->id,
            'identity_type' => 'school_registration',
            'reference_code' => 'REG-TEST-001',
            'status' => 'pending',
        ]);
        $alert = PlatformSecurityAlert::create([
            'school_id' => $school->id,
            'alert_type' => 'test_alert',
            'severity' => 'medium',
            'summary' => 'Test alert for review',
            'details' => ['source' => 'test'],
            'status' => 'open',
        ]);

        $this->actingAs($admin, 'sanctum')->patchJson('/api/super-admin/identity-verification/'.$request->id, [
            'status' => 'verified',
            'review_note' => 'Reference checked.',
        ])->assertOk()->assertJsonPath('data.status', 'verified');

        $this->actingAs($admin, 'sanctum')->patchJson('/api/super-admin/security-alerts/'.$alert->id, [
            'status' => 'resolved',
        ])->assertOk()->assertJsonPath('data.status', 'resolved');
    }
}
],
            ],
        ])->assertOk()
            ->assertJsonPath('data.default_currency', 'BDT')
            ->assertJsonPath('data.country_pricing.BD.currency', 'BDT')
            ->assertJsonPath('data.country_pricing.US.currency', 'USD');

        $this->actingAs($admin, 'sanctum')->patchJson('/api/super-admin/settings', [
            'country_pricing' => ['US' => ['currency' => 'US1', 'symbol' => '    {
        $this->plan(['country_prices' => ['US' => ['monthly_price' => 9.99, 'currency' => 'USD']]]);
        $school = $this->school('global-school', 'US', 'USD');
        $owner = $this->user($school->id, 'global-owner@example.test', 'school_admin');
        PlatformSetting::whereKey(1)->update(['vat_rate' => 10]);
        PlatformCoupon::create([
            'code' => 'SAVE10',
            'discount_type' => 'percent',
            'discount_value' => 10,
            'currency' => 'USD',
            'is_active' => true,
        ]);

        $this->actingAs($owner, 'sanctum')->postJson('/api/coupons/validate', [
            'plan_id' => Plan::firstOrFail()->id,
            'coupon_code' => 'save10',
        ])->assertOk()
            ->assertJsonPath('data.original_amount', 9.99)
            ->assertJsonPath('data.discount_amount', 1)
            ->assertJsonPath('data.vat_amount', 0.9)
            ->assertJsonPath('data.amount', 9.89)
            ->assertJsonPath('data.currency', 'USD');
    }

    public function test_country_vat_override_is_used_in_quotes_and_payment_validation(): void
    {
        $plan = $this->plan([
            'country_prices' => ['US' => ['monthly_price' => 9.99, 'currency' => 'USD']],
        ]);
        $school = $this->school('country-vat-school', 'US', 'USD');
        $owner = $this->user($school->id, 'country-vat-owner@example.test', 'school_admin');

        $settings = PlatformSetting::firstOrCreate(['id' => 1], [
            'product_name' => 'School SaaS',
            'company_name' => 'SF-Core',
            'default_locale' => 'en',
            'default_currency' => 'BDT',
            'vat_rate' => 10,
        ]);
        $settings->update(['vat_rate' => 10, 'country_vat_rates' => ['US' => 5]]);

        $this->getJson('/api/plans?country_code=US')
            ->assertOk()
            ->assertJsonPath('data.0.vat_rate', 5)
            ->assertJsonPath('data.0.vat_amount', '0.50')
            ->assertJsonPath('data.0.total_amount', '10.49');

        $this->getJson('/api/platform-info?country_code=US')
            ->assertOk()
            ->assertJsonPath('vat_rate', 5);

        PlatformCoupon::create([
            'code' => 'USVAT10',
            'discount_type' => 'percent',
            'discount_value' => 10,
            'currency' => 'USD',
            'is_active' => true,
        ]);

        $this->actingAs($owner, 'sanctum')->postJson('/api/coupons/validate', [
            'plan_id' => $plan->id,
            'coupon_code' => 'USVAT10',
        ])->assertOk()
            ->assertJsonPath('data.discount_amount', 1)
            ->assertJsonPath('data.vat_rate', 5)
            ->assertJsonPath('data.vat_amount', 0.45)
            ->assertJsonPath('data.amount', 9.44);

        $this->actingAs($owner, 'sanctum')->postJson('/api/subscription-payments', [
            'plan_id' => $plan->id,
            'method' => 'bkash',
            'transaction_reference' => 'US-VAT-REFERENCE-001',
            'amount' => 9.44,
            'currency' => 'USD',
            'coupon_code' => 'USVAT10',
        ])->assertCreated()->assertJsonPath('data.vat_amount', '0.45');
    }

    public function test_school_support_tickets_are_tenant_scoped_and_admin_can_reply(): void
    {
        $this->plan();
        $first = $this->school('first-school');
        $second = $this->school('second-school');
        $owner = $this->user($first->id, 'first-owner@example.test', 'school_admin');
        $otherOwner = $this->user($second->id, 'second-owner@example.test', 'school_admin');
        $ticket = SchoolSupportTicket::create([
            'school_id' => $first->id,
            'created_by' => $owner->id,
            'ticket_number' => 1001,
            'subject' => 'Need attendance help',
            'description' => 'Attendance module needs assistance.',
            'category' => 'technical',
            'priority' => 'normal',
            'status' => 'open',
        ]);
        SchoolSupportTicket::create([
            'school_id' => $second->id,
            'created_by' => $otherOwner->id,
            'ticket_number' => 1002,
            'subject' => 'Other school issue',
            'description' => 'Private issue for another school.',
            'category' => 'technical',
            'priority' => 'normal',
            'status' => 'open',
        ]);

        $this->actingAs($owner, 'sanctum')->getJson('/api/support-tickets')
            ->assertOk()
            ->assertJsonPath('data.data.0.subject', 'Need attendance help')
            ->assertJsonMissing(['subject' => 'Other school issue']);

        $admin = $this->user(null, 'support-admin@example.test', 'super_admin');
        $this->actingAs($admin, 'sanctum')->patchJson('/api/super-admin/support-tickets/'.$ticket->id, [
            'status' => 'in_progress',
            'priority' => 'high',
            'reply' => 'We are reviewing the issue.',
        ])->assertOk()->assertJsonPath('data.status', 'in_progress');

        $this->assertDatabaseHas('school_support_ticket_messages', [
            'ticket_id' => $ticket->id,
            'message' => 'We are reviewing the issue.',
            'author_role' => 'super_admin',
        ]);
    }

    public function test_subscription_payment_creates_invoice_and_approval_marks_it_paid(): void
    {
        $plan = $this->plan();
        $school = $this->school('invoice-school');
        $owner = $this->user($school->id, 'invoice-owner@example.test', 'school_admin');
        $admin = $this->user(null, 'invoice-reviewer@example.test', 'super_admin');

        $submitted = $this->actingAs($owner, 'sanctum')->postJson('/api/subscription-payments', [
            'plan_id' => $plan->id,
            'method' => 'bkash',
            'transaction_reference' => 'BKASH-INV-001',
            'amount' => 499,
            'currency' => 'BDT',
        ])->assertCreated()->assertJsonPath('data.status', 'pending');

        $invoiceId = $submitted->json('data.invoice_id');
        $this->assertNotEmpty($invoiceId);
        $this->assertDatabaseHas('school_subscription_invoices', ['id' => $invoiceId, 'status' => 'issued']);

        $this->actingAs($owner, 'sanctum')->postJson('/api/subscription-payments', [
            'plan_id' => $plan->id,
            'method' => 'bkash',
            'transaction_reference' => 'BKASH-INV-002',
            'amount' => 499,
            'currency' => 'BDT',
        ])->assertStatus(409);

        $paymentId = $submitted->json('data.id');
        $this->actingAs($admin, 'sanctum')->postJson('/api/super-admin/subscription-payments/'.$paymentId.'/review', [
            'decision' => 'approve',
            'review_note' => 'Reference verified.',
        ])->assertOk();

        $this->assertDatabaseHas('school_subscription_invoices', ['id' => $invoiceId, 'status' => 'paid']);
    }

    public function test_subscription_payment_reference_cannot_be_reused_across_schools(): void
    {
        $plan = $this->plan();
        $firstSchool = $this->school('reference-first-school');
        $secondSchool = $this->school('reference-second-school');
        $firstOwner = $this->user($firstSchool->id, 'reference-first-owner@example.test', 'school_admin');
        $secondOwner = $this->user($secondSchool->id, 'reference-second-owner@example.test', 'school_admin');

        $this->actingAs($firstOwner, 'sanctum')->postJson('/api/subscription-payments', [
            'plan_id' => $plan->id,
            'method' => 'bkash',
            'transaction_reference' => 'BKASH-DUPLICATE-001',
            'amount' => 499,
            'currency' => 'BDT',
        ])->assertCreated();

        $this->actingAs($secondOwner, 'sanctum')->postJson('/api/subscription-payments', [
            'plan_id' => $plan->id,
            'method' => 'bkash',
            'transaction_reference' => '  bkash-duplicate-001  ',
            'amount' => 499,
            'currency' => 'BDT',
        ])->assertStatus(409)
            ->assertJsonPath('message', 'This transaction reference has already been submitted for this payment method.');

        $this->assertDatabaseCount('subscription_payment_requests', 1);
    }

    public function test_database_unique_index_rejects_case_insensitive_payment_reference_duplicates(): void
    {
        $plan = $this->plan();
        $firstSchool = $this->school('db-reference-first');
        $secondSchool = $this->school('db-reference-second');

        SubscriptionPaymentRequest::create([
            'school_id' => $firstSchool->id,
            'plan_id' => $plan->id,
            'method' => 'bkash',
            'transaction_reference' => 'DB-REFERENCE-001',
            'amount' => 499,
            'currency' => 'BDT',
            'status' => 'pending',
        ]);

        $this->expectException(QueryException::class);

        SubscriptionPaymentRequest::create([
            'school_id' => $secondSchool->id,
            'plan_id' => $plan->id,
            'method' => 'bkash',
            'transaction_reference' => '  db-reference-001  ',
            'amount' => 499,
            'currency' => 'BDT',
            'status' => 'pending',
        ]);
    }

    public function test_accountant_can_get_a_tenant_scoped_printable_fee_receipt(): void
    {
        $this->plan();
        $school = $this->school('receipt-school');
        $accountant = $this->user($school->id, 'receipt-accountant@example.test', 'accountant');
        $student = Student::create([
            'school_id' => $school->id,
            'admission_number' => 'ADM-001',
            'name' => 'Receipt Student',
            'class_name' => 'Class 5',
            'section' => 'A',
            'status' => 'active',
        ]);
        $fee = SchoolRecord::create([
            'school_id' => $school->id,
            'created_by' => $accountant->id,
            'module' => 'fees',
            'title' => 'Monthly fee',
            'payload' => ['student_id' => $student->id, 'fee_type' => 'Monthly'],
            'record_date' => now()->toDateString(),
            'amount' => 500,
            'status' => 'paid',
        ]);
        $payment = SchoolRecord::create([
            'school_id' => $school->id,
            'created_by' => $accountant->id,
            'module' => 'payments',
            'title' => 'Monthly fee payment',
            'payload' => ['student_id' => $student->id, 'fee_record_id' => $fee->id, 'transaction_reference' => 'CASH-001', 'payment_method' => 'cash'],
            'record_date' => now()->toDateString(),
            'amount' => 500,
            'status' => 'paid',
        ]);

        $this->actingAs($accountant, 'sanctum')->getJson('/api/reports/fee-receipts/'.$payment->id)
            ->assertOk()
            ->assertJsonPath('data.student.name', 'Receipt Student')
            ->assertJsonPath('data.fee.title', 'Monthly fee')
            ->assertJsonPath('data.payment.amount', '500.00');
    }

    public function test_super_admin_can_change_school_plan_and_extend_subscription(): void
    {
        $this->plan();
        $premium = $this->plan([
            'name' => 'Premium',
            'code' => 'premium',
            'monthly_price' => 1299,
            'student_limit' => null,
            'features' => ['all_modules'],
        ]);
        $school = $this->school('subscription-admin-school');
        $admin = $this->user(null, 'subscription-admin@example.test', 'super_admin');

        $this->actingAs($admin, 'sanctum')->patchJson('/api/super-admin/schools/'.$school->id.'/subscription', [
            'plan_id' => $premium->id,
            'status' => 'active',
            'days' => 45,
            'note' => 'Admin approved an extension.',
        ])->assertOk()->assertJsonPath('school.subscription.plan_id', $premium->id)
            ->assertJsonPath('school.subscription.status', 'active');

        $this->assertDatabaseHas('subscriptions', [
            'school_id' => $school->id,
            'plan_id' => $premium->id,
            'status' => 'active',
        ]);
        $this->assertTrue(Subscription::where('school_id', $school->id)->firstOrFail()->ends_at->isFuture());
    }

    public function test_super_admin_can_review_school_identity_verification_and_security_alerts(): void
    {
        $this->plan();
        $school = $this->school('verify-school');
        $admin = $this->user(null, 'verification-admin@example.test', 'super_admin');
        $request = SchoolIdentityVerificationRequest::create([
            'school_id' => $school->id,
            'identity_type' => 'school_registration',
            'reference_code' => 'REG-TEST-001',
            'status' => 'pending',
        ]);
        $alert = PlatformSecurityAlert::create([
            'school_id' => $school->id,
            'alert_type' => 'test_alert',
            'severity' => 'medium',
            'summary' => 'Test alert for review',
            'details' => ['source' => 'test'],
            'status' => 'open',
        ]);

        $this->actingAs($admin, 'sanctum')->patchJson('/api/super-admin/identity-verification/'.$request->id, [
            'status' => 'verified',
            'review_note' => 'Reference checked.',
        ])->assertOk()->assertJsonPath('data.status', 'verified');

        $this->actingAs($admin, 'sanctum')->patchJson('/api/super-admin/security-alerts/'.$alert->id, [
            'status' => 'resolved',
        ])->assertOk()->assertJsonPath('data.status', 'resolved');
    }
}
]],
        ])->assertUnprocessable();

        $this->actingAs($admin, 'sanctum')->patchJson('/api/super-admin/settings', [
            'country_pricing' => ['USA' => ['currency' => 'USD', 'symbol' => '    {
        $this->plan(['country_prices' => ['US' => ['monthly_price' => 9.99, 'currency' => 'USD']]]);
        $school = $this->school('global-school', 'US', 'USD');
        $owner = $this->user($school->id, 'global-owner@example.test', 'school_admin');
        PlatformSetting::whereKey(1)->update(['vat_rate' => 10]);
        PlatformCoupon::create([
            'code' => 'SAVE10',
            'discount_type' => 'percent',
            'discount_value' => 10,
            'currency' => 'USD',
            'is_active' => true,
        ]);

        $this->actingAs($owner, 'sanctum')->postJson('/api/coupons/validate', [
            'plan_id' => Plan::firstOrFail()->id,
            'coupon_code' => 'save10',
        ])->assertOk()
            ->assertJsonPath('data.original_amount', 9.99)
            ->assertJsonPath('data.discount_amount', 1)
            ->assertJsonPath('data.vat_amount', 0.9)
            ->assertJsonPath('data.amount', 9.89)
            ->assertJsonPath('data.currency', 'USD');
    }

    public function test_country_vat_override_is_used_in_quotes_and_payment_validation(): void
    {
        $plan = $this->plan([
            'country_prices' => ['US' => ['monthly_price' => 9.99, 'currency' => 'USD']],
        ]);
        $school = $this->school('country-vat-school', 'US', 'USD');
        $owner = $this->user($school->id, 'country-vat-owner@example.test', 'school_admin');

        $settings = PlatformSetting::firstOrCreate(['id' => 1], [
            'product_name' => 'School SaaS',
            'company_name' => 'SF-Core',
            'default_locale' => 'en',
            'default_currency' => 'BDT',
            'vat_rate' => 10,
        ]);
        $settings->update(['vat_rate' => 10, 'country_vat_rates' => ['US' => 5]]);

        $this->getJson('/api/plans?country_code=US')
            ->assertOk()
            ->assertJsonPath('data.0.vat_rate', 5)
            ->assertJsonPath('data.0.vat_amount', '0.50')
            ->assertJsonPath('data.0.total_amount', '10.49');

        $this->getJson('/api/platform-info?country_code=US')
            ->assertOk()
            ->assertJsonPath('vat_rate', 5);

        PlatformCoupon::create([
            'code' => 'USVAT10',
            'discount_type' => 'percent',
            'discount_value' => 10,
            'currency' => 'USD',
            'is_active' => true,
        ]);

        $this->actingAs($owner, 'sanctum')->postJson('/api/coupons/validate', [
            'plan_id' => $plan->id,
            'coupon_code' => 'USVAT10',
        ])->assertOk()
            ->assertJsonPath('data.discount_amount', 1)
            ->assertJsonPath('data.vat_rate', 5)
            ->assertJsonPath('data.vat_amount', 0.45)
            ->assertJsonPath('data.amount', 9.44);

        $this->actingAs($owner, 'sanctum')->postJson('/api/subscription-payments', [
            'plan_id' => $plan->id,
            'method' => 'bkash',
            'transaction_reference' => 'US-VAT-REFERENCE-001',
            'amount' => 9.44,
            'currency' => 'USD',
            'coupon_code' => 'USVAT10',
        ])->assertCreated()->assertJsonPath('data.vat_amount', '0.45');
    }

    public function test_school_support_tickets_are_tenant_scoped_and_admin_can_reply(): void
    {
        $this->plan();
        $first = $this->school('first-school');
        $second = $this->school('second-school');
        $owner = $this->user($first->id, 'first-owner@example.test', 'school_admin');
        $otherOwner = $this->user($second->id, 'second-owner@example.test', 'school_admin');
        $ticket = SchoolSupportTicket::create([
            'school_id' => $first->id,
            'created_by' => $owner->id,
            'ticket_number' => 1001,
            'subject' => 'Need attendance help',
            'description' => 'Attendance module needs assistance.',
            'category' => 'technical',
            'priority' => 'normal',
            'status' => 'open',
        ]);
        SchoolSupportTicket::create([
            'school_id' => $second->id,
            'created_by' => $otherOwner->id,
            'ticket_number' => 1002,
            'subject' => 'Other school issue',
            'description' => 'Private issue for another school.',
            'category' => 'technical',
            'priority' => 'normal',
            'status' => 'open',
        ]);

        $this->actingAs($owner, 'sanctum')->getJson('/api/support-tickets')
            ->assertOk()
            ->assertJsonPath('data.data.0.subject', 'Need attendance help')
            ->assertJsonMissing(['subject' => 'Other school issue']);

        $admin = $this->user(null, 'support-admin@example.test', 'super_admin');
        $this->actingAs($admin, 'sanctum')->patchJson('/api/super-admin/support-tickets/'.$ticket->id, [
            'status' => 'in_progress',
            'priority' => 'high',
            'reply' => 'We are reviewing the issue.',
        ])->assertOk()->assertJsonPath('data.status', 'in_progress');

        $this->assertDatabaseHas('school_support_ticket_messages', [
            'ticket_id' => $ticket->id,
            'message' => 'We are reviewing the issue.',
            'author_role' => 'super_admin',
        ]);
    }

    public function test_subscription_payment_creates_invoice_and_approval_marks_it_paid(): void
    {
        $plan = $this->plan();
        $school = $this->school('invoice-school');
        $owner = $this->user($school->id, 'invoice-owner@example.test', 'school_admin');
        $admin = $this->user(null, 'invoice-reviewer@example.test', 'super_admin');

        $submitted = $this->actingAs($owner, 'sanctum')->postJson('/api/subscription-payments', [
            'plan_id' => $plan->id,
            'method' => 'bkash',
            'transaction_reference' => 'BKASH-INV-001',
            'amount' => 499,
            'currency' => 'BDT',
        ])->assertCreated()->assertJsonPath('data.status', 'pending');

        $invoiceId = $submitted->json('data.invoice_id');
        $this->assertNotEmpty($invoiceId);
        $this->assertDatabaseHas('school_subscription_invoices', ['id' => $invoiceId, 'status' => 'issued']);

        $this->actingAs($owner, 'sanctum')->postJson('/api/subscription-payments', [
            'plan_id' => $plan->id,
            'method' => 'bkash',
            'transaction_reference' => 'BKASH-INV-002',
            'amount' => 499,
            'currency' => 'BDT',
        ])->assertStatus(409);

        $paymentId = $submitted->json('data.id');
        $this->actingAs($admin, 'sanctum')->postJson('/api/super-admin/subscription-payments/'.$paymentId.'/review', [
            'decision' => 'approve',
            'review_note' => 'Reference verified.',
        ])->assertOk();

        $this->assertDatabaseHas('school_subscription_invoices', ['id' => $invoiceId, 'status' => 'paid']);
    }

    public function test_subscription_payment_reference_cannot_be_reused_across_schools(): void
    {
        $plan = $this->plan();
        $firstSchool = $this->school('reference-first-school');
        $secondSchool = $this->school('reference-second-school');
        $firstOwner = $this->user($firstSchool->id, 'reference-first-owner@example.test', 'school_admin');
        $secondOwner = $this->user($secondSchool->id, 'reference-second-owner@example.test', 'school_admin');

        $this->actingAs($firstOwner, 'sanctum')->postJson('/api/subscription-payments', [
            'plan_id' => $plan->id,
            'method' => 'bkash',
            'transaction_reference' => 'BKASH-DUPLICATE-001',
            'amount' => 499,
            'currency' => 'BDT',
        ])->assertCreated();

        $this->actingAs($secondOwner, 'sanctum')->postJson('/api/subscription-payments', [
            'plan_id' => $plan->id,
            'method' => 'bkash',
            'transaction_reference' => '  bkash-duplicate-001  ',
            'amount' => 499,
            'currency' => 'BDT',
        ])->assertStatus(409)
            ->assertJsonPath('message', 'This transaction reference has already been submitted for this payment method.');

        $this->assertDatabaseCount('subscription_payment_requests', 1);
    }

    public function test_database_unique_index_rejects_case_insensitive_payment_reference_duplicates(): void
    {
        $plan = $this->plan();
        $firstSchool = $this->school('db-reference-first');
        $secondSchool = $this->school('db-reference-second');

        SubscriptionPaymentRequest::create([
            'school_id' => $firstSchool->id,
            'plan_id' => $plan->id,
            'method' => 'bkash',
            'transaction_reference' => 'DB-REFERENCE-001',
            'amount' => 499,
            'currency' => 'BDT',
            'status' => 'pending',
        ]);

        $this->expectException(QueryException::class);

        SubscriptionPaymentRequest::create([
            'school_id' => $secondSchool->id,
            'plan_id' => $plan->id,
            'method' => 'bkash',
            'transaction_reference' => '  db-reference-001  ',
            'amount' => 499,
            'currency' => 'BDT',
            'status' => 'pending',
        ]);
    }

    public function test_accountant_can_get_a_tenant_scoped_printable_fee_receipt(): void
    {
        $this->plan();
        $school = $this->school('receipt-school');
        $accountant = $this->user($school->id, 'receipt-accountant@example.test', 'accountant');
        $student = Student::create([
            'school_id' => $school->id,
            'admission_number' => 'ADM-001',
            'name' => 'Receipt Student',
            'class_name' => 'Class 5',
            'section' => 'A',
            'status' => 'active',
        ]);
        $fee = SchoolRecord::create([
            'school_id' => $school->id,
            'created_by' => $accountant->id,
            'module' => 'fees',
            'title' => 'Monthly fee',
            'payload' => ['student_id' => $student->id, 'fee_type' => 'Monthly'],
            'record_date' => now()->toDateString(),
            'amount' => 500,
            'status' => 'paid',
        ]);
        $payment = SchoolRecord::create([
            'school_id' => $school->id,
            'created_by' => $accountant->id,
            'module' => 'payments',
            'title' => 'Monthly fee payment',
            'payload' => ['student_id' => $student->id, 'fee_record_id' => $fee->id, 'transaction_reference' => 'CASH-001', 'payment_method' => 'cash'],
            'record_date' => now()->toDateString(),
            'amount' => 500,
            'status' => 'paid',
        ]);

        $this->actingAs($accountant, 'sanctum')->getJson('/api/reports/fee-receipts/'.$payment->id)
            ->assertOk()
            ->assertJsonPath('data.student.name', 'Receipt Student')
            ->assertJsonPath('data.fee.title', 'Monthly fee')
            ->assertJsonPath('data.payment.amount', '500.00');
    }

    public function test_super_admin_can_change_school_plan_and_extend_subscription(): void
    {
        $this->plan();
        $premium = $this->plan([
            'name' => 'Premium',
            'code' => 'premium',
            'monthly_price' => 1299,
            'student_limit' => null,
            'features' => ['all_modules'],
        ]);
        $school = $this->school('subscription-admin-school');
        $admin = $this->user(null, 'subscription-admin@example.test', 'super_admin');

        $this->actingAs($admin, 'sanctum')->patchJson('/api/super-admin/schools/'.$school->id.'/subscription', [
            'plan_id' => $premium->id,
            'status' => 'active',
            'days' => 45,
            'note' => 'Admin approved an extension.',
        ])->assertOk()->assertJsonPath('school.subscription.plan_id', $premium->id)
            ->assertJsonPath('school.subscription.status', 'active');

        $this->assertDatabaseHas('subscriptions', [
            'school_id' => $school->id,
            'plan_id' => $premium->id,
            'status' => 'active',
        ]);
        $this->assertTrue(Subscription::where('school_id', $school->id)->firstOrFail()->ends_at->isFuture());
    }

    public function test_super_admin_can_review_school_identity_verification_and_security_alerts(): void
    {
        $this->plan();
        $school = $this->school('verify-school');
        $admin = $this->user(null, 'verification-admin@example.test', 'super_admin');
        $request = SchoolIdentityVerificationRequest::create([
            'school_id' => $school->id,
            'identity_type' => 'school_registration',
            'reference_code' => 'REG-TEST-001',
            'status' => 'pending',
        ]);
        $alert = PlatformSecurityAlert::create([
            'school_id' => $school->id,
            'alert_type' => 'test_alert',
            'severity' => 'medium',
            'summary' => 'Test alert for review',
            'details' => ['source' => 'test'],
            'status' => 'open',
        ]);

        $this->actingAs($admin, 'sanctum')->patchJson('/api/super-admin/identity-verification/'.$request->id, [
            'status' => 'verified',
            'review_note' => 'Reference checked.',
        ])->assertOk()->assertJsonPath('data.status', 'verified');

        $this->actingAs($admin, 'sanctum')->patchJson('/api/super-admin/security-alerts/'.$alert->id, [
            'status' => 'resolved',
        ])->assertOk()->assertJsonPath('data.status', 'resolved');
    }
}
]],
        ])->assertUnprocessable();
    }

    public function test_coupon_validation_uses_the_schools_country_specific_plan_price(): void
    {
        $this->plan(['country_prices' => ['US' => ['monthly_price' => 9.99, 'currency' => 'USD']]]);
        $school = $this->school('global-school', 'US', 'USD');
        $owner = $this->user($school->id, 'global-owner@example.test', 'school_admin');
        PlatformSetting::whereKey(1)->update(['vat_rate' => 10]);
        PlatformCoupon::create([
            'code' => 'SAVE10',
            'discount_type' => 'percent',
            'discount_value' => 10,
            'currency' => 'USD',
            'is_active' => true,
        ]);

        $this->actingAs($owner, 'sanctum')->postJson('/api/coupons/validate', [
            'plan_id' => Plan::firstOrFail()->id,
            'coupon_code' => 'save10',
        ])->assertOk()
            ->assertJsonPath('data.original_amount', 9.99)
            ->assertJsonPath('data.discount_amount', 1)
            ->assertJsonPath('data.vat_amount', 0.9)
            ->assertJsonPath('data.amount', 9.89)
            ->assertJsonPath('data.currency', 'USD');
    }

    public function test_country_vat_override_is_used_in_quotes_and_payment_validation(): void
    {
        $plan = $this->plan([
            'country_prices' => ['US' => ['monthly_price' => 9.99, 'currency' => 'USD']],
        ]);
        $school = $this->school('country-vat-school', 'US', 'USD');
        $owner = $this->user($school->id, 'country-vat-owner@example.test', 'school_admin');

        $settings = PlatformSetting::firstOrCreate(['id' => 1], [
            'product_name' => 'School SaaS',
            'company_name' => 'SF-Core',
            'default_locale' => 'en',
            'default_currency' => 'BDT',
            'vat_rate' => 10,
        ]);
        $settings->update(['vat_rate' => 10, 'country_vat_rates' => ['US' => 5]]);

        $this->getJson('/api/plans?country_code=US')
            ->assertOk()
            ->assertJsonPath('data.0.vat_rate', 5)
            ->assertJsonPath('data.0.vat_amount', '0.50')
            ->assertJsonPath('data.0.total_amount', '10.49');

        $this->getJson('/api/platform-info?country_code=US')
            ->assertOk()
            ->assertJsonPath('vat_rate', 5);

        PlatformCoupon::create([
            'code' => 'USVAT10',
            'discount_type' => 'percent',
            'discount_value' => 10,
            'currency' => 'USD',
            'is_active' => true,
        ]);

        $this->actingAs($owner, 'sanctum')->postJson('/api/coupons/validate', [
            'plan_id' => $plan->id,
            'coupon_code' => 'USVAT10',
        ])->assertOk()
            ->assertJsonPath('data.discount_amount', 1)
            ->assertJsonPath('data.vat_rate', 5)
            ->assertJsonPath('data.vat_amount', 0.45)
            ->assertJsonPath('data.amount', 9.44);

        $this->actingAs($owner, 'sanctum')->postJson('/api/subscription-payments', [
            'plan_id' => $plan->id,
            'method' => 'bkash',
            'transaction_reference' => 'US-VAT-REFERENCE-001',
            'amount' => 9.44,
            'currency' => 'USD',
            'coupon_code' => 'USVAT10',
        ])->assertCreated()->assertJsonPath('data.vat_amount', '0.45');
    }

    public function test_school_support_tickets_are_tenant_scoped_and_admin_can_reply(): void
    {
        $this->plan();
        $first = $this->school('first-school');
        $second = $this->school('second-school');
        $owner = $this->user($first->id, 'first-owner@example.test', 'school_admin');
        $otherOwner = $this->user($second->id, 'second-owner@example.test', 'school_admin');
        $ticket = SchoolSupportTicket::create([
            'school_id' => $first->id,
            'created_by' => $owner->id,
            'ticket_number' => 1001,
            'subject' => 'Need attendance help',
            'description' => 'Attendance module needs assistance.',
            'category' => 'technical',
            'priority' => 'normal',
            'status' => 'open',
        ]);
        SchoolSupportTicket::create([
            'school_id' => $second->id,
            'created_by' => $otherOwner->id,
            'ticket_number' => 1002,
            'subject' => 'Other school issue',
            'description' => 'Private issue for another school.',
            'category' => 'technical',
            'priority' => 'normal',
            'status' => 'open',
        ]);

        $this->actingAs($owner, 'sanctum')->getJson('/api/support-tickets')
            ->assertOk()
            ->assertJsonPath('data.data.0.subject', 'Need attendance help')
            ->assertJsonMissing(['subject' => 'Other school issue']);

        $admin = $this->user(null, 'support-admin@example.test', 'super_admin');
        $this->actingAs($admin, 'sanctum')->patchJson('/api/super-admin/support-tickets/'.$ticket->id, [
            'status' => 'in_progress',
            'priority' => 'high',
            'reply' => 'We are reviewing the issue.',
        ])->assertOk()->assertJsonPath('data.status', 'in_progress');

        $this->assertDatabaseHas('school_support_ticket_messages', [
            'ticket_id' => $ticket->id,
            'message' => 'We are reviewing the issue.',
            'author_role' => 'super_admin',
        ]);
    }

    public function test_subscription_payment_creates_invoice_and_approval_marks_it_paid(): void
    {
        $plan = $this->plan();
        $school = $this->school('invoice-school');
        $owner = $this->user($school->id, 'invoice-owner@example.test', 'school_admin');
        $admin = $this->user(null, 'invoice-reviewer@example.test', 'super_admin');

        $submitted = $this->actingAs($owner, 'sanctum')->postJson('/api/subscription-payments', [
            'plan_id' => $plan->id,
            'method' => 'bkash',
            'transaction_reference' => 'BKASH-INV-001',
            'amount' => 499,
            'currency' => 'BDT',
        ])->assertCreated()->assertJsonPath('data.status', 'pending');

        $invoiceId = $submitted->json('data.invoice_id');
        $this->assertNotEmpty($invoiceId);
        $this->assertDatabaseHas('school_subscription_invoices', ['id' => $invoiceId, 'status' => 'issued']);

        $this->actingAs($owner, 'sanctum')->postJson('/api/subscription-payments', [
            'plan_id' => $plan->id,
            'method' => 'bkash',
            'transaction_reference' => 'BKASH-INV-002',
            'amount' => 499,
            'currency' => 'BDT',
        ])->assertStatus(409);

        $paymentId = $submitted->json('data.id');
        $this->actingAs($admin, 'sanctum')->postJson('/api/super-admin/subscription-payments/'.$paymentId.'/review', [
            'decision' => 'approve',
            'review_note' => 'Reference verified.',
        ])->assertOk();

        $this->assertDatabaseHas('school_subscription_invoices', ['id' => $invoiceId, 'status' => 'paid']);
    }

    public function test_subscription_payment_reference_cannot_be_reused_across_schools(): void
    {
        $plan = $this->plan();
        $firstSchool = $this->school('reference-first-school');
        $secondSchool = $this->school('reference-second-school');
        $firstOwner = $this->user($firstSchool->id, 'reference-first-owner@example.test', 'school_admin');
        $secondOwner = $this->user($secondSchool->id, 'reference-second-owner@example.test', 'school_admin');

        $this->actingAs($firstOwner, 'sanctum')->postJson('/api/subscription-payments', [
            'plan_id' => $plan->id,
            'method' => 'bkash',
            'transaction_reference' => 'BKASH-DUPLICATE-001',
            'amount' => 499,
            'currency' => 'BDT',
        ])->assertCreated();

        $this->actingAs($secondOwner, 'sanctum')->postJson('/api/subscription-payments', [
            'plan_id' => $plan->id,
            'method' => 'bkash',
            'transaction_reference' => '  bkash-duplicate-001  ',
            'amount' => 499,
            'currency' => 'BDT',
        ])->assertStatus(409)
            ->assertJsonPath('message', 'This transaction reference has already been submitted for this payment method.');

        $this->assertDatabaseCount('subscription_payment_requests', 1);
    }

    public function test_database_unique_index_rejects_case_insensitive_payment_reference_duplicates(): void
    {
        $plan = $this->plan();
        $firstSchool = $this->school('db-reference-first');
        $secondSchool = $this->school('db-reference-second');

        SubscriptionPaymentRequest::create([
            'school_id' => $firstSchool->id,
            'plan_id' => $plan->id,
            'method' => 'bkash',
            'transaction_reference' => 'DB-REFERENCE-001',
            'amount' => 499,
            'currency' => 'BDT',
            'status' => 'pending',
        ]);

        $this->expectException(QueryException::class);

        SubscriptionPaymentRequest::create([
            'school_id' => $secondSchool->id,
            'plan_id' => $plan->id,
            'method' => 'bkash',
            'transaction_reference' => '  db-reference-001  ',
            'amount' => 499,
            'currency' => 'BDT',
            'status' => 'pending',
        ]);
    }

    public function test_accountant_can_get_a_tenant_scoped_printable_fee_receipt(): void
    {
        $this->plan();
        $school = $this->school('receipt-school');
        $accountant = $this->user($school->id, 'receipt-accountant@example.test', 'accountant');
        $student = Student::create([
            'school_id' => $school->id,
            'admission_number' => 'ADM-001',
            'name' => 'Receipt Student',
            'class_name' => 'Class 5',
            'section' => 'A',
            'status' => 'active',
        ]);
        $fee = SchoolRecord::create([
            'school_id' => $school->id,
            'created_by' => $accountant->id,
            'module' => 'fees',
            'title' => 'Monthly fee',
            'payload' => ['student_id' => $student->id, 'fee_type' => 'Monthly'],
            'record_date' => now()->toDateString(),
            'amount' => 500,
            'status' => 'paid',
        ]);
        $payment = SchoolRecord::create([
            'school_id' => $school->id,
            'created_by' => $accountant->id,
            'module' => 'payments',
            'title' => 'Monthly fee payment',
            'payload' => ['student_id' => $student->id, 'fee_record_id' => $fee->id, 'transaction_reference' => 'CASH-001', 'payment_method' => 'cash'],
            'record_date' => now()->toDateString(),
            'amount' => 500,
            'status' => 'paid',
        ]);

        $this->actingAs($accountant, 'sanctum')->getJson('/api/reports/fee-receipts/'.$payment->id)
            ->assertOk()
            ->assertJsonPath('data.student.name', 'Receipt Student')
            ->assertJsonPath('data.fee.title', 'Monthly fee')
            ->assertJsonPath('data.payment.amount', '500.00');
    }

    public function test_super_admin_can_change_school_plan_and_extend_subscription(): void
    {
        $this->plan();
        $premium = $this->plan([
            'name' => 'Premium',
            'code' => 'premium',
            'monthly_price' => 1299,
            'student_limit' => null,
            'features' => ['all_modules'],
        ]);
        $school = $this->school('subscription-admin-school');
        $admin = $this->user(null, 'subscription-admin@example.test', 'super_admin');

        $this->actingAs($admin, 'sanctum')->patchJson('/api/super-admin/schools/'.$school->id.'/subscription', [
            'plan_id' => $premium->id,
            'status' => 'active',
            'days' => 45,
            'note' => 'Admin approved an extension.',
        ])->assertOk()->assertJsonPath('school.subscription.plan_id', $premium->id)
            ->assertJsonPath('school.subscription.status', 'active');

        $this->assertDatabaseHas('subscriptions', [
            'school_id' => $school->id,
            'plan_id' => $premium->id,
            'status' => 'active',
        ]);
        $this->assertTrue(Subscription::where('school_id', $school->id)->firstOrFail()->ends_at->isFuture());
    }

    public function test_super_admin_can_review_school_identity_verification_and_security_alerts(): void
    {
        $this->plan();
        $school = $this->school('verify-school');
        $admin = $this->user(null, 'verification-admin@example.test', 'super_admin');
        $request = SchoolIdentityVerificationRequest::create([
            'school_id' => $school->id,
            'identity_type' => 'school_registration',
            'reference_code' => 'REG-TEST-001',
            'status' => 'pending',
        ]);
        $alert = PlatformSecurityAlert::create([
            'school_id' => $school->id,
            'alert_type' => 'test_alert',
            'severity' => 'medium',
            'summary' => 'Test alert for review',
            'details' => ['source' => 'test'],
            'status' => 'open',
        ]);

        $this->actingAs($admin, 'sanctum')->patchJson('/api/super-admin/identity-verification/'.$request->id, [
            'status' => 'verified',
            'review_note' => 'Reference checked.',
        ])->assertOk()->assertJsonPath('data.status', 'verified');

        $this->actingAs($admin, 'sanctum')->patchJson('/api/super-admin/security-alerts/'.$alert->id, [
            'status' => 'resolved',
        ])->assertOk()->assertJsonPath('data.status', 'resolved');
    }
}
