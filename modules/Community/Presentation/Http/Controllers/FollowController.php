<?php

namespace Modules\Community\Presentation\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Community\Application\Services\FollowService;
use Modules\Community\Presentation\Http\Resources\CommunityPresenter;
use Modules\Identity\Application\Contracts\MakerDirectory;
use Modules\Identity\Application\Contracts\MakerSummary;

/** Following Makers. */
class FollowController extends Controller
{
    public function __construct(
        private readonly FollowService $follows,
        private readonly MakerDirectory $makers,
        private readonly CommunityPresenter $presenter,
    ) {}

    /** GET /makers/{slug}/follow — public counter plus the viewer's state */
    public function show(Request $request, string $slug): JsonResponse
    {
        return $this->state($this->maker($slug), $request);
    }

    public function store(Request $request, string $slug): JsonResponse
    {
        $maker = $this->maker($slug);
        $this->follows->follow($maker, $request->user());

        return $this->state($maker, $request);
    }

    public function destroy(Request $request, string $slug): JsonResponse
    {
        $maker = $this->maker($slug);
        $this->follows->unfollow($maker, $request->user());

        return $this->state($maker, $request);
    }

    /** GET /me/following */
    public function mine(Request $request): JsonResponse
    {
        $uuids = $this->follows->followedBy($request->user());
        $makers = $this->makers->summaries($uuids);

        return response()->json([
            'data' => collect($uuids)->map(fn ($u) => $makers[$u] ?? null)->filter(fn (?MakerSummary $m) => $m?->isApproved)
                ->map(fn (MakerSummary $m) => $this->presenter->maker($m))->values(),
        ]);
    }

    private function maker(string $slug): MakerSummary
    {
        $maker = $this->makers->findBySlug($slug);
        abort_unless($maker?->isApproved, 404);

        return $maker;
    }

    private function state(MakerSummary $maker, Request $request): JsonResponse
    {
        $viewer = $request->user('sanctum');

        return response()->json(['data' => [
            'followers_count' => $this->follows->followersCount($maker->uuid),
            'is_following' => $this->follows->isFollowing($maker->uuid, $viewer),
            'follow_enabled' => $maker->followEnabled,
            'is_own' => $viewer?->uuid === $maker->userUuid,
        ]]);
    }
}
