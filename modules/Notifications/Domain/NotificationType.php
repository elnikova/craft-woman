<?php

namespace Modules\Notifications\Domain;

/**
 * Every message the platform sends (domain-rules.md §36–37, decision 56.9).
 *
 * Transactional types (orders, workshops, moderation) are mandatory: they always arrive both in the
 * account and by e-mail. Community and review types are optional and can be switched off per channel.
 */
enum NotificationType: string
{
    // Buyer: orders
    case OrderPlaced = 'order_placed';
    case OrderPaid = 'order_paid';
    case PaymentReminder = 'payment_reminder';
    case OrderExpired = 'order_expired';
    case OrderShipped = 'order_shipped';
    case OrderDelivered = 'order_delivered';
    case OrderCancelled = 'order_cancelled';

    // Maker: sales
    case SaleNew = 'sale_new';
    case SaleCancelled = 'sale_cancelled';

    // Participants: workshops
    case WorkshopCancelled = 'workshop_cancelled';
    case WorkshopRescheduled = 'workshop_rescheduled';
    case WorkshopReminder = 'workshop_reminder';

    // Maker: moderation
    case ModerationApproved = 'moderation_approved';
    case ModerationRejected = 'moderation_rejected';
    case MakerSuspended = 'maker_suspended';

    // Optional
    case ReviewNew = 'review_new';
    case ReviewReply = 'review_reply';
    case FollowerNew = 'follower_new';
    case PostComment = 'post_comment';
    case PostNew = 'post_new';

    public const IN_APP = 'in_app';

    public const MAIL = 'mail';

    /** @return list<string> */
    public static function channels(): array
    {
        return [self::IN_APP, self::MAIL];
    }

    /** @return list<self> types a user may switch off */
    public static function optional(): array
    {
        return [self::ReviewNew, self::ReviewReply, self::FollowerNew, self::PostComment, self::PostNew];
    }

    public function isMandatory(): bool
    {
        return ! in_array($this, self::optional(), true);
    }

    /** Used when the user has not chosen; mandatory types ignore preferences altogether. */
    public function enabledByDefault(string $channel): bool
    {
        if ($channel === self::MAIL) {
            // A message per follower or per post would flood the inbox
            return ! in_array($this, [self::FollowerNew, self::PostNew], true);
        }

        return true;
    }
}
