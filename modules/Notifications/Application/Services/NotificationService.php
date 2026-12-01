<?php

namespace Modules\Notifications\Application\Services;

use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\DB;
use Modules\Identity\Application\Contracts\MakerDirectory;
use Modules\Notifications\Application\Notifications\PlatformNotification;
use Modules\Notifications\Domain\NotificationType;
use Modules\Notifications\Infrastructure\Persistence\NotificationPreference;

/** Sends platform notifications and manages a user's inbox and preferences. */
final class NotificationService
{
    public function __construct(private readonly MakerDirectory $makers) {}

    /**
     * @param  string|list<string>  $userUuids  duplicates and nulls are ignored
     * @param  array<string, string|int|float|null>  $params
     */
    public function send(string|array $userUuids, NotificationType $type, array $params = [], ?string $path = null): void
    {
        $uuids = array_values(array_unique(array_filter((array) $userUuids)));
        if ($uuids === []) {
            return;
        }

        $choices = $type->isMandatory() ? collect() : NotificationPreference::query()
            ->whereIn('user_uuid', $uuids)->where('type', $type->value)->get()
            ->groupBy('user_uuid');

        User::query()->whereIn('uuid', $uuids)->get()->each(function (User $user) use ($type, $params, $path, $choices) {
            if ($user->isBlocked()) {
                return;
            }
            $mine = $choices->get($user->uuid, collect())->pluck('enabled', 'channel');
            $channels = array_values(array_filter(
                NotificationType::channels(),
                fn (string $c) => $type->isMandatory() || ($mine[$c] ?? $type->enabledByDefault($c)),
            ));
            if ($channels !== []) {
                $user->notify(new PlatformNotification($type, $params, $path, $channels));
            }
        });
    }

    /** @param  string|list<string>  $makerProfileUuids */
    public function sendToMakers(string|array $makerProfileUuids, NotificationType $type, array $params = [], ?string $path = null): void
    {
        $summaries = $this->makers->summaries(array_values(array_unique((array) $makerProfileUuids)));
        $this->send(array_values(array_map(fn ($m) => $m->userUuid, $summaries)), $type, $params, $path);
    }

    public function inbox(User $user, bool $unreadOnly = false, int $perPage = 20): LengthAwarePaginator
    {
        $query = $unreadOnly ? $user->unreadNotifications() : $user->notifications();

        return $query->paginate($perPage);
    }

    public function unreadCount(User $user): int
    {
        return $user->unreadNotifications()->count();
    }

    public function markRead(User $user, string $id): ?DatabaseNotification
    {
        /** @var DatabaseNotification|null $n */
        $n = $user->notifications()->whereKey($id)->first();
        $n?->markAsRead();

        return $n;
    }

    public function markAllRead(User $user): int
    {
        return $user->unreadNotifications()->update(['read_at' => now()]);
    }

    /**
     * Every type with its channels: mandatory types are always on; optional ones show the user's choice.
     *
     * @return list<array{type: string, mandatory: bool, channels: array<string, bool>}>
     */
    public function preferences(User $user): array
    {
        $saved = NotificationPreference::query()->where('user_uuid', $user->uuid)->get()
            ->mapWithKeys(fn (NotificationPreference $p) => ["{$p->type}.{$p->channel}" => $p->enabled]);

        return array_map(fn (NotificationType $type) => [
            'type' => $type->value,
            'mandatory' => $type->isMandatory(),
            'channels' => collect(NotificationType::channels())->mapWithKeys(fn (string $c) => [
                $c => $type->isMandatory() || ($saved["{$type->value}.{$c}"] ?? $type->enabledByDefault($c)),
            ])->all(),
        ], NotificationType::cases());
    }

    /**
     * Save choices for optional types; mandatory ones are silently ignored.
     *
     * @param  array<string, array<string, bool>>  $choices  type → channel → enabled
     */
    public function updatePreferences(User $user, array $choices): void
    {
        DB::transaction(function () use ($user, $choices) {
            foreach ($choices as $typeValue => $channels) {
                $type = NotificationType::tryFrom((string) $typeValue);
                if (! $type || $type->isMandatory()) {
                    continue;
                }
                foreach ($channels as $channel => $enabled) {
                    if (! in_array($channel, NotificationType::channels(), true)) {
                        continue;
                    }
                    $where = ['user_uuid' => $user->uuid, 'type' => $type->value, 'channel' => $channel];
                    if ((bool) $enabled === $type->enabledByDefault($channel)) {
                        NotificationPreference::query()->where($where)->delete();
                    } else {
                        NotificationPreference::query()->updateOrInsert($where, ['enabled' => (bool) $enabled, 'updated_at' => now(), 'created_at' => now()]);
                    }
                }
            }
        });
    }
}
