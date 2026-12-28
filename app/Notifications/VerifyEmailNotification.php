<?php

namespace App\Notifications;

use App\Models\User;
use App\Support\EmailVerificationLink;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Asks to confirm the account's address. The language comes from User::preferredLocale().
 * The link is made when the e-mail is sent, so the queued job holds no signature.
 */
final class VerifyEmailNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct()
    {
        $this->afterCommit();
    }

    /** @return list<string> */
    public function via(User $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('auth.verify_mail.subject'))
            ->greeting(__('notifications.greeting', ['name' => $notifiable->name]))
            ->line(__('auth.verify_mail.line'))
            ->action(__('auth.verify_mail.action'), EmailVerificationLink::url($notifiable))
            ->line(__('auth.verify_mail.expires', ['hours' => EmailVerificationLink::HOURS]))
            ->line(__('auth.verify_mail.ignore'))
            ->salutation(__('notifications.salutation'));
    }
}
