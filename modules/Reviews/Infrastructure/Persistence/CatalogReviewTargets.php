<?php

namespace Modules\Reviews\Infrastructure\Persistence;

use Modules\Education\Application\Contracts\CourseCatalog;
use Modules\Marketplace\Application\Contracts\ProductCatalog;
use Modules\Orders\Application\Contracts\PurchaseHistory;
use Modules\Reviews\Application\Contracts\ReviewTarget;
use Modules\Reviews\Application\Contracts\ReviewTargets;
use Modules\Reviews\Domain\ReviewTargetType;
use Modules\Workshops\Application\Contracts\WorkshopCatalog;

final class CatalogReviewTargets implements ReviewTargets
{
    public function __construct(
        private readonly ProductCatalog $products,
        private readonly CourseCatalog $courses,
        private readonly WorkshopCatalog $workshops,
        private readonly PurchaseHistory $purchases,
    ) {}

    public function find(ReviewTargetType $type, string $uuid): ?ReviewTarget
    {
        return $this->many([[$type, $uuid]])["{$type->value}:{$uuid}"] ?? null;
    }

    public function many(array $refs): array
    {
        $byType = [];
        foreach ($refs as [$type, $uuid]) {
            $byType[$type->value][] = $uuid;
        }

        $out = [];
        if ($uuids = $byType['product'] ?? []) {
            foreach ($this->products->lines(array_map(fn ($u) => [$u, null], array_values(array_unique($uuids)))) as $l) {
                $out["product:{$l->productUuid}"] = new ReviewTarget(ReviewTargetType::Product, $l->productUuid, $l->makerUuid, $l->productName, $l->slug, $l->imageUrl);
            }
        }
        if ($uuids = $byType['course'] ?? []) {
            foreach ($this->courses->lines(array_values(array_unique($uuids))) as $l) {
                $out["course:{$l->courseUuid}"] = new ReviewTarget(ReviewTargetType::Course, $l->courseUuid, $l->makerUuid, $l->name, $l->slug, $l->imageUrl);
            }
        }
        if ($uuids = $byType['workshop'] ?? []) {
            foreach ($this->workshops->lines(array_values(array_unique($uuids))) as $l) {
                $out["workshop:{$l->workshopUuid}"] = new ReviewTarget(ReviewTargetType::Workshop, $l->workshopUuid, $l->makerUuid, $l->name, $l->slug, $l->imageUrl);
            }
        }

        return $out;
    }

    public function isEligible(string $userUuid, ReviewTarget $target): bool
    {
        return match ($target->type) {
            ReviewTargetType::Product => $this->purchases->hasReceivedProduct($userUuid, $target->uuid),
            ReviewTargetType::Course => $this->courses->isEnrolled($userUuid, $target->uuid),
            ReviewTargetType::Workshop => $this->workshops->hasAttended($userUuid, $target->uuid),
        };
    }
}
