<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class EmailChangeNotification extends Notification
{
    public function __construct(
        private readonly string $name,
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
            ->subject(__('Confirm your new email').' - '.config('app.name'))
            ->greeting(__('Hello, :name!', ['name' => $this->name]))
            ->line(__('This address was registered as the new email of your account in :app.', ['app' => config('app.name')]))
            ->line(__('The change only takes effect after you confirm it.'))
            ->action(__('Confirm email'), $this->url)
            ->line(__('This link expires in :count hours and can only be used once.', ['count' => $this->hours]))
            ->line(__('If you did not request this change, you can ignore this email.'));
    }
}
