<?php

namespace App\Notifications;

use App\Models\User;
use App\Support\Locales;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use SensitiveParameter;

/**
 * The link for choosing a new password. The language comes from User::preferredLocale().
 *
 * The queued job carries the token in plain text (the database keeps only its hash), so the payload
 * is encrypted: reading `jobs` or `failed_jobs` is not enough to take over an account.
 */
final class ResetPasswordNotification extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public function __construct(#[SensitiveParameter] public readonly string $token)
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
        $minutes = (int) config('auth.passwords.'.config('auth.defaults.passwords').'.expire');

        return (new MailMessage)
            ->subject(__('passwords.mail.subject'))
            ->greeting(__('notifications.greeting', ['name' => $notifiable->name]))
            ->line(__('passwords.mail.line'))
            ->action(__('passwords.mail.action'), $this->url($notifiable))
            ->line(__('passwords.mail.expires', ['minutes' => $minutes]))
            ->line(__('passwords.mail.ignore'))
            ->salutation(__('notifications.salutation'));
    }

    /** SPA page in the reader's language (English pages live under /en) */
    public function url(User $notifiable): string
    {
        $locale = $notifiable->preferredLocale();
        $prefix = $locale === Locales::DEFAULT ? '' : '/'.$locale;
        $query = http_build_query([
            'token' => $this->token,
            'email' => $notifiable->getEmailForPasswordReset(),
        ], encoding_type: PHP_QUERY_RFC3986);

        return rtrim((string) config('app.url'), '/').$prefix.'/reset-password?'.$query;
    }
}
