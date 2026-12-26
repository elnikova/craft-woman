<?php

namespace Modules\Workshops\Application\Services;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Modules\Identity\Application\Contracts\MakerDirectory;
use Modules\Workshops\Infrastructure\Persistence\Workshop;
use Modules\Workshops\Infrastructure\Persistence\WorkshopFavorite;

/** Saved workshops, the same rules as favorite products. */
final class WorkshopFavoriteService
{
    public function __construct(private readonly MakerDirectory $makers) {}

    /** Idempotent. Only workshops visible to the public can be saved. */
    public function add(User $user, string $workshopUuid): void
    {
        abort_unless($this->visible()->whereKey($workshopUuid)->exists(), 404);

        WorkshopFavorite::query()->insertOrIgnore(['user_uuid' => $user->uuid, 'workshop_uuid' => $workshopUuid, 'created_at' => now()]);
    }

    public function remove(User $user, string $workshopUuid): void
    {
        WorkshopFavorite::query()->where('user_uuid', $user->uuid)->where('workshop_uuid', $workshopUuid)->delete();
    }

    /** @return list<string> */
    public function ids(User $user): array
    {
        return WorkshopFavorite::query()->where('user_uuid', $user->uuid)->latest('created_at')->pluck('workshop_uuid')->all();
    }

    /**
     * Saved workshops that are published, newest saved first; past ones stay so the visitor can find the maker again.
     *
     * @return Builder<Workshop>
     */
    public function saved(User $user): Builder
    {
        return $this->visible()
            ->join('workshop_favorites', 'workshop_favorites.workshop_uuid', '=', 'workshops.uuid')
            ->where('workshop_favorites.user_uuid', $user->uuid)
            ->orderByDesc('workshop_favorites.created_at')
            ->select('workshops.*')
            ->with('categories', 'sessions');
    }

    /** @return Builder<Workshop> */
    private function visible(): Builder
    {
        return Workshop::query()->published()->whereIn('workshops.maker_profile_uuid', $this->makers->approvedMakerUuidsQuery());
    }
}
