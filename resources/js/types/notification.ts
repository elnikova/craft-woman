/** Mirrors Modules\Notifications\Domain\NotificationType */
export type NotificationType =
    | 'order_placed'
    | 'order_paid'
    | 'payment_reminder'
    | 'order_expired'
    | 'order_shipped'
    | 'order_delivered'
    | 'order_cancelled'
    | 'sale_new'
    | 'sale_cancelled'
    | 'workshop_cancelled'
    | 'workshop_rescheduled'
    | 'workshop_reminder'
    | 'moderation_approved'
    | 'moderation_rejected'
    | 'maker_suspended'
    | 'review_new'
    | 'review_reply'
    | 'follower_new'
    | 'post_comment'
    | 'post_new';

export type NotificationChannel = 'in_app' | 'mail';

/** Mirrors NotificationController::present(). Dates in params are ISO strings in keys ending with `_at`. */
export interface AppNotification {
    id: string;
    type: NotificationType;
    params: Record<string, string | number | null>;
    /** Site path without the locale prefix */
    path: string | null;
    read_at: string | null;
    created_at: string;
}

export interface NotificationPage {
    data: AppNotification[];
    meta: { current_page: number; last_page: number; total: number; unread: number };
}

export interface NotificationPreference {
    type: NotificationType;
    mandatory: boolean;
    channels: Record<NotificationChannel, boolean>;
}
