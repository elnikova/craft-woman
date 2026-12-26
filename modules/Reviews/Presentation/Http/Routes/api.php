<?php

use Illuminate\Support\Facades\Route;
use Modules\Reviews\Presentation\Http\Controllers\Admin\ReviewModerationController;
use Modules\Reviews\Presentation\Http\Controllers\Maker\MakerReviewController;
use Modules\Reviews\Presentation\Http\Controllers\ReviewController;

// Prefix /api/v1 and the `api` middleware group are applied by ReviewsServiceProvider.

Route::get('/reviews', [ReviewController::class, 'index'])->name('reviews.index');

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/reviews', [ReviewController::class, 'store'])->middleware('throttle:social')->name('reviews.store');
    Route::delete('/reviews/{review}', [ReviewController::class, 'destroy'])->name('reviews.destroy');

    Route::prefix('me/maker-reviews')->name('me.maker-reviews.')->group(function () {
        Route::get('/', [MakerReviewController::class, 'index'])->name('index');
        Route::put('/{review}/reply', [MakerReviewController::class, 'reply'])->middleware('throttle:social')->name('reply');
        Route::delete('/{review}/reply', [MakerReviewController::class, 'deleteReply'])->name('reply.destroy');
    });

    Route::middleware('can:moderate-content')->prefix('admin/reviews')->name('admin.reviews.')->group(function () {
        Route::get('/', [ReviewModerationController::class, 'index'])->name('index');
        Route::post('/{review}/hide', [ReviewModerationController::class, 'hide'])->name('hide');
        Route::post('/{review}/restore', [ReviewModerationController::class, 'restore'])->name('restore');
    });
});
