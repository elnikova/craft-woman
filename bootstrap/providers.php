<?php

use App\Providers\AppServiceProvider;
use Modules\Community\Infrastructure\Providers\CommunityServiceProvider;
use Modules\Education\Infrastructure\Providers\EducationServiceProvider;
use Modules\Identity\Infrastructure\Providers\IdentityServiceProvider;
use Modules\Marketplace\Infrastructure\Providers\MarketplaceServiceProvider;
use Modules\Notifications\Infrastructure\Providers\NotificationsServiceProvider;
use Modules\Orders\Infrastructure\Providers\OrdersServiceProvider;
use Modules\Reviews\Infrastructure\Providers\ReviewsServiceProvider;
use Modules\Workshops\Infrastructure\Providers\WorkshopsServiceProvider;

return [
    AppServiceProvider::class,
    IdentityServiceProvider::class,
    MarketplaceServiceProvider::class,
    EducationServiceProvider::class,
    WorkshopsServiceProvider::class,
    OrdersServiceProvider::class,
    ReviewsServiceProvider::class,
    CommunityServiceProvider::class,
    NotificationsServiceProvider::class,
];
