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

        $mail = (new MailMessage)
            ->subject(match ($this->status) { 'approved' => 'Your school account has been approved', 'rejected' => 'Your school registration was not approved', default => 'Your school account has been suspended' })
            ->greeting('Hello '.($notifiable->name ?: 'School Administrator').',')
            ->line(match ($this->status) { 'approved' => 'Your school, '.$this->schoolName.', has been approved on the school management platform.', 'rejected' => 'The registration for '.$this->schoolName.' was not approved by the platform administrator.', default => 'Access to '.$this->schoolName.' has been suspended by the platform administrator.' })
            ->line(match ($this->status) { 'approved' => 'Your 30-day trial has started. You can now sign in and configure your school.', 'rejected' => 'Reason: '.($this->details ?? 'Please contact platform support for more information.'), default => 'Your school records have not been deleted. Please contact platform support if you believe this action was made in error.' });

        if ($this->details) {
            $mail->line($this->details);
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
