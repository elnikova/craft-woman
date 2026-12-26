<?php

namespace Modules\Orders\Application\Services;

use App\Support\Locales;
use Illuminate\Support\Facades\DB;
use Modules\Marketplace\Application\Services\InventoryService;
use Modules\Orders\Application\Events\OrderExpired;
use Modules\Orders\Application\Events\OrderGroupCancelled;
use Modules\Orders\Application\Events\OrderGroupDelivered;
use Modules\Orders\Application\Events\OrderGroupShipped;
use Modules\Orders\Application\Events\OrderPaid;
use Modules\Orders\Application\Events\PaymentDueSoon;
use Modules\Orders\Application\Purchasables\PurchasableCatalog;
use Modules\Orders\Domain\Exceptions\OrderRuleViolation;
use Modules\Orders\Domain\GroupStatus;
use Modules\Orders\Domain\OrderStatus;
use Modules\Orders\Domain\PaymentMethod;
use Modules\Orders\Infrastructure\Persistence\Order;
use Modules\Orders\Infrastructure\Persistence\OrderGroup;
use Modules\Orders\Infrastructure\Persistence\OrderItem;

/** After checkout: payment confirmation, cancellation, Maker fulfilment. */
final class OrderService
{
    public function __construct(
        private readonly InventoryService $inventory,
        private readonly PurchasableCatalog $catalog,
    ) {}

    /** Called by the payment provider (Stripe webhook, next step) or the local test payment. */
    public function markPaid(Order $order): Order
    {
        if ($order->status !== OrderStatus::PendingPayment) {
            return $order; // idempotent: webhooks may arrive twice
        }
        // Too late: the stock and seats may already be someone else's. Cancel (if the job hasn't yet) and refuse.
        if ($order->isPaymentOverdue()) {
            $this->expire($order);
            throw OrderRuleViolation::paymentExpired(CheckoutService::paymentTimeoutHours());
        }

        return DB::transaction(function () use ($order) {
            $order->paid_at = now();
            foreach ($order->groups()->with('items')->get() as $group) {
                // Digital-only parts are complete once paid; physical ones go to the Maker for shipping
                $group->status = $group->status->transitionTo($group->hasPhysical() ? GroupStatus::AwaitingShipment : GroupStatus::Completed);
                $group->save();
            }
            $order->unsetRelation('groups');
            $order->syncStatus();

            // Other modules react to payment: Education grants course access, Workshops confirm seats
            $items = OrderItem::query()->whereIn('order_group_uuid', $order->groups()->select('uuid'))->get(['uuid', 'course_uuid', 'workshop_uuid']);
            $courseItems = $items->whereNotNull('course_uuid')
                ->map(fn (OrderItem $i) => ['order_item_uuid' => $i->uuid, 'course_uuid' => $i->course_uuid])
                ->values()->all();
            $workshopItems = $items->whereNotNull('workshop_uuid')->pluck('uuid')->values()->all();
            $makers = $order->groups()->pluck('maker_profile_uuid')->unique()->values()->all();
            DB::afterCommit(fn () => OrderPaid::dispatch($order->uuid, $order->user_uuid, $courseItems, $workshopItems, $order->order_number, $makers));

            return $order;
        });
    }

    /** The customer may cancel while nothing has left any Maker and the order isn't paid online. */
    public function cancelByCustomer(Order $order): Order
    {
        $order->loadMissing('groups.items');
        $cancellable = $order->groups->every(fn (OrderGroup $g) => in_array($g->status, [GroupStatus::PendingPayment, GroupStatus::AwaitingShipment], true))
            && ($order->status === OrderStatus::PendingPayment || $order->payment_method === PaymentMethod::CashOnDelivery);

        if (! $cancellable) {
            throw OrderRuleViolation::notCancellable();
        }

        return DB::transaction(function () use ($order) {
            $reason = __('domain.order.cancelled_by_customer', [], Locales::DEFAULT);
            $wasPaid = $order->payment_method === PaymentMethod::CashOnDelivery;
            foreach ($order->groups as $group) {
                $this->cancelGroup($group, $reason);
                $this->afterCommit(new OrderGroupCancelled(
                    $order->order_number, (string) $order->user_uuid, $group->maker_profile_uuid, $group->maker_name,
                    OrderGroupCancelled::BY_CUSTOMER, $reason, $wasPaid,
                ));
            }
            $order->unsetRelation('groups');
            $order->syncStatus();

            return $order;
        });
    }

    /**
     * Cancel every unpaid online order whose payment window has passed.
     *
     * @return int how many orders were cancelled
     */
    public function expireOverdue(): int
    {
        $count = 0;
        Order::query()
            ->where('status', OrderStatus::PendingPayment)
            ->whereNotNull('payment_due_at')
            ->where('payment_due_at', '<=', now())
            ->orderBy('payment_due_at')
            ->pluck('uuid')
            ->each(function (string $uuid) use (&$count) {
                if ($this->expire(Order::query()->findOrFail($uuid))) {
                    $count++;
                }
            });

        return $count;
    }

