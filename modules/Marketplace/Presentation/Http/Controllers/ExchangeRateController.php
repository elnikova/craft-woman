<?php

namespace Modules\Marketplace\Presentation\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Modules\Marketplace\Application\Services\ExchangeRateService;

class ExchangeRateController extends Controller
{
    /**
     * Rates change once a day, so browsers may keep them for an hour. "No rates yet" is not cached:
     * the switcher appears as soon as `rates:update` has run.
     */
    public function __invoke(ExchangeRateService $rates): JsonResponse
    {
        $current = $rates->current();

        return response()->json(['data' => $current])
            ->header('Cache-Control', $current === null ? 'no-store' : 'public, max-age=3600');
    }
}
