<?php

namespace Modules\Identity\Application\Contracts;

use Illuminate\Database\Query\Builder;

/**
 * What Makers make, as seen from their published work. Lets the Maker directory search by tags
 * and filter by craft without Identity reading Marketplace tables (module-architecture.md §2.5).
 * Implemented by Marketplace.
 */
interface MakerWorkIndex
{
    /** Subquery of Maker UUIDs with published products whose tags or categories match the term. */
    public function makerUuidsMatching(string $term): Builder;

    /** Subquery of Maker UUIDs with published products in the category or its subcategories. */
    public function makerUuidsInCategory(string $slug): Builder;

    /**
     * Top-level categories the given Makers work in, with how many of them do.
     *
     * @param  Builder  $makerUuids  subquery selecting the Makers' UUIDs
     * @return list<array{slug: string, name: string, count: int}>
     */
    public function crafts(Builder $makerUuids): array;
}
