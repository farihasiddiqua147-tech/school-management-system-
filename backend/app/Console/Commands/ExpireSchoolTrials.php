<?php

namespace App\Console\Commands;

use App\Models\School;
use App\Models\Subscription;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ExpireSchoolTrials extends Command
{
    protected $signature = 'schools:expire-subscriptions';
    protected $description = 'Suspend schools whose free trials or paid subscriptions have expired, retaining all school records.';

    public function handle(): int
    {
        $expiredTrialIds = Subscription::query()
            ->where('status', 'trial')
            ->whereNotNull('trial_ends_at')
            ->where('trial_ends_at', '<=', now())
            ->pluck('school_id');

        $expiredPaidIds = Subscription::query()
            ->where('status', 'active')
            ->whereNotNull('ends_at')
            ->where('ends_at', '<=', now())
            ->pluck('school_id');

        $expiredSchoolIds = $expiredTrialIds->merge($expiredPaidIds)->unique()->values();
        if ($expiredSchoolIds->isEmpty()) {
            $this->info('No expired trials or paid subscriptions found.');
            return self::SUCCESS;
        }

        DB::transaction(function () use ($expiredSchoolIds): void {
            Subscription::whereIn('school_id', $expiredSchoolIds)
                ->where('status', 'trial')
                ->whereNotNull('trial_ends_at')
                ->where('trial_ends_at', '<=', now())
                ->update(['status' => 'expired', 'updated_at' => now()]);

            Subscription::whereIn('school_id', $expiredSchoolIds)
                ->where('status', 'active')
                ->whereNotNull('ends_at')
                ->where('ends_at', '<=', now())
                ->update(['status' => 'expired', 'updated_at' => now()]);

            School::whereIn('id', $expiredSchoolIds)
                ->where('status', 'active')
                ->update(['status' => 'suspended', 'updated_at' => now()]);
        });

        $this->info('Expired and suspended '.$expiredSchoolIds->count().' school subscription(s). Records were retained.');
        return self::SUCCESS;
    }
}
