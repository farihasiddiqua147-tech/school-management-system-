<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Models\PlatformCoupon;
use App\Models\PlatformAuditLog;
use App\Models\PlatformSecurityAlert;
use App\Models\PlatformSetting;
use App\Models\School;
use App\Models\SchoolSubscriptionInvoice;
use Illuminate\Support\Str;
use App\Models\Subscription;
use App\Models\SubscriptionPaymentRequest;
use App\Models\User;
use App\Services\SchoolSmsNotifications;
use App\Notifications\SubscriptionPaymentReviewed;
use Illuminate\Support\Facades\Log;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class SubscriptionPaymentController extends Controller
{
    public function mine(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->school_id && $user->role === 'school_admin', 403, 'Only the school administrator can manage subscription payments.');
        $school = $user->school->load('subscription.plan');
        return response()->json([
            'subscription' => $school->subscription,
            'data' => SubscriptionPaymentRequest::with(['plan','invoice'])->where('school_id', $user->school_id)->latest()->paginate(20),
        ]);
    }

    public function submit(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->school_id && $user->role === 'school_admin', 403, 'Only the school administrator can submit a subscription payment.');
        abort_unless($user->school && in_array($user->school->status, ['active', 'suspended'], true), 403, 'School registration must be approved before subscription payment.');

        $data = $request->validate([
            'plan_id' => ['required', 'integer', Rule::exists('plans', 'id')->where('is_active', true)],
            'method' => ['required', Rule::in(['bkash', 'bank_transfer', 'nagad'])],
            'transaction_reference' => ['required', 'string', 'max:120'],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:9999999999'],
            'currency' => ['required', 'string', 'size:3'],
            'note' => ['nullable', 'string', 'max:1000'],
            'coupon_code' => ['nullable', 'string', 'max:40'],
        ]);
        $settings = PlatformSetting::first();
        $paymentMethods = $settings?->payment_methods ?? ['bkash' => true, 'bank_transfer' => true, 'nagad' => false];
        abort_unless(($paymentMethods[$data['method']] ?? false) === true, 422, 'This payment method is currently disabled by the platform administrator.');
        $plan = Plan::findOrFail($data['plan_id']);
        $pricing = $plan->priceFor($user->school->country_code);
        $vatRate = $settings?->vatRateFor($user->school->country_code) ?? 0;
        $coupon = null;
        $discount = 0.0;
        if (!empty($data['coupon_code'])) {
            $coupon = PlatformCoupon::where('code', strtoupper(trim($data['coupon_code'])))->first();
            abort_unless($coupon && $coupon->isRedeemable($pricing['currency']), 422, 'This coupon is invalid, inactive, expired, or unavailable for this currency.');
            $discount = $coupon->discountFor((float) $pricing['monthly_price']);
        }
        $taxableAmount = round((float) $pricing['monthly_price'] - $discount, 2);
        $vatAmount = round($taxableAmount * $vatRate / 100, 2);
        $expectedAmount = round($taxableAmount + $vatAmount, 2);
        abort_unless(
            strtoupper($data['currency']) === strtoupper($pricing['currency'])
            && round((float) $data['amount'], 2) === $expectedAmount,
            422,
            'Payment amount and currency must match the selected plan after any valid coupon discount.'
        );
        $payment = DB::transaction(function () use ($user, $plan, $pricing, $coupon, $discount, $vatAmount, $data): SubscriptionPaymentRequest {
            // Serialize requests for the same school and check inside the
            // transaction, preventing two simultaneous submissions from creating
            // multiple pending references/invoices for one renewal.
            School::whereKey($user->school_id)->lockForUpdate()->firstOrFail();

            // A single provider transaction must not be claimed by multiple
            // schools. The matching expression mirrors the unique database
            // index, including case-insensitive comparison and surrounding spaces.
            $reference = strtolower(trim($data['transaction_reference']));
            abort_if(
                SubscriptionPaymentRequest::where('method', $data['method'])
                    ->whereRaw('LOWER(TRIM(transaction_reference)) = ?', [$reference])
                    ->exists(),
                409,
                'This transaction reference has already been submitted for this payment method.'
            );

            abort_if(
                SubscriptionPaymentRequest::where('school_id', $user->school_id)->where('status', 'pending')->exists(),
                409,
                'A subscription payment request is already awaiting review.'
            );

            $invoice = SchoolSubscriptionInvoice::where('school_id', $user->school_id)
                ->where('plan_id', $plan->id)
                ->where('amount', $data['amount'])
                ->where('currency', strtoupper($data['currency']))
                ->where('discount_amount', $discount)
                ->where('vat_amount', $vatAmount)
                ->where('coupon_code', $coupon?->code)
                ->where('status', 'issued')
                ->latest()
                ->first();
            if (!$invoice) {
                $invoice = SchoolSubscriptionInvoice::create([
                    'invoice_number' => 'SCH-'.$user->school_id.'-INV-'.now()->format('YmdHis').'-'.Str::upper(Str::random(4)),
                    'school_id' => $user->school_id,
                    'subscription_id' => $user->school->subscription?->id,
                    'plan_id' => $plan->id,
                    'amount' => $data['amount'],
                    'currency' => strtoupper($data['currency']),
                    'discount_amount' => $discount,
                    'vat_amount' => $vatAmount,
                    'coupon_code' => $coupon?->code,
                    'status' => 'issued',
                    'due_at' => now()->addDays(7),
                    'created_by' => $user->id,
                    'metadata' => ['source' => 'school_renewal_request', 'payment_method' => $data['method']],
                ]);
            }
            return SubscriptionPaymentRequest::create([
                'school_id' => $user->school_id,
                'plan_id' => $plan->id,
                'coupon_id' => $coupon?->id,
                'invoice_id' => $invoice->id,
                'coupon_code' => $coupon?->code,
                'discount_amount' => $discount,
                'vat_amount' => $vatAmount,
                'method' => $data['method'],
                'transaction_reference' => trim($data['transaction_reference']),
                'amount' => $data['amount'],
                'currency' => strtoupper($data['currency']),
                'status' => 'pending',
                'note' => $data['note'] ?? null,
            ]);
        });
        return response()->json([
            'message' => 'Payment reference submitted for manual verification. Access changes only after the platform administrator approves it.',
            'data' => $payment->load('plan'),
        ], 201);
    }

    public function all(Request $request): JsonResponse
    {
        abort_unless($request->user()->role === 'super_admin', 403, 'Super-admin access required.');
        $query = SubscriptionPaymentRequest::with([
            'school:id,name,email,status',
            'plan:id,name,code,monthly_price,currency',
            'coupon:id,code,discount_type,discount_value',
            'invoice:id,invoice_number,status,due_at,amount,currency',
        ])->latest();
        if ($request->filled('status')) $query->where('status', $request->query('status'));
        return response()->json($query->paginate(25));
    }

    public function review(Request $request, SubscriptionPaymentRequest $payment): JsonResponse
    {
        abort_unless($request->user()->role === 'super_admin', 403, 'Super-admin access required.');
        $data = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'reject'])],
            'review_note' => ['nullable', 'string', 'max:1000'],
        ]);
        abort_unless($payment->status === 'pending', 409, 'This payment request has already been reviewed.');

        DB::transaction(function () use ($request, $payment, $data): void {
            // Lock and re-check the payment inside the transaction. Checking only
            // before entering the transaction allowed two concurrent reviewers to
            // approve the same pending reference and redeem its coupon twice.
            $lockedPayment = SubscriptionPaymentRequest::whereKey($payment->id)->lockForUpdate()->firstOrFail();
            abort_unless($lockedPayment->status === 'pending', 409, 'This payment request has already been reviewed.');

            // A payment submitted before registration rejection must not silently
            // restore a rejected school. Support must resolve the registration first.
            if ($data['decision'] === 'approve') {
                $schoolForReview = School::whereKey($lockedPayment->school_id)->lockForUpdate()->firstOrFail();
                abort_unless($schoolForReview->status !== 'rejected', 409, 'A rejected school registration cannot be reactivated by payment approval.');
            }

            $lockedPayment->update([
                'status' => $data['decision'] === 'approve' ? 'approved' : 'rejected',
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
                'review_note' => $data['review_note'] ?? null,
            ]);

            if ($data['decision'] !== 'approve') return;

            if ($lockedPayment->coupon_id) {
                $coupon = PlatformCoupon::whereKey($lockedPayment->coupon_id)->lockForUpdate()->first();
                if ($coupon) {
                    abort_if($coupon->max_redemptions !== null && $coupon->redemption_count >= $coupon->max_redemptions, 409, 'This coupon has reached its redemption limit. Review the discount before activating this payment.');
                    $coupon->increment('redemption_count');
                }
            }

            if ($lockedPayment->invoice_id) {
                $invoice = SchoolSubscriptionInvoice::whereKey($lockedPayment->invoice_id)->lockForUpdate()->first();
                abort_unless($invoice && $invoice->status !== 'void', 409, 'The linked renewal invoice is unavailable or void.');
                abort_if($invoice->status === 'paid', 409, 'This renewal invoice has already been paid.');
                $invoice->update(['status' => 'paid', 'paid_at' => now()]);
            }

            $school = $lockedPayment->school;
            $school->update(['status' => 'active']);
            $subscription = Subscription::where('school_id', $school->id)->lockForUpdate()->firstOrFail();
            $startAt = $subscription->status === 'active' && $subscription->ends_at?->isFuture()
                ? $subscription->ends_at->copy()
                : now();
            $subscription->update([
                'plan_id' => $lockedPayment->plan_id,
                'status' => 'active',
                'starts_at' => $startAt,
                'ends_at' => $startAt->copy()->addDays(30),
                'trial_ends_at' => null,
                'approved_at' => now(),
            ]);
        });

        PlatformAuditLog::create([
            'actor_user_id' => $request->user()->id,
            'action' => 'subscription_payment.'.($data['decision'] === 'approve' ? 'approved' : 'rejected'),
            'target_type' => 'subscription_payment_request',
            'target_id' => (string) $payment->id,
            'metadata' => ['school_id' => $payment->school_id, 'amount' => $payment->amount, 'currency' => $payment->currency, 'coupon_code' => $payment->coupon_code, 'invoice_id' => $payment->invoice_id, 'review_note' => $data['review_note'] ?? null],
            'ip_address' => $request->ip(),
            'created_at' => now(),
        ]);
        if ($data['decision'] === 'reject') {
            PlatformSecurityAlert::create([
                'school_id' => $payment->school_id,
                'alert_type' => 'subscription_payment_rejected',
                'severity' => 'medium',
                'summary' => 'A subscription payment reference was rejected during manual review.',
                'details' => ['payment_id' => $payment->id, 'method' => $payment->method],
                'status' => 'open',
            ]);
        }

        // Notify school administrators after the review transaction commits. Email
        // delivery failures must never undo or misreport the recorded payment decision.
        $reviewedPayment = $payment->fresh()->load(['school', 'plan']);
        $notification = new SubscriptionPaymentReviewed(
            $data['decision'],
            $reviewedPayment->school->name,
            $reviewedPayment->plan->name,
            number_format((float) $reviewedPayment->amount, 2, '.', ''),
            $reviewedPayment->currency,
            $data['review_note'] ?? null,
        );
        User::where('school_id', $reviewedPayment->school_id)
            ->where('role', 'school_admin')
            ->where('is_active', true)
            ->get()
            ->each(function (User $schoolAdmin) use ($notification, $reviewedPayment): void {
                try {
                    $schoolAdmin->notify($notification);
                } catch (\Throwable $exception) {
                    Log::warning('Subscription review email could not be sent.', [
                        'school_id' => $reviewedPayment->school_id,
                        'payment_id' => $reviewedPayment->id,
                        'user_id' => $schoolAdmin->id,
                        'exception' => $exception::class,
                    ]);
                }
            });

        app(SchoolSmsNotifications::class)->subscriptionPaymentReviewed(
            $reviewedPayment->school,
            $data['decision'],
            $reviewedPayment->plan->name,
            number_format((float) $reviewedPayment->amount, 2, '.', ''),
            $reviewedPayment->currency,
            $data['review_note'] ?? null,
        );

        $message = $data['decision'] === 'approve'
            ? 'Payment request approved and subscription activated.'
            : 'Payment request rejected.';
        return response()->json([
            'message' => $message,
            'data' => $payment->fresh()->load(['school', 'plan', 'reviewer', 'coupon', 'invoice']),
        ]);
    }
}
