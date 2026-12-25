<?php

namespace App\\Console\\Commands;

use App\\Models\\School;
use App\\Models\\Subscription;
use Illuminate\\Console\\Command;
use Illuminate\\Support\\Facades\\DB;

class ExpireSchoolTrials extends Command
{
    protected $signature = 'schools:expire-trials';
    protected $description = 'Suspend schools whose approved free trial has expired, retaining all school records.';

    public function handle(): int
    {
        $expired = Subscription::query()
            ->where('status', 'trial')
            ->whereNotNull('trial_ends_at')
            ->where('trial_ends_at', '<=', now())
            ->pluck('school_id');

        if ($expired->isEmpty()) {
            $this->info('No expired school trials found.');
            return self::SUCCESS;
        }

        DB::transaction(function () use ($expired): void {
            Subscription::whereIn('school_id', $expired)
                ->where('status', 'trial')
                ->update(['status' => 'expired', 'updated_at' => now()]);

            School::whereIn('id', $expired)
                ->where('status', 'active')
                ->update(['status' => 'suspended', 'updated_at' => now()]);
        });

        $this->info('Expired and suspended '.$expired->count().' school trial(s). Records were retained.');
        return self::SUCCESS;
    }
}
