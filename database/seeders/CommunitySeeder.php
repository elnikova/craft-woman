<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Modules\Community\Infrastructure\Persistence\MakerFollow;
use Modules\Community\Infrastructure\Persistence\Post;
use Modules\Community\Infrastructure\Persistence\PostComment;
use Modules\Community\Infrastructure\Persistence\PostLike;
use Modules\Identity\Infrastructure\Persistence\MakerProfile;
use Modules\Marketplace\Infrastructure\Persistence\Product;
use Modules\Reviews\Application\Services\ReviewService;
use Modules\Reviews\Domain\ReviewTargetType;
use Modules\Reviews\Infrastructure\Persistence\Review;

/**
 * Demo community and reviews: a buyer (olena@craftwoman.local / password) who follows two makers,
 * a few posts with likes and comments, and reviews on some products.
 * Written straight to the tables, so no notifications are sent while seeding.
 */
class CommunitySeeder extends Seeder
{
    public function run(ReviewService $reviews): void
    {
        $buyer = User::query()->firstOrCreate(['email' => 'olena@craftwoman.local'], [
            'name' => 'Олена Савчук',
            'password' => Hash::make('password'),
            'role' => Role::Buyer,
            'email_verified_at' => now(),
        ]);
        $friend = User::query()->firstOrCreate(['email' => 'nadia@craftwoman.local'], [
            'name' => 'Надія Гриценко',
            'password' => Hash::make('password'),
            'role' => Role::Buyer,
            'email_verified_at' => now(),
        ]);

        $maker = fn (string $email) => MakerProfile::query()->whereHas('user', fn ($q) => $q->where('email', $email))->first();
        $posts = [
            ['oksana@craftwoman.local', 3, "Нова пряжа з Карпат прийшла — пробую на ній візерунок «ялинка».\n\nПокажу, що вийде, вже наступного тижня."],
            ['marko@craftwoman.local', 2, 'Перший випал серії чашок у димленій техніці. Кожна виходить трохи іншого відтінку — це і є найцікавіше.'],
            ['iryna@craftwoman.local', 1, 'Готую схеми до весняного майстер-класу: маки, волошки й колоски. Хто вже вишивав гладдю — буде просто.'],
            ['luka@craftwoman.local', 0, 'Ремінь на замовлення: рослинне дублення, ручний шов сідельним стібком, латунна пряжка.'],
        ];

        foreach ($posts as [$email, $daysAgo, $body]) {
            $profile = $maker($email);
            if (! $profile || Post::query()->where('maker_profile_uuid', $profile->uuid)->exists()) {
                continue;
            }
            $product = Product::query()->where('maker_profile_uuid', $profile->uuid)->where('status', 'published')->first();
            $post = Post::query()->create([
                'maker_profile_uuid' => $profile->uuid,
                'body' => $body,
                'product_uuid' => $product?->uuid,
            ]);
            $post->forceFill(['created_at' => now()->subDays($daysAgo)->subHours(3), 'updated_at' => now()->subDays($daysAgo)])->save();

            foreach ([$buyer, $friend] as $i => $user) {
                if ($i <= $daysAgo % 2) {
                    PostLike::query()->insertOrIgnore(['post_uuid' => $post->uuid, 'user_uuid' => $user->uuid, 'created_at' => now()]);
                }
            }
            if ($daysAgo >= 2) {
                PostComment::query()->create(['post_uuid' => $post->uuid, 'user_uuid' => $buyer->uuid, 'body' => 'Дуже гарно! А на замовлення можна?']);
                PostComment::query()->create(['post_uuid' => $post->uuid, 'user_uuid' => $profile->user_uuid, 'body' => 'Дякую! Так, напишіть, домовимось про розмір.']);
            }
            $post->forceFill([
                'likes_count' => $post->likes()->count(),
                'comments_count' => $post->comments()->count(),
            ])->saveQuietly();
        }

        foreach (['oksana@craftwoman.local', 'iryna@craftwoman.local'] as $email) {
            if ($profile = $maker($email)) {
                MakerFollow::query()->insertOrIgnore(['maker_profile_uuid' => $profile->uuid, 'user_uuid' => $buyer->uuid, 'created_at' => now()]);
            }
        }

        // Reviews on the first published product of each maker
        $texts = [
            [5, 'Тепла й легка, ношу щодня. Упакували дбайливо.', 'Дякую за теплий відгук!'],
            [4, 'Гарна річ, але доставка йшла довше, ніж я думала.', null],
        ];
        foreach (['oksana@craftwoman.local', 'marko@craftwoman.local', 'luka@craftwoman.local'] as $n => $email) {
            $profile = $maker($email);
            $product = $profile ? Product::query()->where('maker_profile_uuid', $profile->uuid)->where('status', 'published')->first() : null;
            if (! $product) {
                continue;
            }
            foreach ([$buyer, $friend] as $i => $user) {
                [$rating, $body, $reply] = $texts[($i + $n) % 2];
                $review = Review::query()->firstOrCreate(
                    ['user_uuid' => $user->uuid, 'target_type' => ReviewTargetType::Product, 'target_uuid' => $product->uuid],
                    ['maker_profile_uuid' => $profile->uuid, 'rating' => $rating, 'body' => $body, 'reply' => $reply, 'replied_at' => $reply ? now() : null],
                );
                $reviews->refreshRatings($review);
            }
        }
    }
}
