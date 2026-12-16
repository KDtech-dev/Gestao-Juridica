<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword as BaseResetPassword;
use Illuminate\Notifications\Messages\MailMessage;

class ResetPasswordNotification extends BaseResetPassword
{
    public function toMail($notifiable)
    {
        $minutes = config('auth.passwords.'.config('auth.defaults.passwords').'.expire', 60);

        return (new MailMessage)
            ->subject(__('Password reset').' - '.config('app.name'))
            ->greeting(__('Hello, :name!', ['name' => $notifiable->name]))
            ->line(__('You requested a password reset for your account.'))
            ->action(__('Reset password'), $this->resetUrl($notifiable))
            ->line(__('This link expires in :count minutes.', ['count' => $minutes]))
            ->line(__('If you did not request this, you can ignore this email.'));
    }
}
