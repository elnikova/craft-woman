<?php

namespace Modules\Notifications\Application\Notifications;

use App\Models\User;
use App\Support\Locales;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Modules\Notifications\Domain\NotificationType;

/**
 * One class for every notification type: the text lives in lang/{uk,en}/notifications.php
 * (e-mail) and in the frontend messages (account), both keyed by the type and filled with `params`:
 * `line` always, `line_<param>` only when that param is present, and `note` (a reason) on its own line.
 *
 * The account copy is written immediately; the e-mail goes through the queue so a slow mail server
 * never holds up a request. The user's language comes from User::preferredLocale().
 */
final class PlatformNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /** Shown when no time zone comes with the message (orders) */
    public const DISPLAY_TIMEZONE = 'Europe/Kyiv';

    /**
     * @param  array<string, string|int|float|null>  $params  dates as ISO-8601 strings in keys ending with `_at`
     * @param  string|null  $path  site path without the locale prefix, e.g. /account/orders/CW-123
     * @param  list<string>  $channels  NotificationType::IN_APP / MAIL
     */
    public function __construct(
        public readonly NotificationType $type,
        public readonly array $params,
        public readonly ?string $path,
        public readonly array $channels,
    ) {
        $this->afterCommit();
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return array_values(array_map(
            fn (string $c) => $c === NotificationType::IN_APP ? 'database' : 'mail',
            $this->channels,
        ));
    }

    /** The account copy is written in the same process; mail uses the default queue. */
    public function viaConnections(): array
    {
        return ['database' => 'sync'];
    }

    public function databaseType(object $notifiable): string
    {
        return $this->type->value;
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return ['params' => $this->params, 'path' => $this->path];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $key = 'notifications.types.'.$this->type->value;
        $params = $this->textParams();

        $mail = (new MailMessage)
            ->subject(__("{$key}.subject", $params))
            ->greeting(__('notifications.greeting', ['name' => $notifiable->name ?? '']))
            ->line(__("{$key}.line", $params));

        // Optional sentences: `line_<param>` is added when that param is present (e.g. a tracking number)
        foreach ($this->params as $name => $value) {
            if (filled($value) && trans()->has("{$key}.line_{$name}")) {
                $mail->line(__("{$key}.line_{$name}", $params));
            }
        }
        if (filled($this->params['note'] ?? null)) {
            $mail->line(__('notifications.note', ['note' => (string) $this->params['note']]));
        }
        if ($this->path !== null) {
            $mail->action(__('notifications.open'), $this->url($notifiable));
        }

        return $mail->line(__($this->type->isMandatory() ? 'notifications.footer_mandatory' : 'notifications.footer_optional'))
            ->salutation(__('notifications.salutation'));
    }

    /** Absolute link in the reader's language (English pages live under /en) */
    public function url(object $notifiable): string
    {
        $locale = $notifiable instanceof User ? $notifiable->preferredLocale() : Locales::DEFAULT;
        $prefix = $locale === Locales::DEFAULT ? '' : '/'.$locale;

        return rtrim((string) config('app.url'), '/').$prefix.($this->path ?? '/');
    }

    /**
     * Params ready for a sentence in the current locale: dates formatted in the message's time zone,
     * listing kinds translated.
     *
     * @return array<string, string>
     */
    public function textParams(): array
    {
        $tz = (string) ($this->params['timezone'] ?? self::DISPLAY_TIMEZONE);
        $out = [];
        foreach ($this->params as $name => $value) {
            if ($value === null) {
                $out[$name] = '';
            } elseif (str_ends_with($name, '_at')) {
                $out[$name] = CarbonImmutable::parse((string) $value)->setTimezone($tz)->locale(app()->getLocale())->isoFormat('D MMMM, HH:mm');
            } elseif ($name === 'kind') {
                $out[$name] = __("notifications.kinds.{$value}");
            } else {
                $out[$name] = (string) $value;
            }
        }

        return $out;
    }
}
