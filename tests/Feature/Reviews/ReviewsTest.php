<?php

use App\Enums\Role;
use App\Models\User;
use Illuminate\Testing\TestResponse;
use Modules\Education\Infrastructure\Persistence\Course;
use Modules\Identity\Infrastructure\Persistence\MakerProfile;
use Modules\Marketplace\Infrastructure\Persistence\Product;
use Modules\Orders\Infrastructure\Persistence\OrderGroup;
use Modules\Workshops\Infrastructure\Persistence\Workshop;

uses()->group('reviews');

beforeEach(function () {
    $this->maker = MakerProfile::factory()->approved()->create(['country_code' => 'UA', 'display_name' => 'Глиняна хата']);
    $this->maker->forceFill(['delivery_domestic_minor' => 400])->save();
    $this->buyer = User::factory()->create(['role' => Role::Buyer, 'name' => 'Ірина']);
    $this->cup = Product::factory()->published()->create(['maker_profile_uuid' => $this->maker->uuid]);
});

/** Buy, pay and (for physical goods) receive one item */
function receive(object $test, User $buyer, array $cartItem, MakerProfile $maker): void
{
    signIn($test, $buyer)->postJson('/api/v1/cart/items', $cartItem)->assertCreated();
    $number = $test->postJson('/api/v1/checkout', ['payment_method' => 'online', 'delivery' => address()])->assertCreated()->json('data.order_number');
    $test->postJson("/api/v1/me/orders/{$number}/test-payment")->assertOk();

    $group = OrderGroup::query()->whereHas('order', fn ($q) => $q->where('order_number', $number))->firstOrFail();
    if ($group->status->value === 'awaiting_shipment') {
        signIn($test, $maker->user)->postJson("/api/v1/me/sales/{$group->uuid}/ship")->assertOk();
        $test->postJson("/api/v1/me/sales/{$group->uuid}/deliver")->assertOk();
    }
}

function reviewsOf(object $test, string $type, string $uuid): TestResponse
{
    return $test->getJson("/api/v1/reviews?type={$type}&uuid={$uuid}");
}

test('only a customer who received the product may review it', function () {
    $review = ['type' => 'product', 'uuid' => $this->cup->uuid, 'rating' => 5, 'body' => 'Тримає тепло, глазур рівна'];

    $this->postJson('/api/v1/reviews', $review)->assertUnauthorized();
    signIn($this, $this->buyer)->postJson('/api/v1/reviews', $review, ['Accept-Language' => 'uk'])
        ->assertStatus(409)->assertJsonPath('message', 'Відгук можна залишити після того, як товар доставлено.');
    reviewsOf($this, 'product', $this->cup->uuid)->assertJsonPath('meta.can_review', false);

    // Paid but not delivered yet: still no
    signIn($this, $this->buyer)->postJson('/api/v1/cart/items', ['product_uuid' => $this->cup->uuid])->assertCreated();
    $number = $this->postJson('/api/v1/checkout', ['payment_method' => 'online', 'delivery' => address()])->json('data.order_number');
    $this->postJson("/api/v1/me/orders/{$number}/test-payment")->assertOk();
    $this->postJson('/api/v1/reviews', $review)->assertStatus(409);

    $group = OrderGroup::query()->firstOrFail();
    signIn($this, $this->maker->user)->postJson("/api/v1/me/sales/{$group->uuid}/ship")->assertOk();
    $this->postJson("/api/v1/me/sales/{$group->uuid}/deliver")->assertOk();

    signIn($this, $this->buyer);
    reviewsOf($this, 'product', $this->cup->uuid)->assertJsonPath('meta.can_review', true);
    $this->postJson('/api/v1/reviews', $review)->assertCreated()->assertJsonPath('data.author.name', 'Ірина')->assertJsonPath('data.is_mine', true);

    // The maker is told; the rating is stored on the product and the maker
    expect($this->maker->user->notifications()->where('type', 'review_new')->count())->toBe(1);
    $this->getJson("/api/v1/products/{$this->cup->slug}")->assertJsonPath('data.rating', ['average' => 5, 'count' => 1]);
    $this->getJson("/api/v1/makers/{$this->maker->slug}")->assertJsonPath('data.rating', ['average' => 5, 'count' => 1]);
});

