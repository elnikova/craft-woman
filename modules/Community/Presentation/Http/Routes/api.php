<?php

use Illuminate\Support\Facades\Route;
use Modules\Community\Presentation\Http\Controllers\Admin\CommunityModerationController;
use Modules\Community\Presentation\Http\Controllers\FollowController;
use Modules\Community\Presentation\Http\Controllers\Maker\MyPostController;
use Modules\Community\Presentation\Http\Controllers\PostController;

// Prefix /api/v1 and the `api` middleware group are applied by CommunityServiceProvider.

Route::get('/posts', [PostController::class, 'index'])->name('posts.index');
Route::get('/posts/{post}', [PostController::class, 'show'])->name('posts.show');
Route::get('/posts/{post}/comments', [PostController::class, 'comments'])->name('posts.comments.index');
Route::get('/makers/{slug}/follow', [FollowController::class, 'show'])->name('makers.follow.show');

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/posts/{post}/comments', [PostController::class, 'storeComment'])->middleware('throttle:social')->name('posts.comments.store');
    Route::delete('/comments/{comment}', [PostController::class, 'destroyComment'])->name('comments.destroy');
    Route::put('/posts/{post}/like', [PostController::class, 'like'])->middleware('throttle:reactions')->name('posts.like');
    Route::delete('/posts/{post}/like', [PostController::class, 'unlike'])->middleware('throttle:reactions')->name('posts.unlike');

    Route::put('/makers/{slug}/follow', [FollowController::class, 'store'])->middleware('throttle:social')->name('makers.follow.store');
    Route::delete('/makers/{slug}/follow', [FollowController::class, 'destroy'])->middleware('throttle:social')->name('makers.follow.destroy');
    Route::get('/me/following', [FollowController::class, 'mine'])->name('me.following');

    Route::prefix('me/posts')->name('me.posts.')->group(function () {
        Route::get('/', [MyPostController::class, 'index'])->name('index');
        Route::post('/', [MyPostController::class, 'store'])->middleware('throttle:social')->name('store');
        Route::put('/{post}', [MyPostController::class, 'update'])->middleware('throttle:social')->name('update');
        Route::delete('/{post}', [MyPostController::class, 'destroy'])->name('destroy');
        Route::post('/{post}/images', [MyPostController::class, 'storeImage'])->middleware('throttle:social')->name('images.store');
        Route::delete('/{post}/images/{postImage}', [MyPostController::class, 'destroyImage'])->name('images.destroy');
    });

    Route::middleware('can:moderate-content')->prefix('admin/community')->name('admin.community.')->group(function () {
        Route::get('/posts', [CommunityModerationController::class, 'posts'])->name('posts');
        Route::post('/posts/{post}/hide', [CommunityModerationController::class, 'hidePost'])->name('posts.hide');
        Route::post('/posts/{post}/restore', [CommunityModerationController::class, 'restorePost'])->name('posts.restore');
        Route::get('/comments', [CommunityModerationController::class, 'comments'])->name('comments');
        Route::post('/comments/{comment}/hide', [CommunityModerationController::class, 'hideComment'])->name('comments.hide');
        Route::post('/comments/{comment}/restore', [CommunityModerationController::class, 'restoreComment'])->name('comments.restore');
    });
});
