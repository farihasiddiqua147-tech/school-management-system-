<?php

namespace App\\Http\\Controllers\\Api;

use App\\Http\\Controllers\\Controller;
use App\\Models\\School;
use Illuminate\\Http\\JsonResponse;
use Illuminate\\Http\\Request;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Validation\\Rule;

class SuperAdminController extends Controller
{
    private function requireSuperAdmin(Request $request): void
    {
        abort_unless($request->user()?->role === 'super_admin', 403, 'Super-admin access required.');
    }

    public function overview(Request $request): JsonResponse
    {
        $this->requireSuperAdmin($request);

        return response()->json([
            'schools' => [
                'total' => School::count(),
                'pending' => School::where('status', 'pending')->count(),
                'active' => School::where('status', 'active')->count(),
                'suspended' => School::where('status', 'suspended')->count(),
            ],
            'subscriptions' => [
                'trial' => \\App\\Models\\Subscription::where('status', 'trial')->count(),
                'active' => \\App\\Models\\Subscription::where('status', 'active')->count(),
                'expired' => \\App\\Models\\Subscription::where('status', 'expired')->count(),
            ],
        ]);
    }

    public function schools(Request $request): JsonResponse
    {
        $this->requireSuperAdmin($request);
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(['pending', 'active', 'suspended'])],
            'search' => ['nullable', 'string', 'max:120'],
        ]);

        $query = School::with(['subscription.plan', 'users' => fn ($q) => $q->whereIn('role', ['school_admin'])->select('id', 'school_id', 'name', 'email')])
            ->withCount('students')
            ->orderByDesc('created_at');

        if (!empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        if (!empty($filters['search'])) {
            $term = $filters['search'];
            $like = '%'.mb_strtolower($term).'%';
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

        return response()->json(['message' => 'School approved. Its 30-day trial starts now.', 'school' => $school->fresh()->load('subscription.plan')]);
    }

    public function suspendSchool(Request $request, School $school): JsonResponse
    {
        $this->requireSuperAdmin($request);
        DB::transaction(function () use ($school): void {
            $school->update(['status' => 'suspended']);
            $school->subscription()->update(['status' => 'suspended']);
        });
        return response()->json(['message' => 'School suspended. Its records have been retained.']);
    }
}