test('one review per customer per target: posting again edits it', function () {
    receive($this, $this->buyer, ['product_uuid' => $this->cup->uuid], $this->maker);
    signIn($this, $this->buyer)->postJson('/api/v1/reviews', ['type' => 'product', 'uuid' => $this->cup->uuid, 'rating' => 5])->assertCreated();

    // Buying again doesn't give a second review
    receive($this, $this->buyer, ['product_uuid' => $this->cup->uuid], $this->maker);
    signIn($this, $this->buyer)->postJson('/api/v1/reviews', ['type' => 'product', 'uuid' => $this->cup->uuid, 'rating' => 3, 'body' => 'Друга партія з тріщинкою'])
        ->assertOk()->assertJsonPath('data.rating', 3)->assertJsonPath('data.edited_at', fn ($v) => $v !== null);

    reviewsOf($this, 'product', $this->cup->uuid)
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('meta.summary.count', 1)
        ->assertJsonPath('meta.summary.average', 3)
        ->assertJsonPath('meta.can_review', false)
        ->assertJsonPath('meta.mine.rating', 3);
    // Only the first version notified the maker
    expect($this->maker->user->notifications()->where('type', 'review_new')->count())->toBe(1);

    $uuid = reviewsOf($this, 'product', $this->cup->uuid)->json('meta.mine.uuid');
    signIn($this, User::factory()->create())->deleteJson("/api/v1/reviews/{$uuid}")->assertNotFound();
    signIn($this, $this->buyer)->deleteJson("/api/v1/reviews/{$uuid}")->assertNoContent();
    $this->getJson("/api/v1/products/{$this->cup->slug}")->assertJsonPath('data.rating', ['average' => null, 'count' => 0]);
});

test('the maker rating is the plain average of all reviews, rounded to one decimal', function () {
    $course = Course::factory()->published()->create(['maker_profile_uuid' => $this->maker->uuid]);
    $pattern = Product::factory()->digital()->published()->create(['maker_profile_uuid' => $this->maker->uuid]);

    // 5 and 4 on the cup, 4 on the pattern, 4 on the course → (5+4+4+4)/4 = 4.25 → 4.3
    $ratings = [[$this->cup, 5], [$this->cup, 4], [$pattern, 4], [$course, 4]];
    foreach ($ratings as [$target, $stars]) {
        $user = User::factory()->create();
        $isCourse = $target instanceof Course;
        receive($this, $user, $isCourse ? ['course_uuid' => $target->uuid] : ['product_uuid' => $target->uuid], $this->maker);
        signIn($this, $user)->postJson('/api/v1/reviews', ['type' => $isCourse ? 'course' : 'product', 'uuid' => $target->uuid, 'rating' => $stars])->assertCreated();
    }

    $this->getJson("/api/v1/products/{$this->cup->slug}")->assertJsonPath('data.rating', ['average' => 4.5, 'count' => 2]);
    $this->getJson("/api/v1/courses/{$course->slug}")->assertJsonPath('data.rating', ['average' => 4, 'count' => 1]);
    $this->getJson("/api/v1/makers/{$this->maker->slug}")->assertJsonPath('data.rating', ['average' => 4.3, 'count' => 4]);
    reviewsOf($this, 'product', $this->cup->uuid)->assertJsonPath('meta.summary.distribution', ['5' => 1, '4' => 1, '3' => 0, '2' => 0, '1' => 0]);

    // Catalog can sort by rating
    $this->getJson('/api/v1/products?sort=rating')->assertOk()->assertJsonPath('data.0.uuid', $this->cup->uuid);
});

