<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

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
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $approved = $this->status === 'approved';
        $rejected = $this->status === 'rejected';

        $mail = (new MailMessage)
            ->subject($approved
                ? 'Your school account has been approved'
                : ($rejected ? 'Your school registration was rejected' : 'Your school account has been suspended'))
            ->greeting('Hello '.($notifiable->name ?: 'School Administrator').',')
            ->line($approved
                ? 'Your school, '.$this->schoolName.', has been approved on the school management platform.'
                : ($rejected
                    ? 'Your registration for '.$this->schoolName.' was rejected by the platform administrator.'
                    : 'Access to '.$this->schoolName.' has been suspended by the platform administrator.'))
            ->line($approved
                ? 'Your 30-day trial has started. You can now sign in and configure your school.'
                : 'Your school records have not been deleted. Please contact platform support if you need clarification.');

        if ($this->details) {
            $mail->line($this->details);
        }

        $replyTo = PlatformSetting::query()->first()?->email_settings['reply_to'] ?? null;\n        if ($replyTo) { $mail->replyTo($replyTo); }\n        return $mail->line('This is an automated account-status notification.');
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
