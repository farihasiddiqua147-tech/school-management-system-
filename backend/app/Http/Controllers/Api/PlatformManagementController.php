<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PlatformAuditLog;
use App\Models\PlatformCoupon;
use App\Models\PlatformSecurityAlert;
use App\Models\PlatformSetting;
use App\Models\School;
use App\Models\SchoolIdentityVerificationRequest;
use App\Models\SchoolSupportTicket;
use App\Models\SchoolSupportTicketMessage;
use App\Models\SchoolSubscriptionInvoice;
use App\Models\Subscription;
use App\Models\SubscriptionPaymentRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class PlatformManagementController extends Controller
{
    private function admin(Request $request): void
    {
        abort_unless($request->user()?->role === 'super_admin', 403, 'Super-admin access required.');
    }

    private function audit(Request $request, string $action, ?string $type = null, ?string $id = null, array $metadata = []): void
    {
        PlatformAuditLog::create([
            'actor_user_id' => $request->user()?->id,
            'action' => $action,
            'target_type' => $type,
            'target_id' => $id,
            'metadata' => $metadata,
            'ip_address' => $request->ip(),
            'created_at' => now(),
        ]);
    }

    public function publicInfo(Request $request): JsonResponse
    {
        $settings = PlatformSetting::first();
        $countryCode = strtoupper(trim((string) $request->query('country_code', '')));
        $vatRate = $settings && preg_match('/^[A-Z]{2}$/', $countryCode) === 1
            ? $settings->vatRateFor($countryCode)
            : (float) ($settings?->vat_rate ?? 0);
        return response()->json([
            'product_name' => $settings?->product_name ?? 'School SaaS',
            'company_name' => $settings?->company_name ?? 'SF-Core',
            'support_email' => $settings?->support_email,
            'whatsapp_support_phone' => $settings?->whatsapp_support_phone,
            'default_locale' => $settings?->default_locale ?? 'en',
            'default_currency' => $settings?->default_currency ?? 'BDT',
            'payment_methods' => $settings?->payment_methods ?? ['bkash' => true, 'bank_transfer' => true, 'nagad' => false],
            'vat_rate' => $vatRate,
            'bkash_merchant_number' => $settings?->bkash_merchant_number,
            'bank_payment_instructions' => $settings?->bank_payment_instructions,
            'logo_path' => $settings?->logo_path,
            'favicon_path' => $settings?->favicon_path,
            'app_icon_path' => $settings?->app_icon_path,
            'public_site_settings' => $settings?->public_site_settings ?? [],
            'banner_path' => $settings?->banner_path,
            'primary_color' => $settings?->primary_color ?? '#3659d9',
            'tagline' => $settings?->tagline,
            'footer_text' => $settings?->footer_text,
        ], 200, ['Cache-Control' => 'no-store']);
    }

    public function settings(Request $request): JsonResponse
    {
        $this->admin($request);
        $settings = PlatformSetting::firstOrCreate(['id' => 1], [
            'product_name' => 'School SaaS',
            'company_name' => 'SF-Core',
            'default_locale' => 'en',
            'default_currency' => 'BDT',
            'maintenance_mode' => false,
            'payment_methods' => ['bkash' => true, 'bank_transfer' => true, 'nagad' => false],
            'country_pricing' => ['BD' => ['currency' => 'BDT', 'symbol' => '৳']],
        ]);
        return response()->json(['data' => $settings]);
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $this->admin($request);
        $data = $request->validate([
            'product_name' => ['sometimes','required','string','min:2','max:80'],
            'company_name' => ['sometimes','required','string','min:2','max:120'],
            'support_email' => ['sometimes','nullable','email','max:254'],
            'whatsapp_support_phone' => ['sometimes','nullable','string','max:32'],
            'default_locale' => ['sometimes','required',Rule::in(['en','bn'])],
            'default_currency' => ['sometimes','required','string','regex:/^[A-Za-z]{3}$/'],
            'maintenance_mode' => ['sometimes','boolean'],
            'payment_methods' => ['sometimes','array'],
            'payment_methods.bkash' => ['sometimes','boolean'],
            'payment_methods.bank_transfer' => ['sometimes','boolean'],
            'payment_methods.nagad' => ['sometimes','boolean'],
            'country_pricing' => ['sometimes','array','max:100'],
            'country_pricing.*.currency' => ['required_with:country_pricing','string','regex:/^[A-Za-z]{3}$/'],
            'country_pricing.*.symbol' => ['nullable','string','max:8'],
            'primary_color' => ['sometimes','required','regex:/^#[0-9a-fA-F]{6}$/'],
            'tagline' => ['sometimes','nullable','string','max:160'],
            'footer_text' => ['sometimes','nullable','string','max:300'],
            'vat_rate' => ['sometimes','numeric','min:0','max:100'],
            'country_vat_rates' => ['sometimes','array','max:100'],
            'country_vat_rates.*' => ['numeric','min:0','max:100'],
            'bkash_merchant_number' => ['sometimes','nullable','string','max:32'],
            'bank_payment_instructions' => ['sometimes','nullable','string','max:2000'],
            'email_settings' => ['sometimes','array'],
            'email_settings.from_name' => ['sometimes','nullable','string','max:120'],
            'email_settings.from_address' => ['sometimes','nullable','email','max:254'],
            'email_settings.reply_to' => ['sometimes','nullable','email','max:254'],
            'notification_settings' => ['sometimes','array'],
            'notification_settings.email_enabled' => ['sometimes','boolean'],
            'notification_settings.sms_enabled' => ['sometimes','boolean'],
            'notification_settings.in_app_enabled' => ['sometimes','boolean'],
            'notification_settings.registration_alerts' => ['sometimes','boolean'],
            'notification_settings.payment_alerts' => ['sometimes','boolean'],
            'public_site_settings' => ['sometimes','array'],
            'public_site_settings.site_title' => ['sometimes','nullable','string','max:120'],
            'public_site_settings.hero_title' => ['sometimes','nullable','string','max:180'],
            'public_site_settings.hero_description' => ['sometimes','nullable','string','max:1000'],
            'public_site_settings.about_text' => ['sometimes','nullable','string','max:2000'],
            'public_site_settings.contact_url' => ['sometimes','nullable','url','max:500'],
            'public_site_settings.show_plans' => ['sometimes','boolean'],
            'public_site_settings.show_registration' => ['sometimes','boolean'],
        ]);
        if (isset($data['default_currency'])) {
            $data['default_currency'] = strtoupper(trim($data['default_currency']));
        }

        if (isset($data['country_pricing'])) {
            $normalizedPricing = [];
            foreach ($data['country_pricing'] as $country => $pricing) {
                $code = strtoupper(trim((string) $country));
                abort_unless(preg_match('/^[A-Z]{2}$/', $code) === 1, 422, 'Country pricing keys must be two-letter ISO country codes.');
                $normalizedPricing[$code] = [
                    'currency' => strtoupper(trim((string) $pricing['currency'])),
                    'symbol' => isset($pricing['symbol']) ? trim((string) $pricing['symbol']) : null,
                ];
            }
            $data['country_pricing'] = $normalizedPricing;
        }

        if (isset($data['country_vat_rates'])) {
            $normalizedRates = [];
            foreach ($data['country_vat_rates'] as $country => $rate) {
                $code = strtoupper(trim((string) $country));
                abort_unless(preg_match('/^[A-Z]{2}$/', $code) === 1, 422, 'Country VAT keys must be two-letter ISO country codes.');
                $normalizedRates[$code] = (float) $rate;
            }
            $data['country_vat_rates'] = $normalizedRates;
        }

        if (isset($data['payment_methods']) && !in_array(true, $data['payment_methods'], true)) {
            return response()->json(['message' => 'At least one subscription payment method must remain enabled.'], 422);
        }
        $settings = PlatformSetting::firstOrCreate(['id' => 1], ['product_name' => 'School SaaS', 'company_name' => 'SF-Core', 'default_locale' => 'en', 'default_currency' => 'BDT']);
        $settings->fill($data);
        $settings->save();
        $this->audit($request, 'platform.settings.updated', 'platform_settings', '1', ['fields' => array_keys($data)]);
        return response()->json(['message' => 'Platform settings saved.', 'data' => $settings->fresh()]);
    }

    public function uploadBranding(Request $request): JsonResponse
    {
        $this->admin($request);
        $data = $request->validate([
            'logo' => ['sometimes','image','mimes:png,jpg,jpeg,webp','max:2048'],
            'favicon' => ['sometimes','image','mimes:png,jpg,jpeg,webp','max:256'],
            'app_icon' => ['sometimes','image','mimes:png,jpg,jpeg,webp','max:1024'],
            'banner' => ['sometimes','image','mimes:png,jpg,jpeg,webp','max:5120'],
        ]);
        abort_if(!$data, 422, 'Choose at least one branding image.');
        $settings = PlatformSetting::firstOrCreate(['id' => 1], ['product_name' => 'School SaaS', 'company_name' => 'SF-Core', 'default_locale' => 'en', 'default_currency' => 'BDT']);
        foreach (['logo' => 'logo_path', 'favicon' => 'favicon_path', 'app_icon' => 'app_icon_path', 'banner' => 'banner_path'] as $field => $column) {
            if (isset($data[$field])) {
                if ($settings->{$column}) Storage::disk('public')->delete($settings->{$column});
                $settings->{$column} = $data[$field]->store('platform/branding', 'public');
            }
        }
        $settings->save();
        $this->audit($request, 'platform.branding.updated', 'platform_settings', '1', ['assets' => array_keys($data)]);
        return response()->json(['message' => 'Branding images saved.', 'data' => $settings->fresh()]);
    }

    public function validateCoupon(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user?->role === 'school_admin' && $user->school_id, 403, 'Only a school administrator can use subscription coupons.');
        $data = $request->validate([
            'plan_id' => ['required','integer',Rule::exists('plans','id')->where('is_active', true)],
            'coupon_code' => ['required','string','max:40'],
        ]);
        $plan = \App\Models\Plan::findOrFail($data['plan_id']);
        $pricing = $plan->priceFor($user->school->country_code);
        $coupon = PlatformCoupon::where('code', strtoupper(trim($data['coupon_code'])))->first();
        abort_unless($coupon && $coupon->isRedeemable($pricing['currency']), 422, 'This coupon is invalid, inactive, expired, or unavailable for this currency.');
        $discount = $coupon->discountFor((float) $pricing['monthly_price']);
        $settings = PlatformSetting::first();
        $vatRate = $settings?->vatRateFor($user->school->country_code) ?? 0;
        $vatAmount = round(((float) $pricing['monthly_price'] - $discount) * $vatRate / 100, 2);
        return response()->json(['data' => [
            'coupon_code' => $coupon->code,
            'original_amount' => (float) $pricing['monthly_price'],
            'discount_amount' => $discount,
            'vat_rate' => $vatRate,
            'vat_amount' => $vatAmount,
            'amount' => round((float) $pricing['monthly_price'] - $discount + $vatAmount, 2),
            'currency' => $pricing['currency'],
        ]]);
    }

    public function coupons(Request $request): JsonResponse
    {
        $this->admin($request);
        $query = PlatformCoupon::query()->orderByDesc('created_at');
        if ($request->filled('status')) $query->where('is_active', $request->boolean('status'));
        return response()->json(['data' => $query->paginate(50)]);
    }

    public function createCoupon(Request $request): JsonResponse
    {
        $this->admin($request);
        $data = $request->validate([
            'code' => ['required','string','min:3','max:40','regex:/^[A-Za-z0-9][A-Za-z0-9_-]*$/','unique:platform_coupons,code'],
            'description' => ['nullable','string','max:500'],
            'discount_type' => ['required',Rule::in(['percent','fixed'])],
            'discount_value' => ['required','numeric','gt:0','max:10000000'],
            'currency' => ['required','string','size:3'],
            'max_redemptions' => ['nullable','integer','min:1'],
            'starts_at' => ['nullable','date'],
            'ends_at' => ['nullable','date','after:starts_at'],
            'is_active' => ['sometimes','boolean'],
        ]);
        if ($data['discount_type'] === 'percent' && (float) $data['discount_value'] > 100) {
            return response()->json(['message' => 'Percentage discount cannot exceed 100%.'], 422);
        }
        $data['code'] = strtoupper(trim($data['code']));
        $data['currency'] = strtoupper($data['currency']);
        $coupon = PlatformCoupon::create($data + ['created_by' => $request->user()->id, 'is_active' => $data['is_active'] ?? true]);
        $this->audit($request, 'platform.coupon.created', 'platform_coupon', (string) $coupon->id, ['code' => $coupon->code]);
        return response()->json(['data' => $coupon], 201);
    }

    public function updateCoupon(Request $request, PlatformCoupon $coupon): JsonResponse
    {
        $this->admin($request);
        $data = $request->validate([
            'description' => ['sometimes','nullable','string','max:500'],
            'discount_type' => ['sometimes',Rule::in(['percent','fixed'])],
            'discount_value' => ['sometimes','numeric','gt:0','max:10000000'],
            'currency' => ['sometimes','string','size:3'],
            'max_redemptions' => ['sometimes','nullable','integer','min:1'],
            'starts_at' => ['sometimes','nullable','date'],
            'ends_at' => ['sometimes','nullable','date','after:starts_at'],
            'is_active' => ['sometimes','boolean'],
        ]);
        $type = $data['discount_type'] ?? $coupon->discount_type;
        $value = (float) ($data['discount_value'] ?? $coupon->discount_value);
        if ($type === 'percent' && $value > 100) return response()->json(['message' => 'Percentage discount cannot exceed 100%.'], 422);
        $coupon->update($data);
        $this->audit($request, 'platform.coupon.updated', 'platform_coupon', (string) $coupon->id, ['fields' => array_keys($data)]);
        return response()->json(['data' => $coupon->fresh()]);
    }

    public function deleteCoupon(Request $request, PlatformCoupon $coupon): JsonResponse
    {
        $this->admin($request);
        abort_if($coupon->redemption_count > 0, 409, 'A used coupon cannot be deleted. Disable it instead.');
        $id = (string) $coupon->id;
        $coupon->delete();
        $this->audit($request, 'platform.coupon.deleted', 'platform_coupon', $id);
        return response()->json(['message' => 'Coupon deleted.']);
    }

    public function supportTickets(Request $request): JsonResponse
    {
        $user = $request->user();
        $isAdmin = $user?->role === 'super_admin';
        abort_unless($isAdmin || ($user?->role === 'school_admin' && $user->school_id), 403, 'Support ticket access required.');
        $query = SchoolSupportTicket::with(['school:id,name,email','creator:id,name,email','messages' => function ($q) use ($isAdmin): void { if (!$isAdmin) $q->where('is_internal_note', false); $q->with('author:id,name,role'); }])->latest('updated_at');
        if (!$isAdmin) $query->where('school_id', $user->school_id);
        if ($request->filled('status')) $query->where('status', $request->query('status'));
        return response()->json(['data' => $query->paginate(30)]);
    }

    public function createSupportTicket(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user?->role === 'school_admin' && $user->school_id, 403, 'Only a school administrator can open a support ticket.');
        $data = $request->validate([
            'subject' => ['required','string','min:4','max:180'],
            'description' => ['required','string','min:10','max:5000'],
            'category' => ['sometimes',Rule::in(['general','billing','technical','account','feature_request'])],
            'priority' => ['sometimes',Rule::in(['low','normal','high','urgent'])],
        ]);
        $ticket = DB::transaction(function () use ($user, $data): SchoolSupportTicket {
            $number = ((int) SchoolSupportTicket::max('ticket_number')) + 1;
            $ticket = SchoolSupportTicket::create([
                'school_id' => $user->school_id, 'created_by' => $user->id, 'ticket_number' => $number,
                'subject' => trim($data['subject']), 'description' => trim($data['description']),
                'category' => $data['category'] ?? 'general', 'priority' => $data['priority'] ?? 'normal', 'status' => 'open',
            ]);
            $ticket->messages()->create(['author_user_id' => $user->id, 'author_role' => $user->role, 'message' => trim($data['description'])]);
            return $ticket;
        });
        return response()->json(['message' => 'Support ticket opened.', 'data' => $ticket->load('messages')], 201);
    }

    public function updateSupportTicket(Request $request, SchoolSupportTicket $ticket): JsonResponse
    {
        $user = $request->user();
        $isAdmin = $user?->role === 'super_admin';
        abort_unless($isAdmin || ($user?->role === 'school_admin' && $user->school_id === $ticket->school_id), 403, 'You cannot access this ticket.');
        $data = $request->validate([
            'status' => ['sometimes',Rule::in(['open','in_progress','waiting_customer','resolved','closed'])],
            'priority' => ['sometimes',Rule::in(['low','normal','high','urgent'])],
            'assigned_to' => ['sometimes','nullable','string','max:120'],
            'reply' => ['sometimes','required','string','min:1','max:5000'],
            'internal_note' => ['sometimes','boolean'],
        ]);
        abort_unless($isAdmin || (!isset($data['status']) && !isset($data['priority']) && !isset($data['assigned_to']) && !($data['internal_note'] ?? false)), 403, 'Only platform administrators can change ticket status or priority.');
        DB::transaction(function () use ($request, $ticket, $data, $user, $isAdmin): void {
            $updates = array_intersect_key($data, array_flip(['status','priority','assigned_to']));
            if (isset($data['status'])) $updates['resolved_at'] = in_array($data['status'], ['resolved','closed'], true) ? now() : null;
            if ($updates) $ticket->update($updates);
            if (isset($data['reply'])) {
                $ticket->messages()->create([
                    'author_user_id' => $user->id, 'author_role' => $user->role, 'message' => trim($data['reply']),
                    'is_internal_note' => $isAdmin && ($data['internal_note'] ?? false),
                ]);
                if (!$isAdmin && $ticket->status === 'waiting_customer') $ticket->update(['status' => 'open']);
            }
        });
        $this->audit($request, 'support.ticket.updated', 'school_support_ticket', (string) $ticket->id, ['fields' => array_keys($data)]);
        return response()->json(['message' => 'Ticket updated.', 'data' => $ticket->fresh()->load(['school','messages' => function ($q) use ($isAdmin): void { if (!$isAdmin) $q->where('is_internal_note', false); }])]);
    }

    public function securityAlerts(Request $request): JsonResponse
    {
        $this->admin($request);
        $query = PlatformSecurityAlert::with('school:id,name,email')->orderByRaw("CASE severity WHEN 'critical' THEN 0 WHEN 'high' THEN 1 WHEN 'medium' THEN 2 ELSE 3 END")->latest();
        if ($request->filled('status')) $query->where('status', $request->query('status'));
        return response()->json(['data' => $query->paginate(50)]);
    }

    public function updateSecurityAlert(Request $request, PlatformSecurityAlert $alert): JsonResponse
    {
        $this->admin($request);
        $data = $request->validate(['status' => ['required',Rule::in(['investigating','resolved','dismissed'])]]);
        $alert->update(['status' => $data['status'], 'resolved_by' => in_array($data['status'], ['resolved','dismissed'], true) ? $request->user()->id : null, 'resolved_at' => in_array($data['status'], ['resolved','dismissed'], true) ? now() : null]);
        $this->audit($request, 'platform.security_alert.updated', 'platform_security_alert', (string) $alert->id, $data);
        return response()->json(['data' => $alert->fresh()]);
    }

    public function identityRequests(Request $request): JsonResponse
    {
        $this->admin($request);
        $query = SchoolIdentityVerificationRequest::with(['school:id,name,email,country_code','submitter:id,name,email','reviewer:id,name'])->latest();
        if ($request->filled('status')) $query->where('status', $request->query('status'));
        return response()->json(['data' => $query->paginate(50)]);
    }

    public function myIdentityRequests(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user?->role === 'school_admin' && $user->school_id, 403, 'Only a school administrator can view school verification requests.');
        return response()->json(['data' => SchoolIdentityVerificationRequest::where('school_id', $user->school_id)->latest()->get()]);
    }

    public function submitIdentityRequest(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user?->role === 'school_admin' && $user->school_id, 403, 'Only a school administrator can submit verification details.');
        $data = $request->validate([
            'identity_type' => ['required',Rule::in(['school_registration','school_address','owner_contact'])],
            'reference_code' => ['nullable','string','max:160'],
        ]);
        $existing = SchoolIdentityVerificationRequest::where('school_id', $user->school_id)->where('identity_type', $data['identity_type'])->where('status', 'pending')->first();
        if ($existing) return response()->json(['message' => 'A request of this type is already pending.', 'data' => $existing], 409);
        $item = SchoolIdentityVerificationRequest::create($data + ['school_id' => $user->school_id, 'submitted_by' => $user->id, 'status' => 'pending']);
        return response()->json(['message' => 'Verification request submitted for manual review.', 'data' => $item], 201);
    }

    public function reviewIdentityRequest(Request $request, SchoolIdentityVerificationRequest $verification): JsonResponse
    {
        $this->admin($request);
        $data = $request->validate([
            'status' => ['required',Rule::in(['verified','rejected'])],
            'review_note' => ['nullable','string','max:2000'],
        ]);
        abort_unless($verification->status === 'pending', 409, 'This verification request has already been reviewed.');
        $verification->update(['status' => $data['status'], 'review_note' => $data['review_note'] ?? null, 'reviewed_by' => $request->user()->id, 'reviewed_at' => now()]);
        $this->audit($request, 'platform.identity_verification.reviewed', 'school_identity_verification', (string) $verification->id, ['status' => $data['status']]);
        return response()->json(['message' => 'Verification decision saved.', 'data' => $verification->fresh()->load('school')]);
    }

    public function myRenewalInvoices(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user?->role === 'school_admin' && $user->school_id, 403, 'Only a school administrator can view renewal invoices.');
        return response()->json(['data' => SchoolSubscriptionInvoice::with('plan:id,name,code')->where('school_id', $user->school_id)->latest()->paginate(30)]);
    }

    public function renewalInvoices(Request $request): JsonResponse
    {
        $this->admin($request);
        $query = SchoolSubscriptionInvoice::with(['school:id,name,email,country_code','plan:id,name,code','creator:id,name'])->latest();
        if ($request->filled('status')) $query->where('status', $request->query('status'));
        if ($request->filled('school_id')) $query->where('school_id', $request->integer('school_id'));
        return response()->json(['data' => $query->paginate(50)]);
    }

    public function updateRenewalInvoice(Request $request, SchoolSubscriptionInvoice $invoice): JsonResponse
    {
        $this->admin($request);
        $data = $request->validate([
            'status' => ['required',Rule::in(['issued','void'])],
            'due_at' => ['sometimes','nullable','date'],
            'note' => ['sometimes','nullable','string','max:500'],
        ]);
        abort_if($invoice->status === 'paid', 409, 'A paid invoice cannot be changed.');
        if ($data['status'] === 'void') {
            abort_if($invoice->paymentRequests()->where('status','pending')->exists(), 409, 'Review the pending payment request before voiding this invoice.');
        }
        $metadata = $invoice->metadata ?? [];
        if (array_key_exists('note', $data)) $metadata['admin_note'] = $data['note'];
        $invoice->update([
            'status' => $data['status'],
            'due_at' => $data['due_at'] ?? $invoice->due_at,
            'metadata' => $metadata,
        ]);
        $this->audit($request, 'subscription_invoice.updated', 'school_subscription_invoice', (string) $invoice->id, ['status' => $data['status']]);
        return response()->json(['message' => 'Renewal invoice updated.', 'data' => $invoice->fresh()->load(['school','plan'])]);
    }

    public function reports(Request $request): JsonResponse
    {
        $this->admin($request);
        $from = $request->query('from', now()->subDays(29)->toDateString());
        $to = $request->query('to', now()->toDateString());
        $request->validate(['from' => ['sometimes','date'], 'to' => ['sometimes','date','after_or_equal:from']]);
        $payments = SubscriptionPaymentRequest::where('status', 'approved')->whereBetween('reviewed_at', [$from.' 00:00:00', $to.' 23:59:59']);
        $totalsByCurrency = SubscriptionPaymentRequest::selectRaw('currency, SUM(amount) as total, COUNT(*) as payments')
            ->where('status', 'approved')->whereBetween('reviewed_at', [$from.' 00:00:00', $to.' 23:59:59'])
            ->groupBy('currency')->orderBy('currency')->get();
        $monthly = SubscriptionPaymentRequest::selectRaw("TO_CHAR(reviewed_at, 'YYYY-MM') as period, currency, SUM(amount) as gross_amount, COUNT(*) as payments")
            ->where('status', 'approved')->whereBetween('reviewed_at', [$from.' 00:00:00', $to.' 23:59:59'])
            ->groupBy('period','currency')->orderBy('period')->get();
        return response()->json([
            'range' => ['from' => $from, 'to' => $to],
            'schools' => ['total' => School::count(), 'pending' => School::where('status','pending')->count(), 'active' => School::where('status','active')->count(), 'suspended' => School::where('status','suspended')->count()],
            'subscriptions' => ['trial' => Subscription::where('status','trial')->count(), 'active' => Subscription::where('status','active')->count(), 'expired' => Subscription::where('status','expired')->count(), 'expiring_7_days' => Subscription::whereIn('status',['active','trial'])->where(function ($q) { $q->whereBetween('ends_at',[now(),now()->addDays(7)])->orWhereBetween('trial_ends_at',[now(),now()->addDays(7)]); })->count()],
            'payments' => ['count' => (clone $payments)->count(), 'by_currency' => $totalsByCurrency, 'monthly' => $monthly],
            'recent_registrations' => School::select('id','name','email','country_code','status','created_at')->latest()->limit(10)->get(),
            'expiring_schools' => Subscription::with(['school:id,name,email,country_code,status','plan:id,name'])->whereIn('status', ['trial','active'])->where(function ($q): void { $q->whereBetween('ends_at', [now(), now()->addDays(7)])->orWhereBetween('trial_ends_at', [now(), now()->addDays(7)]); })->orderByRaw('COALESCE(ends_at, trial_ends_at) ASC')->limit(20)->get(),
            'pending_payments' => SubscriptionPaymentRequest::with(['school:id,name,email','plan:id,name','invoice:id,invoice_number,status'])->where('status','pending')->latest()->limit(10)->get(),
        ]);
    }

    public function auditLogs(Request $request): JsonResponse
    {
        $this->admin($request);
        $query = PlatformAuditLog::with('actor:id,name,email')->latest('created_at');
        if ($request->filled('action')) $query->where('action', 'like', '%'.str_replace(['%','_'], ['\\%','\\_'], $request->query('action')).'%');
        if ($request->filled('target_type')) $query->where('target_type', $request->query('target_type'));
        return response()->json(['data' => $query->paginate(50)]);
    }
}