test('a workshop can be reviewed once it has started; makers cannot review their own work', function () {
    $w = Workshop::factory()->published()->create(['maker_profile_uuid' => $this->maker->uuid]);
    receive($this, $this->buyer, ['workshop_uuid' => $w->uuid], $this->maker);

    signIn($this, $this->buyer)->postJson('/api/v1/reviews', ['type' => 'workshop', 'uuid' => $w->uuid, 'rating' => 5])->assertStatus(409);
    $w->sessions()->update(['starts_at' => now()->subHour(), 'ends_at' => now()->addHour()]);
    $this->postJson('/api/v1/reviews', ['type' => 'workshop', 'uuid' => $w->uuid, 'rating' => 5])->assertCreated();

    signIn($this, $this->maker->user)->postJson('/api/v1/reviews', ['type' => 'workshop', 'uuid' => $w->uuid, 'rating' => 5], ['Accept-Language' => 'uk'])
        ->assertStatus(409)->assertJsonPath('message', 'Майстриня не може оцінювати власні товари, курси й майстер-класи.');
});

test('the maker answers a review once; the author is told', function () {
    receive($this, $this->buyer, ['product_uuid' => $this->cup->uuid], $this->maker);
    $uuid = signIn($this, $this->buyer)->postJson('/api/v1/reviews', ['type' => 'product', 'uuid' => $this->cup->uuid, 'rating' => 4, 'body' => 'Гарна, але важка'])->json('data.uuid');

    signIn($this, User::factory()->create())->putJson("/api/v1/me/maker-reviews/{$uuid}/reply", ['reply' => 'Дякую!'])->assertNotFound();

    signIn($this, $this->maker->user)->getJson('/api/v1/me/maker-reviews?unanswered=1')
        ->assertJsonCount(1, 'data')->assertJsonPath('data.0.target.name', $this->cup->translate('name'));
    $this->putJson("/api/v1/me/maker-reviews/{$uuid}/reply", ['reply' => 'Дякую! Це товста кераміка, вона довше тримає тепло.'])
        ->assertOk()->assertJsonPath('data.reply', 'Дякую! Це товста кераміка, вона довше тримає тепло.');
    $this->putJson("/api/v1/me/maker-reviews/{$uuid}/reply", ['reply' => 'Дякую за відгук!'])->assertOk();
    $this->getJson('/api/v1/me/maker-reviews?unanswered=1')->assertJsonCount(0, 'data');

    $replies = $this->buyer->notifications()->where('type', 'review_reply')->get();
    expect($replies)->toHaveCount(1)
        ->and($replies->first()->data['path'])->toBe("/products/{$this->cup->slug}#reviews");
});

test('an administrator hides a review; it stops counting and the author sees why', function () {
    receive($this, $this->buyer, ['product_uuid' => $this->cup->uuid], $this->maker);
    $uuid = signIn($this, $this->buyer)->postJson('/api/v1/reviews', ['type' => 'product', 'uuid' => $this->cup->uuid, 'rating' => 1, 'body' => 'реклама іншого магазину'])->json('data.uuid');

    signIn($this, $this->buyer)->postJson("/api/v1/admin/reviews/{$uuid}/hide", ['reason' => 'Реклама'])->assertForbidden();
    signIn($this, User::factory()->create(['role' => Role::Admin]))->postJson("/api/v1/admin/reviews/{$uuid}/hide", ['reason' => 'Реклама стороннього магазину'])
        ->assertOk()->assertJsonPath('data.hidden.reason', 'Реклама стороннього магазину');
    $this->getJson('/api/v1/admin/reviews?status=hidden')->assertJsonCount(1, 'data');

    $this->getJson("/api/v1/products/{$this->cup->slug}")->assertJsonPath('data.rating.count', 0);
    signIn($this, $this->buyer);
    reviewsOf($this, 'product', $this->cup->uuid)->assertJsonCount(0, 'data')->assertJsonPath('meta.mine.hidden.reason', 'Реклама стороннього магазину');
    $this->postJson('/api/v1/reviews', ['type' => 'product', 'uuid' => $this->cup->uuid, 'rating' => 5])->assertStatus(409);
});
