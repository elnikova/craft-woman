<?php

namespace Modules\Reviews\Domain;

/**
 * Rating aggregation (decision 56.6): the plain average of every published review, each review
 * weighing the same whether it is about a product, a course or a workshop; rounded half up to one decimal.
 */
final class Rating
{
    public const MIN = 1;

    public const MAX = 5;

    public static function average(int $sum, int $count): ?float
    {
        return $count > 0 ? round($sum / $count, 1, PHP_ROUND_HALF_UP) : null;
    }
}
