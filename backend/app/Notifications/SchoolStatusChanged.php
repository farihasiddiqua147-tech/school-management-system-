<?php

namespace App\Notifications;

use App\Models\PlatformSetting;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Throwable;

class SchoolStatusChanged extends Notification
{
    use Queueable;

    public function __construct(
        public readonly string $status,
        public readonly string $schoolName,
        public readonly ?string $details = null,
    ) {}

    public function via(object $notifiable): array
    {
        try {
            $options = PlatformSetting::query()->first()?->notification_settings ?? [];
            $channels = [];
            if (($options['email_enabled'] ?? true) && ($options['registration_alerts'] ?? true)) {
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
        $approved = $this->status === 'approved';
        $rejected = $this->status === 'rejected';
        $reactivated = $this->status === 'reactivated';

        $mail = (new MailMessage)
            ->subject($approved
                ? 'Your school account has been approved'
                : ($rejected
                    ? 'Your school registration was rejected'
                    : ($reactivated ? 'Your school account has been reactivated' : 'Your school account has been suspended')))
            ->greeting('Hello '.($notifiable->name ?: 'School Administrator').',')
            ->line($approved
                ? 'Your school, '.$this->schoolName.', has been approved on the school management platform.'
                : ($rejected
                    ? 'Your registration for '.$this->schoolName.' was rejected by the platform administrator.'
                    : ($reactivated
                        ? 'Access to '.$this->schoolName.' has been restored by the platform administrator.'
                        : 'Access to '.$this->schoolName.' has been suspended by the platform administrator.')))
            ->line($approved
                ? 'Your 30-day trial has started. You can now sign in and configure your school.'
                : ($reactivated
                    ? 'Your subscription has been reactivated. You can sign in and continue using your school portal.'
                    : 'Your school records have not been deleted. Please contact platform support if you need clarification.'));

        if ($this->details) {
            $mail->line($this->details);
        }

        $replyTo = PlatformSetting::query()->first()?->email_settings['reply_to'] ?? null;
        if ($replyTo) {
            $mail->replyTo($replyTo);
        }

        return $mail->line('This is an automated account-status notification.');
    }

    public function toArray(object $notifiable): array
    {
        return [
            'status' => $this->status,
            'school_name' => $this->schoolName,
            'details' => $this->details,
        ];
    }
}
