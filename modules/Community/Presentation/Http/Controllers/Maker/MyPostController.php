<?php

namespace Modules\Community\Presentation\Http\Controllers\Maker;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Community\Application\Services\FollowService;
use Modules\Community\Application\Services\PostService;
use Modules\Community\Infrastructure\Persistence\Post;
use Modules\Community\Infrastructure\Persistence\PostImage;
use Modules\Community\Presentation\Http\Resources\CommunityPresenter;
use Modules\Identity\Application\Contracts\MakerSummary;

/** The signed-in Maker's posts (/me/posts). */
class MyPostController extends Controller
{
    // Public so the OpenAPI generator (Scramble) can read the rules
    public const IMAGE_RULES = ['image', 'mimes:jpg,jpeg,png,webp', 'max:8192'];

    public function __construct(
        private readonly PostService $posts,
        private readonly FollowService $follows,
        private readonly CommunityPresenter $presenter,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $maker = $this->posts->makerOf($request->user());
        $page = $this->posts->forMaker($maker->uuid);

        return response()->json([
            'data' => $this->presenter->posts($page->items(), $request->user()),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'total' => $page->total(),
                'followers_count' => $this->follows->followersCount($maker->uuid),
                'max_images' => PostService::MAX_IMAGES,
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $maker = $this->posts->makerOf($request->user());
        $data = $request->validate([
            ...$this->rules(),
            'body' => ['required', 'string', 'min:2', 'max:5000'],
            'images' => ['sometimes', 'array', 'max:'.PostService::MAX_IMAGES],
            'images.*' => self::IMAGE_RULES,
        ]);
        $post = $this->posts->create($maker, $data, $request->file('images', []));

        return response()->json(['data' => $this->presenter->post($post, $request->user())], 201);
    }

    public function update(Request $request, Post $post): JsonResponse
    {
        $maker = $this->own($request, $post);
        $data = $request->validate([...$this->rules(), 'body' => ['sometimes', 'string', 'min:2', 'max:5000']]);

        return response()->json(['data' => $this->presenter->post($this->posts->update($post, $maker, $data), $request->user())]);
    }

    public function destroy(Request $request, Post $post): JsonResponse
    {
        $this->own($request, $post);
        $this->posts->delete($post);

        return response()->json(null, 204);
    }

    public function storeImage(Request $request, Post $post): JsonResponse
    {
        $this->own($request, $post);
        $request->validate(['image' => ['required', ...self::IMAGE_RULES]]);

        return response()->json(['data' => $this->presenter->post($this->posts->addImage($post, $request->file('image')), $request->user())]);
    }

    public function destroyImage(Request $request, Post $post, PostImage $postImage): JsonResponse
    {
        $this->own($request, $post);

        return response()->json(['data' => $this->presenter->post($this->posts->deleteImage($post, $postImage), $request->user())]);
    }

    /** @return array<string, list<string>> */
    private function rules(): array
    {
        return [
            'link_url' => ['sometimes', 'nullable', 'url:http,https', 'max:500'],
            'product_uuid' => ['sometimes', 'nullable', 'uuid'],
        ];
    }

    private function own(Request $request, Post $post): MakerSummary
    {
        $maker = $this->posts->makerOf($request->user());
        abort_unless($post->maker_profile_uuid === $maker->uuid, 404);

        return $maker;
    }
}
