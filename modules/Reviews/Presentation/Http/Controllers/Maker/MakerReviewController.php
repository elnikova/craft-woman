<?php

namespace Modules\Reviews\Presentation\Http\Controllers\Maker;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Identity\Application\Contracts\MakerDirectory;
use Modules\Reviews\Application\Services\ReviewService;
use Modules\Reviews\Infrastructure\Persistence\Review;
use Modules\Reviews\Presentation\Http\Resources\ReviewPresenter;

/** Reviews of the signed-in Maker's listings and the Maker's answers (/me/maker-reviews). */
class MakerReviewController extends Controller
{
    public function __construct(
        private readonly ReviewService $reviews,
        private readonly ReviewPresenter $presenter,
        private readonly MakerDirectory $makers,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $maker = $this->makers->forUser($request->user()->uuid);
        abort_if($maker === null, 404);
        $page = $this->reviews->forMaker($maker->uuid, $request->boolean('unanswered'));

        return response()->json([
            'data' => $this->presenter->withTargets($page->items()),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    public function reply(Request $request, Review $review): JsonResponse
    {
        $this->authorizeOwn($request, $review);
        $data = $request->validate(['reply' => ['required', 'string', 'min:2', 'max:2000']]);

        return response()->json(['data' => $this->presenter->withTargets([$this->reviews->reply($review, $data['reply'])->load('author:uuid,name')])->first()]);
    }

    public function deleteReply(Request $request, Review $review): JsonResponse
    {
        $this->authorizeOwn($request, $review);

        return response()->json(['data' => $this->presenter->withTargets([$this->reviews->deleteReply($review)->load('author:uuid,name')])->first()]);
    }

    private function authorizeOwn(Request $request, Review $review): void
    {
        abort_unless($this->makers->forUser($request->user()->uuid)?->uuid === $review->maker_profile_uuid, 404);
    }
}
