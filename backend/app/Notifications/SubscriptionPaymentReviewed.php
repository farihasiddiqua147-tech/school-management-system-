<?php

namespace App\Notifications;

use App\Models\PlatformSetting;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Throwable;

class SubscriptionPaymentReviewed extends Notification
{
    use Queueable;

    public function __construct(
        public readonly string $decision,
        public readonly string $schoolName,
        public readonly string $planName,
        public readonly string $amount,
        public readonly string $currency,
        public readonly ?string $reviewNote = null,
    ) {}

    public function via(object $notifiable): array
    {
        try {
            $options = PlatformSetting::query()->first()?->notification_settings ?? [];
            $channels = [];
            if (($options['email_enabled'] ?? true) && ($options['payment_alerts'] ?? true)) {
                $channels[] = 'mail';
            }
            if ($options['in_app_enabled'] ?? true) {
                $channels[] = 'database';
            }
            return $channels;
        } catch (Throwable) {
            return ['mail'];
        }
    }

    public function toMail(object $notifiable): MailMessage
    {
        $approved = $this->decision === 'approve';
        $mail = (new MailMessage)
            ->subject($approved ? 'School subscription payment approved' : 'School subscription payment needs attention')
            ->greeting('Hello '.($notifiable->name ?: 'School Administrator').',')
            ->line($approved
                ? 'Your subscription payment reference for '.$this->schoolName.' has been approved.'
                : 'Your subscription payment reference for '.$this->schoolName.' was not approved.')
            ->line('Plan: '.$this->planName)
            ->line('Amount reviewed: '.$this->currency.' '.$this->amount)
            ->line($approved
                ? 'Your school subscription has been activated for the next 30 days.'
                : 'Please check the review note below and contact platform support if you need help.');

        if ($this->reviewNote) {
            $mail->line('Review note: '.$this->reviewNote);
        }

        $replyTo = PlatformSetting::query()->first()?->email_settings['reply_to'] ?? null;
        if ($replyTo) {
            $mail->replyTo($replyTo);
        }

        return $mail->line('This is an automated subscription review notification.');
    }

    public function toArray(object $notifiable): array
    {
        return [
            'decision' => $this->decision,
            'school_name' => $this->schoolName,
            'plan_name' => $this->planName,
            'amount' => $this->amount,
            'currency' => $this->currency,
            'review_note' => $this->reviewNote,
        ];
    }
}
