<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Models\PlatformAuditLog;
use App\Models\PlatformSecurityAlert;
use App\Models\School;
use App\Models\Subscription;
use App\Models\User;
use App\Services\SchoolSmsNotifications;
use App\Notifications\SchoolStatusChanged;
use Illuminate\Support\Facades\Log;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class SuperAdminController extends Controller
{
    private function requireSuperAdmin(Request $request): void
    {
        abort_unless($request->user()?->role === 'super_admin', 403, 'Super-admin access required.');
    }

    private function audit(Request $request, string $action, string $type, string $id, array $metadata = []): void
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

    public function overview(Request $request): JsonResponse
    {
        $this->requireSuperAdmin($request);

        $approvedPaymentsByCurrency = \App\Models\SubscriptionPaymentRequest::where('status', 'approved')
            ->selectRaw('UPPER(currency) as currency, SUM(amount) as total')
            ->groupByRaw('UPPER(currency)')
            ->orderByRaw('UPPER(currency)')
            ->get()
            ->mapWithKeys(fn ($row) => [$row->currency => (float) $row->total]);

        return response()->json([
            'schools' => [
                'total' => School::count(),
                'pending' => School::where('status', 'pending')->count(),
                'active' => School::where('status', 'active')->count(),
                'suspended' => School::where('status', 'suspended')->count(),
                'rejected' => School::where('status', 'rejected')->count(),
            ],
            'subscribers' => [
                'total' => Subscription::query()->distinct('school_id')->count('school_id'),
                'active' => Subscription::where('status', 'active')->distinct('school_id')->count('school_id'),
                'trial' => Subscription::where('status', 'trial')->distinct('school_id')->count('school_id'),
            ],
            // Keep currencies separate instead of adding unlike currencies together.
            'revenue_by_currency' => $approvedPaymentsByCurrency,
            'recent_registrations' => School::query()
                ->select('id', 'name', 'email', 'status', 'country_code', 'created_at')
                ->latest()
                ->limit(5)
                ->get(),
            'recent_activity' => PlatformAuditLog::query()
                ->with('actor:id,name,email')
                ->latest()
                ->limit(10)
                ->get(),
            'subscriptions' => [
                'trial' => Subscription::where('status', 'trial')->count(),
                'active' => Subscription::where('status', 'active')->count(),
                'expired' => Subscription::where('status', 'expired')->count(),
                'expiring_7_days' => Subscription::whereIn('status', ['trial', 'active'])->where(function ($q): void { $q->whereBetween('ends_at', [now(), now()->addDays(7)])->orWhereBetween('trial_ends_at', [now(), now()->addDays(7)]); })->count(),
                'pending_payments' => \App\Models\SubscriptionPaymentRequest::where('status', 'pending')->count(),
                'open_support_tickets' => \App\Models\SchoolSupportTicket::whereIn('status', ['open', 'in_progress', 'waiting_customer'])->count(),
                'open_security_alerts' => PlatformSecurityAlert::whereIn('status', ['open', 'investigating'])->count(),
                'pending_identity_verifications' => \App\Models\SchoolIdentityVerificationRequest::where('status', 'pending')->count(),
            ],
        ]);
    }

    public function schools(Request $request): JsonResponse
    {
        $this->requireSuperAdmin($request);
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(['pending', 'active', 'suspended', 'rejected'])],
            'search' => ['nullable', 'string', 'max:120'],
        ]);
        $query = School::with(['subscription.plan', 'users' => fn ($q) => $q->where('role', 'school_admin')->select('id', 'school_id', 'name', 'email')])
            ->withCount('students')->orderByDesc('created_at');
        if (!empty($filters['status'])) $query->where('status', $filters['status']);
        if (!empty($filters['search'])) {
            $like = '%'.mb_strtolower($filters['search']).'%';
            $query->where(fn ($q) => $q->whereRaw('LOWER(name) LIKE ?', [$like])->orWhereRaw('LOWER(email) LIKE ?', [$like]));
        }
        return response()->json(['data' => $query->paginate(25)]);
    }

    public function pendingSchools(Request $request): JsonResponse
    {
        $this->requireSuperAdmin($request);
        return response()->json(['data' => School::with('subscription.plan')->where('status', 'pending')->orderBy('created_at')->paginate(25)]);
    }

    public function approveSchool(Request $request, School $school): JsonResponse
    {
        $this->requireSuperAdmin($request);
        abort_unless($school->status === 'pending', 409, 'Only pending schools can be approved.');
        DB::transaction(function () use ($school): void {
            $school->update(['status' => 'active']);
            $school->subscription()->update(['status' => 'trial', 'starts_at' => now(), 'trial_ends_at' => now()->addDays(30), 'approved_at' => now()]);
        });
        $approvedSchool = $school->fresh()->load('subscription.plan');
        $trialEnd = $approvedSchool->subscription?->trial_ends_at?->toFormattedDateString();
        $this->notifySchoolAdmins(
            $approvedSchool,
            new SchoolStatusChanged('approved', $approvedSchool->name, $trialEnd ? 'Your trial ends on '.$trialEnd.'.' : null),
        );
        $this->audit($request, 'school.approved', 'school', (string) $school->id, ['trial_days' => 30]);
        return response()->json(['message' => 'School approved. Its 30-day trial starts now.', 'school' => $approvedSchool]);
    }

    public function rejectSchool(Request $request, School $school): JsonResponse
    {
        $this->requireSuperAdmin($request);
        abort_unless($school->status === 'pending', 409, 'Only pending schools can be rejected.');

        DB::transaction(function () use ($school): void {
            $school->update(['status' => 'rejected']);
            $school->subscription()->update(['status' => 'suspended']);
        });

        $rejectedSchool = $school->fresh()->load('subscription.plan');
        $this->notifySchoolAdmins(
            $rejectedSchool,
            new SchoolStatusChanged('rejected', $rejectedSchool->name, 'Your registration was rejected. Please contact support if you need clarification.'),
        );
        $this->audit($request, 'school.rejected', 'school', (string) $school->id, ['school_name' => $school->name]);

        return response()->json(['message' => 'School registration rejected. The account is not approved, and its records have been retained.', 'school' => $rejectedSchool]);
    }

    public function suspendSchool(Request $request, School $school): JsonResponse
    {
        $this->requireSuperAdmin($request);
        DB::transaction(function () use ($school): void {
            $school->update(['status' => 'suspended']);
            $school->subscription()->update(['status' => 'suspended']);
        });
        PlatformSecurityAlert::create(['school_id' => $school->id, 'alert_type' => 'school_suspended', 'severity' => 'high', 'summary' => 'School access was suspended by a platform administrator.', 'details' => ['school_name' => $school->name], 'status' => 'open']);
        $this->notifySchoolAdmins($school, new SchoolStatusChanged('suspended', $school->name));
        $this->audit($request, 'school.suspended', 'school', (string) $school->id, ['school_name' => $school->name]);
        return response()->json(['message' => 'School suspended. Its records have been retained.']);
    }


    private function notifySchoolAdmins(School $school, SchoolStatusChanged $notification): void
    {
        User::where('school_id', $school->id)
            ->where('role', 'school_admin')
            ->where('is_active', true)
            ->get()
            ->each(function (User $user) use ($notification, $school): void {
                try {
                    $user->notify($notification);
                } catch (\Throwable $exception) {
                    // Email configuration must not roll back an administrative status change.
                    Log::warning('School status email could not be sent.', [
                        'school_id' => $school->id,
                        'user_id' => $user->id,
                        'exception' => $exception::class,
                    ]);
                }
            });

        app(SchoolSmsNotifications::class)->schoolStatusChanged(
            $school,
            $notification->status,
            $notification->details,
        );
    }

    public function reactivateSchool(Request $request, School $school): JsonResponse
    {
        $this->requireSuperAdmin($request);
        abort_unless($school->status === 'suspended', 409, 'Only suspended schools can be reactivated. Rejected registrations must be reviewed separately.');

        $data = $request->validate([
            'plan_id' => ['required', 'integer', Rule::exists('plans', 'id')->where('is_active', true)],
            'days' => ['sometimes', 'integer', 'min:1', 'max:365'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        $days = (int) ($data['days'] ?? 30);

        DB::transaction(function () use ($school, $data, $days): void {
            $subscription = $school->subscription()->lockForUpdate()->firstOrFail();
            $school->update(['status' => 'active']);
            $subscription->update([
                'plan_id' => $data['plan_id'],
                'status' => 'active',
                'starts_at' => now(),
                'ends_at' => now()->addDays($days),
                'trial_ends_at' => null,
                'approved_at' => $subscription->approved_at ?? now(),
            ]);
        });

        $reactivatedSchool = $school->fresh()->load('subscription.plan');
        $this->notifySchoolAdmins(
            $reactivatedSchool,
            new SchoolStatusChanged('reactivated', $reactivatedSchool->name, 'Your school account has been reactivated.'),
        );
        $this->audit($request, 'school.reactivated', 'school', (string) $school->id, [
            'plan_id' => $data['plan_id'],
            'days' => $days,
            'note' => $data['note'] ?? null,
        ]);

        return response()->json(['message' => 'School reactivated.', 'school' => $reactivatedSchool]);
    }

    public function updateSchoolSubscription(Request $request, School $school): JsonResponse
    {
        $this->requireSuperAdmin($request);
        abort_unless($school->status !== 'rejected', 409, 'Rejected registrations cannot be activated by changing a subscription. Review the registration separately.');
        $data = $request->validate([
            'plan_id' => ['required','integer',Rule::exists('plans','id')->where('is_active', true)],
            'status' => ['required',Rule::in(['trial','active','suspended','expired'])],
            'days' => ['sometimes','integer','min:1','max:365'],
            'note' => ['nullable','string','max:500'],
        ]);
        $subscription = $school->subscription()->firstOrFail();
        $days = (int) ($data['days'] ?? 30);
        DB::transaction(function () use ($school, $subscription, $data, $days): void {
            $changes = ['plan_id' => $data['plan_id'], 'status' => $data['status']];
            if ($data['status'] === 'trial') {
                $changes += ['starts_at' => now(), 'trial_ends_at' => now()->addDays($days), 'ends_at' => null, 'approved_at' => now()];
                $school->update(['status' => 'active']);
            } elseif ($data['status'] === 'active') {
                $start = $subscription->status === 'active' && $subscription->ends_at?->isFuture() ? $subscription->ends_at->copy() : now();
                $changes += ['starts_at' => $start, 'ends_at' => $start->copy()->addDays($days), 'trial_ends_at' => null, 'approved_at' => now()];
                $school->update(['status' => 'active']);
            } elseif ($data['status'] === 'suspended') {
                $school->update(['status' => 'suspended']);
            } else {
                $school->update(['status' => 'suspended']);
            }
            $subscription->update($changes);
        });
        $this->audit($request, 'school.subscription.updated', 'school', (string) $school->id, ['plan_id' => $data['plan_id'], 'status' => $data['status'], 'days' => $days, 'note' => $data['note'] ?? null]);
        return response()->json(['message' => 'School subscription updated.', 'school' => $school->fresh()->load('subscription.plan')]);
    }

    public function plans(Request $request): JsonResponse
    {
        $this->requireSuperAdmin($request);
        return response()->json(['data' => Plan::orderBy('monthly_price')->get()]);
    }

    private function normalizeCountryPrices(?array $prices): ?array
    {
        if ($prices === null) return null;
        $normalized = [];
        foreach ($prices as $country => $price) {
            $code = strtoupper(trim((string) $country));
            abort_unless(preg_match('/^[A-Z]{2}$/', $code) === 1, 422, 'Country price keys must be two-letter ISO country codes.');
            $normalized[$code] = ['monthly_price' => round((float) $price['monthly_price'], 2), 'currency' => strtoupper((string) $price['currency'])];
        }
        return $normalized;
    }

    public function storePlan(Request $request): JsonResponse
    {
        $this->requireSuperAdmin($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'code' => ['required', 'alpha_dash', 'max:40', 'unique:plans,code'],
            'monthly_price' => ['required', 'numeric', 'min:0', 'max:9999999999'],
            'currency' => ['required', 'string', 'size:3'],
            'student_limit' => ['nullable', 'integer', 'min:1'],
            'features' => ['required', 'array'],
            'features.*' => ['string', 'max:60'],
            'country_prices' => ['sometimes', 'nullable', 'array', 'max:100'],
            'country_prices.*.monthly_price' => ['required_with:country_prices', 'numeric', 'min:0', 'max:9999999999'],
            'country_prices.*.currency' => ['required_with:country_prices', 'string', 'size:3'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        if (array_key_exists('country_prices', $data)) $data['country_prices'] = $this->normalizeCountryPrices($data['country_prices']);
        $plan = Plan::create($data + ['is_active' => $data['is_active'] ?? true]);
        $this->audit($request, 'plan.created', 'plan', (string) $plan->id, ['code' => $plan->code]);
        return response()->json(['data' => $plan], 201);
    }

    public function updatePlan(Request $request, Plan $plan): JsonResponse
    {
        $this->requireSuperAdmin($request);
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:80'],
            'monthly_price' => ['sometimes', 'required', 'numeric', 'min:0', 'max:9999999999'],
            'currency' => ['sometimes', 'required', 'string', 'size:3'],
            'student_limit' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'features' => ['sometimes', 'required', 'array'],
            'features.*' => ['string', 'max:60'],
            'country_prices' => ['sometimes', 'nullable', 'array', 'max:100'],
            'country_prices.*.monthly_price' => ['required_with:country_prices', 'numeric', 'min:0', 'max:9999999999'],
            'country_prices.*.currency' => ['required_with:country_prices', 'string', 'size:3'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        if (array_key_exists('country_prices', $data)) $data['country_prices'] = $this->normalizeCountryPrices($data['country_prices']);
        $plan->update($data);
        $this->audit($request, 'plan.updated', 'plan', (string) $plan->id, ['fields' => array_keys($data)]);
        return response()->json(['data' => $plan->fresh()]);
    }

}
