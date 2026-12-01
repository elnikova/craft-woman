<?php

namespace Modules\Community\Presentation\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Community\Application\Services\EngagementService;
use Modules\Community\Application\Services\PostService;
use Modules\Community\Infrastructure\Persistence\Post;
use Modules\Community\Infrastructure\Persistence\PostComment;
use Modules\Community\Presentation\Http\Resources\CommunityPresenter;
use Modules\Identity\Application\Contracts\MakerDirectory;

/** The public feed, a post, its comments and likes. */
class PostController extends Controller
{
    public function __construct(
        private readonly PostService $posts,
        private readonly EngagementService $engagement,
        private readonly CommunityPresenter $presenter,
        private readonly MakerDirectory $makers,
    ) {}

    /** GET /posts?feed=following&maker=slug */
    public function index(Request $request): JsonResponse
    {
        $viewer = $request->user('sanctum');
        $makerUuid = null;
        if ($slug = $request->string('maker')->value()) {
            $makerUuid = $this->makers->findBySlug($slug)?->uuid;
            abort_if($makerUuid === null, 404);
        }
        $following = $request->query('feed') === 'following';
        abort_if($following && ! $viewer, 401);

        $page = $this->posts->feed($viewer, $following, $makerUuid, (int) min(30, max(1, $request->integer('per_page', 10))));

        return response()->json([
            'data' => $this->presenter->posts($page->items(), $viewer),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    public function show(Request $request, Post $post): JsonResponse
    {
        $viewer = $request->user('sanctum');
        abort_unless($this->posts->isVisibleTo($post->load('images'), $viewer), 404);

        return response()->json(['data' => $this->presenter->post($post, $viewer)]);
    }

    public function comments(Request $request, Post $post): JsonResponse
    {
        $viewer = $request->user('sanctum');
        abort_unless($this->posts->isVisibleTo($post, $viewer), 404);
        $page = $this->engagement->comments($post);

        return response()->json([
            'data' => $this->presenter->comments($page->items(), $viewer),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    public function storeComment(Request $request, Post $post): JsonResponse
    {
        abort_unless($this->posts->isVisibleTo($post, $request->user()), 404);
        $data = $request->validate(['body' => ['required', 'string', 'min:1', 'max:2000']]);
        $comment = $this->engagement->comment($post, $request->user(), $data['body']);

        return response()->json(['data' => $this->presenter->comments([$comment], $request->user())->first()], 201);
    }

    public function destroyComment(Request $request, PostComment $comment): JsonResponse
    {
        abort_unless($this->engagement->canDelete($comment, $request->user()), 404);
        $this->engagement->deleteComment($comment);

        return response()->json(null, 204);
    }

    public function like(Request $request, Post $post): JsonResponse
    {
        abort_unless($this->posts->isVisibleTo($post, $request->user()), 404);
        $post = $this->engagement->like($post, $request->user());

        return response()->json(['data' => ['liked' => true, 'likes_count' => $post->likes_count]]);
    }

    public function unlike(Request $request, Post $post): JsonResponse
    {
        $post = $this->engagement->unlike($post, $request->user());

        return response()->json(['data' => ['liked' => false, 'likes_count' => $post->likes_count]]);
    }
}
