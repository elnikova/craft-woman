import { INTL_LOCALE, currentLocale, localePath, t, te } from '@/i18n';
import type { AppNotification } from '@/types/notification';

/** Shown when a message carries no time zone (order deadlines) */
const DEFAULT_TZ = 'Europe/Kyiv';

/**
 * Params ready for a sentence: dates formatted in the message's time zone, listing kinds translated.
 * The same rules as PlatformNotification::textParams() on the server (e-mails).
 */
function textParams(n: AppNotification): Record<string, string> {
    const tz = String(n.params.timezone ?? DEFAULT_TZ);
    const out: Record<string, string> = {};
    for (const [key, value] of Object.entries(n.params)) {
        if (value === null || value === undefined) out[key] = '';
        else if (key.endsWith('_at'))
            out[key] = new Intl.DateTimeFormat(INTL_LOCALE[currentLocale()], { day: 'numeric', month: 'long', hour: '2-digit', minute: '2-digit', timeZone: tz }).format(new Date(String(value)));
        else if (key === 'kind') out[key] = t(`notifications.kinds.${value}`);
        else out[key] = String(value);
    }
    return out;
}

/** Title line and an optional detail line (a reason, a tracking number, a deadline) */
export function notificationText(n: AppNotification): { title: string; detail: string | null } {
    const base = `notifications.types.${n.type}`;
    const params = textParams(n);
    const details: string[] = [];
    for (const [key, value] of Object.entries(n.params)) {
        if (value !== null && value !== '' && te(`${base}.extra_${key}`)) details.push(t(`${base}.extra_${key}`, params));
    }
    if (n.params.note) details.push(t('notifications.note', { note: String(n.params.note) }));

    return { title: t(`${base}.text`, params), detail: details.length ? details.join(' ') : null };
}

/** Where a click on the notification leads, in the current language */
export function notificationLink(n: AppNotification): string | null {
    return n.path ? localePath(n.path) : null;
}

/** "5 хв тому", "вчора", "3 груд." */
export function timeAgo(iso: string): string {
    const diff = Date.now() - new Date(iso).getTime();
    const rtf = new Intl.RelativeTimeFormat(INTL_LOCALE[currentLocale()], { numeric: 'auto' });
    const minutes = Math.round(diff / 60_000);
    if (minutes < 1) return t('notifications.justNow');
    if (minutes < 60) return rtf.format(-minutes, 'minute');
    const hours = Math.round(minutes / 60);
    if (hours < 24) return rtf.format(-hours, 'hour');
    const days = Math.round(hours / 24);
    if (days < 7) return rtf.format(-days, 'day');
    return new Intl.DateTimeFormat(INTL_LOCALE[currentLocale()], { day: 'numeric', month: 'short' }).format(new Date(iso));
}
