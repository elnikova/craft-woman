<?php

namespace Modules\Reviews\Presentation\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Reviews\Application\Contracts\ReviewTarget;
use Modules\Reviews\Application\Services\ReviewService;
use Modules\Reviews\Domain\Rating;
use Modules\Reviews\Domain\ReviewTargetType;
use Modules\Reviews\Infrastructure\Persistence\Review;
use Modules\Reviews\Presentation\Http\Resources\ReviewPresenter;

/** Reviews of one product, course or workshop; the customer's own review. */
class ReviewController extends Controller
{
    public function __construct(
        private readonly ReviewService $reviews,
        private readonly ReviewPresenter $presenter,
    ) {}

    /** GET /reviews?type=product&uuid=… — public; signed-in users also learn whether they may review */
    public function index(Request $request): JsonResponse
    {
        $target = $this->resolveTarget($request);
        $page = $this->reviews->forTarget($target, (int) min(50, max(1, $request->integer('per_page', 10))));
        $user = $request->user('sanctum');
        $mine = $user ? $this->reviews->mine($user, $target) : null;

        return response()->json([
            'data' => collect($page->items())->map(fn (Review $r) => $this->presenter->review($r, $user))->values(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'total' => $page->total(),
                'summary' => $this->reviews->summary($target),
                'mine' => $mine ? $this->presenter->review($mine->load('author:uuid,name'), $user) : null,
                'can_review' => $user !== null && $mine === null && $this->reviews->canReview($user, $target),
            ],
        ]);
    }

    /** POST /reviews — create or replace the signed-in customer's review */
    public function store(Request $request): JsonResponse
    {
        $target = $this->resolveTarget($request);
        $data = $request->validate([
            'rating' => ['required', 'integer', 'between:'.Rating::MIN.','.Rating::MAX],
            'body' => ['nullable', 'string', 'max:2000'],
        ]);
        $review = $this->reviews->save($request->user(), $target, (int) $data['rating'], $data['body'] ?? null);

        return response()->json(['data' => $this->presenter->review($review->load('author:uuid,name'), $request->user())], $review->wasRecentlyCreated ? 201 : 200);
    }

    public function destroy(Request $request, Review $review): JsonResponse
    {
        abort_unless($review->user_uuid === $request->user()->uuid, 404);
        $this->reviews->delete($review);

        return response()->json(null, 204);
    }

    private function resolveTarget(Request $request): ReviewTarget
    {
        $data = $request->validate([
            'type' => ['required', Rule::enum(ReviewTargetType::class)],
            'uuid' => ['required', 'uuid'],
        ]);
        $target = $this->reviews->target(ReviewTargetType::from($data['type']), $data['uuid']);
        abort_if($target === null, 404);

        return $target;
    }
}
