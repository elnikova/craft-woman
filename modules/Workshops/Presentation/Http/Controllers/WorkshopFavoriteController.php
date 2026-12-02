<?php

namespace Modules\Workshops\Presentation\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Modules\Workshops\Application\Services\WorkshopFavoriteService;
use Modules\Workshops\Infrastructure\Persistence\Workshop;
use Modules\Workshops\Presentation\Http\Resources\WorkshopPresenter;

/** The signed-in user's saved workshops (/me/favorites/workshops). */
class WorkshopFavoriteController extends Controller
{
    public function __construct(
        private readonly WorkshopFavoriteService $favorites,
        private readonly WorkshopPresenter $presenter,
    ) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json($this->presenter->page($this->favorites->saved($request->user())->paginate(24)));
    }

    public function ids(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->favorites->ids($request->user())]);
    }

    public function store(Request $request, Workshop $workshop): Response
    {
        $this->favorites->add($request->user(), $workshop->uuid);

        return response()->noContent();
    }

    public function destroy(Request $request, Workshop $workshop): Response
    {
        $this->favorites->remove($request->user(), $workshop->uuid);

        return response()->noContent();
    }
}
