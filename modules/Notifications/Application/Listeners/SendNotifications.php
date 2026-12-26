<?php

namespace Modules\Notifications\Application\Listeners;

use App\Events\ContentModerated;
use Illuminate\Events\Dispatcher;
use Modules\Community\Application\Events\MakerFollowed;
use Modules\Community\Application\Events\PostCommented;
use Modules\Community\Application\Events\PostPublished;
use Modules\Notifications\Application\Services\NotificationService;
use Modules\Notifications\Domain\NotificationType as T;
use Modules\Orders\Application\Events\OrderExpired;
use Modules\Orders\Application\Events\OrderGroupCancelled;
use Modules\Orders\Application\Events\OrderGroupDelivered;
use Modules\Orders\Application\Events\OrderGroupShipped;
use Modules\Orders\Application\Events\OrderPaid;
use Modules\Orders\Application\Events\OrderPlaced;
use Modules\Orders\Application\Events\PaymentDueSoon;
use Modules\Reviews\Application\Events\ReviewPosted;
use Modules\Reviews\Application\Events\ReviewReplied;
use Modules\Workshops\Application\Events\WorkshopCancelled;
use Modules\Workshops\Application\Events\WorkshopRescheduled;
use Modules\Workshops\Application\Events\WorkshopStartsSoon;

/**
 * Turns what happened in other modules into messages. The only place that knows who is told what;
 * the modules themselves just publish events. Paths are site paths without the locale prefix.
 */
final class SendNotifications
{
    public function __construct(private readonly NotificationService $notify) {}

    /** @return array<class-string, string> */
    public function subscribe(Dispatcher $events): array
    {
        return [
            OrderPlaced::class => 'orderPlaced',
            OrderPaid::class => 'orderPaid',
            PaymentDueSoon::class => 'paymentDueSoon',
            OrderExpired::class => 'orderExpired',
            OrderGroupShipped::class => 'orderShipped',
            OrderGroupDelivered::class => 'orderDelivered',
            OrderGroupCancelled::class => 'orderCancelled',
            WorkshopCancelled::class => 'workshopCancelled',
            WorkshopRescheduled::class => 'workshopRescheduled',
            WorkshopStartsSoon::class => 'workshopStartsSoon',
            ContentModerated::class => 'moderated',
            ReviewPosted::class => 'reviewPosted',
            ReviewReplied::class => 'reviewReplied',
            MakerFollowed::class => 'followed',
            PostCommented::class => 'commented',
            PostPublished::class => 'postPublished',
        ];
    }

    // ---------- Orders ----------

    public function orderPlaced(OrderPlaced $e): void
    {
        $this->notify->send($e->userUuid, T::OrderPlaced, ['number' => $e->orderNumber, 'due_at' => $e->paymentDueAt], $this->order($e->orderNumber));
        // Payment on delivery: the Makers can start right away. Online orders reach them once paid.
        if (! $e->payOnline) {
            $this->notify->sendToMakers($e->makerProfileUuids, T::SaleNew, ['number' => $e->orderNumber], '/account/sales');
        }
    }

    public function orderPaid(OrderPaid $e): void
    {
        if ($e->orderNumber === '') {
            return;
        }
        $this->notify->send((string) $e->userUuid, T::OrderPaid, ['number' => $e->orderNumber], $this->order($e->orderNumber));
        $this->notify->sendToMakers($e->makerProfileUuids, T::SaleNew, ['number' => $e->orderNumber], '/account/sales');
    }

    public function paymentDueSoon(PaymentDueSoon $e): void
    {
        $this->notify->send($e->userUuid, T::PaymentReminder, ['number' => $e->orderNumber, 'due_at' => $e->paymentDueAt], $this->order($e->orderNumber));
    }

    public function orderExpired(OrderExpired $e): void
    {
        $this->notify->send($e->userUuid, T::OrderExpired, ['number' => $e->orderNumber, 'due_at' => $e->paymentDueAt], $this->order($e->orderNumber));
    }

