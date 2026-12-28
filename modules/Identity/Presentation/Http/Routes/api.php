<?php

use Illuminate\Support\Facades\Route;
use Modules\Identity\Infrastructure\Persistence\MakerProfile;
use Modules\Identity\Presentation\Http\Controllers\Admin\MakerReviewController;
use Modules\Identity\Presentation\Http\Controllers\Admin\UserController;
use Modules\Identity\Presentation\Http\Controllers\MakerController;
use Modules\Identity\Presentation\Http\Controllers\MyAccountController;
use Modules\Identity\Presentation\Http\Controllers\MyMakerProfileController;

// Prefix /api/v1 and the `api` middleware group are applied by IdentityServiceProvider.

Route::get('/makers', [MakerController::class, 'index'])->name('makers.index');
Route::get('/makers/{slug}', [MakerController::class, 'show'])->name('makers.show');

Route::middleware('auth:sanctum')->group(function () {
    Route::patch('/me/account', [MyAccountController::class, 'update'])->middleware('throttle:10,1')->name('me.account.update');
    Route::put('/me/password', [MyAccountController::class, 'password'])->middleware('throttle:6,1')->name('me.password.update');
    // The limit is in AccountService: changing the address sends the same e-mail
    Route::post('/me/email-verification', [MyAccountController::class, 'sendVerification'])->name('me.email-verification.send');

    Route::prefix('admin/users')->name('admin.users.')->middleware('can:manage-users')->group(function () {
        Route::get('/', [UserController::class, 'index'])->name('index');
        Route::post('/{user}/block', [UserController::class, 'block'])->name('block');
        Route::post('/{user}/unblock', [UserController::class, 'unblock'])->name('unblock');
        Route::patch('/{user}/role', [UserController::class, 'role'])->name('role');
    });

    Route::get('/me/maker-profile', [MyMakerProfileController::class, 'show'])->name('me.maker-profile.show');
    Route::put('/me/maker-profile', [MyMakerProfileController::class, 'upsert'])->name('me.maker-profile.upsert');
    Route::post('/me/maker-profile/submit', [MyMakerProfileController::class, 'submit'])->name('me.maker-profile.submit');

    Route::prefix('admin/makers')
        ->name('admin.makers.')
        ->middleware('can:review,'.MakerProfile::class)
        ->group(function () {
            Route::get('/', [MakerReviewController::class, 'index'])->name('index');
            Route::post('/{makerProfile}/approve', [MakerReviewController::class, 'approve'])->name('approve');
            Route::post('/{makerProfile}/reject', [MakerReviewController::class, 'reject'])->name('reject');
            Route::post('/{makerProfile}/suspend', [MakerReviewController::class, 'suspend'])->name('suspend');
            Route::post('/{makerProfile}/reinstate', [MakerReviewController::class, 'reinstate'])->name('reinstate');
        });
});
