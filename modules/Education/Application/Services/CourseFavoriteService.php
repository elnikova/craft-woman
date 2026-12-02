<?php

namespace Modules\Education\Application\Services;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Modules\Education\Infrastructure\Persistence\Course;
use Modules\Education\Infrastructure\Persistence\CourseFavorite;
use Modules\Identity\Application\Contracts\MakerDirectory;

/** Saved courses, the same rules as favorite products. */
final class CourseFavoriteService
{
    public function __construct(private readonly MakerDirectory $makers) {}

    /** Idempotent. Only courses visible to the public can be saved. */
    public function add(User $user, string $courseUuid): void
    {
        abort_unless($this->visible()->whereKey($courseUuid)->exists(), 404);

        CourseFavorite::query()->insertOrIgnore(['user_uuid' => $user->uuid, 'course_uuid' => $courseUuid, 'created_at' => now()]);
    }

    public function remove(User $user, string $courseUuid): void
    {
        CourseFavorite::query()->where('user_uuid', $user->uuid)->where('course_uuid', $courseUuid)->delete();
    }

    /** @return list<string> */
    public function ids(User $user): array
    {
        return CourseFavorite::query()->where('user_uuid', $user->uuid)->latest('created_at')->pluck('course_uuid')->all();
    }

    /**
     * Saved courses still on sale, newest saved first. Unpublished ones keep the record and come back if republished.
     *
     * @return Builder<Course>
     */
    public function saved(User $user): Builder
    {
        return $this->visible()
            ->join('course_favorites', 'course_favorites.course_uuid', '=', 'courses.uuid')
            ->where('course_favorites.user_uuid', $user->uuid)
            ->orderByDesc('course_favorites.created_at')
            ->select('courses.*')
            ->with('categories');
    }

    /** @return Builder<Course> */
    private function visible(): Builder
    {
        return Course::query()->published()->whereIn('courses.maker_profile_uuid', $this->makers->approvedMakerUuidsQuery());
    }
}
