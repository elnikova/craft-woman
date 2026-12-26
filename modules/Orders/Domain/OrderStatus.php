<?php

namespace Modules\Orders\Domain;

/**
 * Overall order state (schema §7.3). Derived from the groups' states, so the order never
 * contradicts what each Maker is doing (domain-rules.md §23: Makers fulfil independently).
 */
enum OrderStatus: string
{
    case PendingPayment = 'pending_payment';
    case Processing = 'processing';
    case PartiallyShipped = 'partially_shipped';
    case Shipped = 'shipped';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    /** @param list<GroupStatus> $groups */
    public static function derive(array $groups): self
    {
        $active = array_values(array_filter($groups, fn (GroupStatus $g) => $g !== GroupStatus::Cancelled));

        if ($active === []) {
            return self::Cancelled;
        }
        if (in_array(GroupStatus::PendingPayment, $active, true)) {
            return self::PendingPayment;
        }

        $allFinished = true;
        $allLeft = true;
        $anyLeft = false;
        foreach ($active as $group) {
            $allFinished = $allFinished && $group->isFinished();
            $allLeft = $allLeft && $group->hasLeftTheMaker();
            $anyLeft = $anyLeft || $group->hasLeftTheMaker();
        }

        return match (true) {
            $allFinished => self::Completed,
            $allLeft => self::Shipped,
            $anyLeft => self::PartiallyShipped,
            default => self::Processing,
        };
    }
}
