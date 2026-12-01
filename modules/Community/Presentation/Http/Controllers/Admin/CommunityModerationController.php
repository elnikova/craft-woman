<?php

namespace Modules\Community\Presentation\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Community\Application\Services\EngagementService;
use Modules\Community\Application\Services\PostService;
use Modules\Community\Infrastructure\Persistence\Post;
use Modules\Community\Infrastructure\Persistence\PostComment;
use Modules\Community\Presentation\Http\Resources\CommunityPresenter;

/** Administrators hide posts and comments that break the rules (§35). */
class CommunityModerationController extends Controller
{
    public function __construct(
        private readonly PostService $posts,
        private readonly EngagementService $engagement,
        private readonly CommunityPresenter $presenter,
    ) {}

    public function posts(Request $request): JsonResponse
    {
        $page = $this->posts->forAdmin($request->string('status')->value() ?: null);

        return response()->json([
            'data' => $this->presenter->posts($page->items(), $request->user(), moderation: true),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    public function comments(Request $request): JsonResponse
    {
        $page = $this->engagement->commentsForAdmin($request->string('status')->value() ?: null);

        return response()->json([
            'data' => $this->presenter->comments($page->items(), $request->user(), moderation: true),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    public function hidePost(Request $request, Post $post): JsonResponse
    {
        $post = $this->posts->hide($post, $this->reason($request));

        return response()->json(['data' => $this->presenter->post($post, $request->user(), moderation: true)]);
    }

    public function restorePost(Request $request, Post $post): JsonResponse
    {
        return response()->json(['data' => $this->presenter->post($this->posts->restore($post), $request->user(), moderation: true)]);
    }

    public function hideComment(Request $request, PostComment $comment): JsonResponse
    {
        $comment = $this->engagement->hideComment($comment, $this->reason($request));

        return response()->json(['data' => $this->presenter->comments([$comment->load('author:uuid,name')], $request->user(), moderation: true)->first()]);
    }

    public function restoreComment(Request $request, PostComment $comment): JsonResponse
    {
        $comment = $this->engagement->restoreComment($comment);

        return response()->json(['data' => $this->presenter->comments([$comment->load('author:uuid,name')], $request->user(), moderation: true)->first()]);
    }

    private function reason(Request $request): string
    {
        return $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']])['reason'];
    }
}