    public function orderShipped(OrderGroupShipped $e): void
    {
        $this->notify->send($e->buyerUuid, T::OrderShipped, ['number' => $e->orderNumber, 'maker' => $e->makerName, 'tracking' => $e->trackingNumber], $this->order($e->orderNumber));
    }

    public function orderDelivered(OrderGroupDelivered $e): void
    {
        $this->notify->send($e->buyerUuid, T::OrderDelivered, ['number' => $e->orderNumber, 'maker' => $e->makerName], $this->order($e->orderNumber));
    }

    public function orderCancelled(OrderGroupCancelled $e): void
    {
        if ($e->cancelledBy === OrderGroupCancelled::BY_MAKER) {
            $this->notify->send($e->buyerUuid, T::OrderCancelled, ['number' => $e->orderNumber, 'maker' => $e->makerName, 'note' => $e->reason], $this->order($e->orderNumber));
        } elseif ($e->wasPaid) {
            $this->notify->sendToMakers($e->makerProfileUuid, T::SaleCancelled, ['number' => $e->orderNumber], '/account/sales');
        }
    }

    // ---------- Workshops ----------

    public function workshopCancelled(WorkshopCancelled $e): void
    {
        $this->notify->send($e->participantUuids, T::WorkshopCancelled, ['workshop' => $e->workshopName, 'note' => $e->reason], "/workshops/{$e->slug}");
    }

    public function workshopRescheduled(WorkshopRescheduled $e): void
    {
        $this->notify->send($e->participantUuids, T::WorkshopRescheduled, ['workshop' => $e->workshopName, 'starts_at' => $e->startsAt, 'timezone' => $e->timezone], "/workshops/{$e->slug}");
    }

    public function workshopStartsSoon(WorkshopStartsSoon $e): void
    {
        $this->notify->send($e->participantUuids, T::WorkshopReminder, ['workshop' => $e->workshopName, 'starts_at' => $e->startsAt, 'timezone' => $e->timezone], "/workshops/{$e->slug}");
    }

    // ---------- Moderation ----------

    public function moderated(ContentModerated $e): void
    {
        $type = match ($e->decision) {
            ContentModerated::APPROVED => T::ModerationApproved,
            ContentModerated::SUSPENDED => T::MakerSuspended,
            default => T::ModerationRejected,
        };
        $path = match ($e->kind) {
            'product' => "/account/products/{$e->uuid}",
            'course' => "/account/courses/{$e->uuid}",
            'workshop' => "/account/workshops/{$e->uuid}",
            default => '/account/studio',
        };
        $this->notify->sendToMakers($e->makerProfileUuid, $type, ['kind' => $e->kind, 'title' => $e->title, 'note' => $e->note], $path);
    }

    // ---------- Reviews ----------

    public function reviewPosted(ReviewPosted $e): void
    {
        $this->notify->sendToMakers($e->makerProfileUuid, T::ReviewNew, [
            'kind' => $e->targetKind, 'title' => $e->targetName, 'author' => $e->authorName, 'rating' => $e->rating,
        ], '/account/reviews');
    }

    public function reviewReplied(ReviewReplied $e): void
    {
        $this->notify->send($e->authorUuid, T::ReviewReply, ['kind' => $e->targetKind, 'title' => $e->targetName, 'maker' => $e->makerName], $e->targetPath.'#reviews');
    }

    // ---------- Community ----------

    public function followed(MakerFollowed $e): void
    {
        $this->notify->sendToMakers($e->makerProfileUuid, T::FollowerNew, ['follower' => $e->followerName], '/account/community');
    }

    public function commented(PostCommented $e): void
    {
        $this->notify->send($e->recipientUuids, T::PostComment, ['author' => $e->commenterName, 'excerpt' => $e->excerpt], "/community/posts/{$e->postUuid}");
    }

    public function postPublished(PostPublished $e): void
    {
        $this->notify->send($e->followerUuids, T::PostNew, ['maker' => $e->makerName, 'excerpt' => $e->excerpt], "/community/posts/{$e->postUuid}");
    }

    private function order(string $number): string
    {
        return "/account/orders/{$number}";
    }
}
