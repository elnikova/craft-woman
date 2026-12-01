<?php

namespace Modules\Reviews\Presentation\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Reviews\Application\Services\ReviewService;
use Modules\Reviews\Infrastructure\Persistence\Review;
use Modules\Reviews\Presentation\Http\Resources\ReviewPresenter;

/** Administrators hide reviews that break the rules (§30). */
class ReviewModerationController extends Controller
{
    public function __construct(
        private readonly ReviewService $reviews,
        private readonly ReviewPresenter $presenter,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $page = $this->reviews->forAdmin($request->string('status')->value() ?: null);

        return response()->json([
            'data' => $this->presenter->withTargets($page->items(), moderation: true),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    public function hide(Request $request, Review $review): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']]);

        return $this->one($this->reviews->hide($review, $data['reason']));
    }

    public function restore(Review $review): JsonResponse
    {
        return $this->one($this->reviews->restore($review));
    }

    private function one(Review $review): JsonResponse
    {
        return response()->json(['data' => $this->presenter->withTargets([$review->load('author:uuid,name')], moderation: true)->first()]);
    }
}
