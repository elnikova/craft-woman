<?php

namespace Modules\Notifications\Presentation\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Modules\Notifications\Application\Services\NotificationService;

/** The signed-in user's notifications (/me/notifications). */
class NotificationController extends Controller
{
    public function __construct(private readonly NotificationService $notifications) {}

    public function index(Request $request): JsonResponse
    {
        $page = $this->notifications->inbox($request->user(), $request->boolean('unread'));

        return response()->json([
            'data' => collect($page->items())->map(fn (DatabaseNotification $n) => $this->present($n))->values(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'total' => $page->total(),
                'unread' => $this->notifications->unreadCount($request->user()),
            ],
        ]);
    }

    public function unreadCount(Request $request): JsonResponse
    {
        return response()->json(['data' => ['unread' => $this->notifications->unreadCount($request->user())]]);
    }

    public function read(Request $request, string $id): JsonResponse
    {
        $n = $this->notifications->markRead($request->user(), $id);
        abort_if($n === null, 404);

        return response()->json(['data' => $this->present($n)]);
    }

    public function readAll(Request $request): JsonResponse
    {
        $this->notifications->markAllRead($request->user());

        return response()->json(['data' => ['unread' => 0]]);
    }

    /** @return array<string, mixed> */
    private function present(DatabaseNotification $n): array
    {
        return [
            'id' => $n->id,
            'type' => $n->type,
            'params' => (object) ($n->data['params'] ?? []),
            'path' => $n->data['path'] ?? null,
            'read_at' => $n->read_at?->toIso8601String(),
            'created_at' => $n->created_at?->toIso8601String(),
        ];
    }
}
