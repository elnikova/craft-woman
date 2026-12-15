<?php

namespace Modules\Marketplace\Presentation\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Modules\Marketplace\Application\Services\ExchangeRateService;

class ExchangeRateController extends Controller
{
    /** Rates change once a day, so browsers may keep them for an hour. */
    public function __invoke(ExchangeRateService $rates): JsonResponse
    {
        return response()->json(['data' => $rates->current()])->header('Cache-Control', 'public, max-age=3600');
    }
}
