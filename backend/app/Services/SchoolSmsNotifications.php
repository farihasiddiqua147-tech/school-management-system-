<?php

namespace App\Services;

use App\Models\School;
use App\Models\PlatformSetting;
use Illuminate\Support\Facades\Log;
use Throwable;

class SchoolSmsNotifications
{
    public function __construct(private readonly SmsGateway $gateway) {}

    public function schoolStatusChanged(School $school, string $status, ?string $details = null): void
    {
        $message = match ($status) {
            'approved' => 'Your school account for '.$school->name.' has been approved. Your 30-day trial has started.',
            'suspended' => 'Access to '.$school->name.' has been suspended. Please contact platform support.',
            default => null,
        };

        if ($message === null) {
            return;
        }

        $this->send($school, $message.($details ? ' '.$details : ''), 'school_status');
    }

    public function subscriptionPaymentReviewed(School $school, string $decision, string $planName, string $amount, string $currency, ?string $reviewNote = null): void
    {
        $message = $decision === 'approve'
            ? 'Subscription payment approved for '.$school->name.'. Plan: '.$planName.'. Amount: '.$currency.' '.$amount.'.'
            : 'Subscription payment needs attention for '.$school->name.'. Plan: '.$planName.'. Amount: '.$currency.' '.$amount.'.';

        if ($reviewNote !== null && trim($reviewNote) !== '') {
            $message .= ' Review note: '.trim($reviewNote);
        }

        $this->send($school, $message, 'subscription_payment_review');
    }

    private function send(School $school, string $message, string $event): void
    {
        $phone = trim((string) $school->phone);
        if ($phone === '' || ! config('school_sms.enabled', false)) {
            return;
        }

        try {
            $options = PlatformSetting::query()->first()?->notification_settings ?? [];
        } catch (Throwable) {
            // Keep SMS delivery backward-compatible before platform settings are migrated.
            $options = [];
        }
        if (($options['sms_enabled'] ?? true) !== true) {
            return;
        }
        if ($event === 'school_status' && ($options['registration_alerts'] ?? true) !== true) {
            return;
        }
        if ($event === 'subscription_payment_review' && ($options['payment_alerts'] ?? true) !== true) {
            return;
        }

        try {
            $this->gateway->send($phone, $message);
        } catch (Throwable $exception) {
            // Delivery failures must never roll back school approval or payment review.
            Log::warning('School SMS notification could not be sent.', [
                'school_id' => $school->id,
                'event' => $event,
                'exception' => $exception::class,
            ]);
        }
    }
}