    /**
     * Remind customers whose payment window closes within the reminder period. Each order once.
     *
     * @return int how many reminders were sent
     */
    public function remindDue(): int
    {
        $hours = (int) config('orders.payment_reminder_hours', 3);
        // A window shorter than the reminder period would trigger the reminder right at checkout
        if ($hours <= 0 || $hours >= CheckoutService::paymentTimeoutHours()) {
            return 0;
        }

        $count = 0;
        Order::query()
            ->where('status', OrderStatus::PendingPayment)
            ->whereNull('payment_reminder_sent_at')
            ->whereNotNull('user_uuid')
            ->where('payment_due_at', '>', now())
            ->where('payment_due_at', '<=', now()->addHours($hours))
            ->orderBy('payment_due_at')
            ->get()
            ->each(function (Order $order) use (&$count) {
                // Claim the order first so two schedulers never send twice
                $claimed = Order::query()->whereKey($order->uuid)->whereNull('payment_reminder_sent_at')
                    ->update(['payment_reminder_sent_at' => now()]);
                if ($claimed === 1) {
                    PaymentDueSoon::dispatch($order->order_number, $order->user_uuid, $order->payment_due_at->toIso8601String());
                    $count++;
                }
            });

        return $count;
    }

    /** Cancel one overdue order and release its stock and workshop seats. Safe to call twice. */
    public function expire(Order $order): bool
    {
        return DB::transaction(function () use ($order) {
            /** @var Order $locked */
            $locked = Order::query()->lockForUpdate()->findOrFail($order->uuid);
            if (! $locked->isPaymentOverdue()) {
                return false; // paid or cancelled in the meantime
            }

            $reason = __('domain.order.expired_reason', ['hours' => CheckoutService::paymentTimeoutHours()], Locales::DEFAULT);
            foreach ($locked->groups()->get() as $group) {
                if ($group->status === GroupStatus::PendingPayment) {
                    $this->cancelGroup($group, $reason);
                }
            }
            $locked->expired_at = now();
            $locked->unsetRelation('groups');
            $locked->syncStatus();
            if ($locked->user_uuid) {
                $this->afterCommit(new OrderExpired($locked->order_number, $locked->user_uuid, $locked->payment_due_at->toIso8601String()));
            }

            $order->setRawAttributes($locked->getAttributes(), true);
            $order->unsetRelation('groups');

            return true;
        });
    }

    public function ship(OrderGroup $group, ?string $trackingNumber): OrderGroup
    {
        return DB::transaction(function () use ($group, $trackingNumber) {
            $group->status = $group->status->transitionTo(GroupStatus::Shipped);
            $group->save();
            $group->delivery?->update(['status' => 'shipped', 'tracking_number' => $trackingNumber, 'shipped_at' => now()]);
            $group->order->syncStatus();
            if ($group->order->user_uuid) {
                $this->afterCommit(new OrderGroupShipped($group->order->order_number, $group->order->user_uuid, $group->maker_name, $trackingNumber));
            }

            return $group;
        });
    }

    public function deliver(OrderGroup $group): OrderGroup
    {
        return DB::transaction(function () use ($group) {
            $group->status = $group->status->transitionTo(GroupStatus::Delivered);
            $group->save();
            $group->delivery?->update(['status' => 'delivered', 'delivered_at' => now()]);

            // Payment on delivery: once everything is delivered, the money has been collected
            $order = $group->order;
            $order->syncStatus();
            if ($order->payment_method === PaymentMethod::CashOnDelivery && $order->status === OrderStatus::Completed) {
                $order->update(['paid_at' => now()]);
            }
            if ($order->user_uuid) {
                $this->afterCommit(new OrderGroupDelivered($order->order_number, $order->user_uuid, $group->maker_name));
            }

            return $group;
        });
    }

    public function cancelByMaker(OrderGroup $group, string $reason): OrderGroup
    {
        if ($group->status !== GroupStatus::AwaitingShipment) {
            throw OrderRuleViolation::invalidGroupTransition($group->status, GroupStatus::Cancelled);
        }

        return DB::transaction(function () use ($group, $reason) {
            $this->cancelGroup($group, $reason);
            $group->order->syncStatus();
            if ($group->order->user_uuid) {
                $this->afterCommit(new OrderGroupCancelled(
                    $group->order->order_number, $group->order->user_uuid, $group->maker_profile_uuid, $group->maker_name,
                    OrderGroupCancelled::BY_MAKER, $reason, true,
                ));
            }

            return $group;
        });
    }

    public function canDownload(Order $order, OrderItem $item): bool
    {
        $group = $order->groups->firstWhere('uuid', $item->order_group_uuid);

        return $item->isDigital() && $order->paid_at !== null && $group && $group->status !== GroupStatus::Cancelled;
    }

    /** Events leave only once the data they describe is committed */
    private function afterCommit(object $event): void
    {
        DB::afterCommit(fn () => event($event));
    }

    private function cancelGroup(OrderGroup $group, string $reason): void
    {
        $group->status = $group->status->transitionTo(GroupStatus::Cancelled);
        $group->cancel_reason = $reason;
        $group->save();

        // Return reserved stock and held workshop seats
        $items = $group->items()->get();
        foreach ($items as $item) {
            if ($item->isPhysical() && $item->product_variant_uuid) {
                $this->inventory->increment($item->product_variant_uuid, $item->quantity);
            }
        }
        $this->catalog->releaseSeats($items->filter->isWorkshop()->pluck('uuid')->values()->all(), $reason);
        $group->delivery?->update(['status' => 'cancelled']);
    }
}
