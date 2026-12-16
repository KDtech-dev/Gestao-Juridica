<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class UserInviteNotification extends Notification
{
    public function __construct(
        private readonly string $url,
        private readonly int $hours,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('Your access to :app', ['app' => config('app.name')]))
            ->greeting(__('Hello, :name!', ['name' => $notifiable->name]))
            ->line(__('An account was created for you in :app.', ['app' => config('app.name')]))
            ->line(__('To start using it, set your password using the button below.'))
            ->action(__('Set password'), $this->url)
            ->line(__('This link expires in :count hours and can only be used once.', ['count' => $this->hours]))
            ->line(__('If you were not expecting this invitation, you can ignore this email.'));
    }
}
