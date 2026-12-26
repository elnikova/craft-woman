<?php

namespace Modules\Education\Presentation\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Modules\Education\Application\Services\CourseFavoriteService;
use Modules\Education\Infrastructure\Persistence\Course;
use Modules\Education\Presentation\Http\Resources\CoursePresenter;

/** The signed-in user's saved courses (/me/favorites/courses). */
class CourseFavoriteController extends Controller
{
    public function __construct(
        private readonly CourseFavoriteService $favorites,
        private readonly CoursePresenter $presenter,
    ) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json($this->presenter->page($this->favorites->saved($request->user())->paginate(24)));
    }

    public function ids(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->favorites->ids($request->user())]);
    }

    public function store(Request $request, Course $course): Response
    {
        $this->favorites->add($request->user(), $course->uuid);

        return response()->noContent();
    }

    public function destroy(Request $request, Course $course): Response
    {
        $this->favorites->remove($request->user(), $course->uuid);

        return response()->noContent();
    }
}
