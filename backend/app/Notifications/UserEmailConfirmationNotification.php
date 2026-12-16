<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class UserEmailConfirmationNotification extends Notification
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
            ->subject(__('Confirm your email').' - '.config('app.name'))
            ->greeting(__('Hello, :name!', ['name' => $notifiable->name]))
            ->line(__('An account was created for you in :app.', ['app' => config('app.name')]))
            ->line(__('To start using it, confirm your email address using the button below. The password will be given to you by the administrator.'))
            ->action(__('Confirm email'), $this->url)
            ->line(__('This link expires in :count hours and can only be used once.', ['count' => $this->hours]))
            ->line(__('If you were not expecting this email, you can ignore it.'));
    }
}
