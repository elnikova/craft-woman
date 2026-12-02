<?php

namespace Modules\Notifications\Presentation\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Notifications\Application\Services\NotificationService;

/** Which optional notifications the user wants, per channel (/me/notification-preferences). */
class NotificationPreferenceController extends Controller
{
    public function __construct(private readonly NotificationService $notifications) {}

    public function show(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->notifications->preferences($request->user())]);
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'preferences' => ['required', 'array'],
            'preferences.*' => ['array'],
            'preferences.*.*' => ['boolean'],
        ]);
        $this->notifications->updatePreferences($request->user(), $data['preferences']);

        return $this->show($request);
    }
}
