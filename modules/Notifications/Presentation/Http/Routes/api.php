<?php

use Illuminate\Support\Facades\Route;
use Modules\Notifications\Presentation\Http\Controllers\NotificationController;
use Modules\Notifications\Presentation\Http\Controllers\NotificationPreferenceController;

// Prefix /api/v1 and the `api` middleware group are applied by NotificationsServiceProvider.

Route::middleware('auth:sanctum')->prefix('me')->name('me.')->group(function () {
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::get('/notifications/unread-count', [NotificationController::class, 'unreadCount'])->name('notifications.unread');
    Route::post('/notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
    Route::post('/notifications/{id}/read', [NotificationController::class, 'read'])->whereUuid('id')->name('notifications.read');

    Route::get('/notification-preferences', [NotificationPreferenceController::class, 'show'])->name('notification-preferences.show');
    Route::put('/notification-preferences', [NotificationPreferenceController::class, 'update'])->name('notification-preferences.update');
});
