<?php

use App\Enums\Role;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\Identity\Domain\MakerStatus;
use Modules\Identity\Infrastructure\Persistence\MakerProfile;
use Modules\Marketplace\Infrastructure\Persistence\Product;

uses()->group('community');

beforeEach(function () {
    Storage::fake('public');
    $this->maker = MakerProfile::factory()->approved()->create(['display_name' => 'Нитка й голка']);
    $this->reader = User::factory()->create(['role' => Role::Buyer, 'name' => 'Оля']);
});

function publish(object $test, MakerProfile $maker, array $data = []): string
{
    return signIn($test, $maker->user)->postJson('/api/v1/me/posts', array_merge(['body' => 'Нова серія рушників: льон і вишивка хрестиком.'], $data))
        ->assertCreated()->json('data.uuid');
}

// ---------- Posts ----------

test('an approved maker publishes a post with photos and one of her products', function () {
    $product = Product::factory()->published()->create(['maker_profile_uuid' => $this->maker->uuid]);
    $foreign = Product::factory()->published()->create();

    signIn($this, $this->maker->user)->postJson('/api/v1/me/posts', ['body' => 'Дивіться', 'product_uuid' => $foreign->uuid], ['Accept-Language' => 'uk'])
        ->assertStatus(409)->assertJsonPath('message', 'До допису можна додати лише власний товар.');

    $res = $this->post('/api/v1/me/posts', [
        'body' => 'Готуємо подарунки до свят',
        'link_url' => 'https://example.com/story',
        'product_uuid' => $product->uuid,
        'images' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.png')],
    ], ['Accept' => 'application/json'])->assertCreated()
        ->assertJsonCount(2, 'data.images')
        ->assertJsonPath('data.product.uuid', $product->uuid)
        ->assertJsonPath('data.maker.display_name', 'Нитка й голка')
        ->assertJsonPath('data.is_mine', true);
    $uuid = $res->json('data.uuid');

    $this->getJson('/api/v1/posts')->assertJsonCount(1, 'data')->assertJsonPath('data.0.uuid', $uuid);
    $this->getJson("/api/v1/posts?maker={$this->maker->slug}")->assertJsonCount(1, 'data');

    $this->putJson("/api/v1/me/posts/{$uuid}", ['body' => 'Готуємо подарунки до Миколая'])->assertOk()->assertJsonPath('data.edited_at', fn ($v) => $v !== null);
    $image = $res->json('data.images.0.uuid');
    $this->deleteJson("/api/v1/me/posts/{$uuid}/images/{$image}")->assertOk()->assertJsonCount(1, 'data.images');

    // Someone else's post is not editable
    $other = MakerProfile::factory()->approved()->create();
    signIn($this, $other->user)->putJson("/api/v1/me/posts/{$uuid}", ['body' => 'Зламано'])->assertNotFound();
    // Buyers can't post
    signIn($this, $this->reader)->postJson('/api/v1/me/posts', ['body' => 'Привіт'])->assertStatus(409);

    signIn($this, $this->maker->user)->deleteJson("/api/v1/me/posts/{$uuid}")->assertNoContent();
    $this->getJson('/api/v1/posts')->assertJsonCount(0, 'data');
});

test('posts of suspended makers disappear from the feed', function () {
    $uuid = publish($this, $this->maker);
    $this->maker->forceFill(['status' => MakerStatus::Suspended])->save();

    signIn($this, $this->reader)->getJson('/api/v1/posts')->assertJsonCount(0, 'data');
    $this->getJson("/api/v1/posts/{$uuid}")->assertNotFound();
});

// ---------- Likes and comments ----------

test('liking is idempotent and counted once per person', function () {
    $uuid = publish($this, $this->maker);

    signIn($this, $this->reader)->putJson("/api/v1/posts/{$uuid}/like")->assertJsonPath('data.likes_count', 1);
    $this->putJson("/api/v1/posts/{$uuid}/like")->assertJsonPath('data.likes_count', 1);
    $this->getJson('/api/v1/posts')->assertJsonPath('data.0.liked', true);

    signIn($this, User::factory()->create())->putJson("/api/v1/posts/{$uuid}/like")->assertJsonPath('data.likes_count', 2);
    $this->deleteJson("/api/v1/posts/{$uuid}/like")->assertJsonPath('data.likes_count', 1);
    $this->deleteJson("/api/v1/posts/{$uuid}/like")->assertJsonPath('data.likes_count', 1);

    $this->postJson('/api/v1/logout');
    app('auth')->forgetGuards();
    $this->putJson("/api/v1/posts/{$uuid}/like")->assertUnauthorized();
});

test('comments: the maker is told; authors and the post owner may delete them', function () {
    $uuid = publish($this, $this->maker);

    $comment = signIn($this, $this->reader)->postJson("/api/v1/posts/{$uuid}/comments", ['body' => 'А на замовлення можна?'])
        ->assertCreated()->assertJsonPath('data.author.name', 'Оля')->assertJsonPath('data.can_delete', true)->json('data.uuid');
    $notice = $this->maker->user->notifications()->where('type', 'post_comment')->firstOrFail();
    expect($notice->data['params'])->toMatchArray(['author' => 'Оля', 'excerpt' => 'А на замовлення можна?']);

    // The maker's own answer shows her studio name and doesn't notify herself
    signIn($this, $this->maker->user)->postJson("/api/v1/posts/{$uuid}/comments", ['body' => 'Так, напишіть мені'])
        ->assertJsonPath('data.author.name', 'Нитка й голка')->assertJsonPath('data.author.is_post_author', true);
    expect($this->maker->user->notifications()->where('type', 'post_comment')->count())->toBe(1);

    $this->getJson("/api/v1/posts/{$uuid}/comments")->assertJsonCount(2, 'data')->assertJsonPath('data.0.body', 'А на замовлення можна?');
    $this->getJson("/api/v1/posts/{$uuid}")->assertJsonPath('data.comments_count', 2);

    signIn($this, User::factory()->create())->deleteJson("/api/v1/comments/{$comment}")->assertNotFound();
    signIn($this, $this->maker->user)->deleteJson("/api/v1/comments/{$comment}")->assertNoContent();
    $this->getJson("/api/v1/posts/{$uuid}")->assertJsonPath('data.comments_count', 1);
});

// ---------- Following ----------

test('following: idempotent, notifies the maker, and the following feed shows only followed makers', function () {
    $other = MakerProfile::factory()->approved()->create();
    $mine = publish($this, $this->maker);
    publish($this, $other, ['body' => 'Пост іншої майстрині']);

    $this->getJson("/api/v1/makers/{$this->maker->slug}/follow")->assertJsonPath('data.followers_count', 0)->assertJsonPath('data.is_following', false);
    signIn($this, $this->reader)->putJson("/api/v1/makers/{$this->maker->slug}/follow")->assertJsonPath('data.is_following', true)->assertJsonPath('data.followers_count', 1);
    $this->putJson("/api/v1/makers/{$this->maker->slug}/follow")->assertJsonPath('data.followers_count', 1);
    expect($this->maker->user->notifications()->where('type', 'follower_new')->count())->toBe(1);

    $this->getJson('/api/v1/posts?feed=following')->assertJsonCount(1, 'data')->assertJsonPath('data.0.uuid', $mine);
    $this->getJson('/api/v1/me/following')->assertJsonCount(1, 'data')->assertJsonPath('data.0.slug', $this->maker->slug);

    // A new post reaches the follower
    publish($this, $this->maker, ['body' => 'Майстер-клас з вишивки в суботу']);
    expect($this->reader->notifications()->where('type', 'post_new')->count())->toBe(1);

    signIn($this, $this->maker->user)->putJson("/api/v1/makers/{$this->maker->slug}/follow", [], ['Accept-Language' => 'uk'])
        ->assertStatus(409)->assertJsonPath('message', 'Не можна підписатися на власний профіль.');
});

test('when a maker turns following off, existing followers stay and new ones are refused', function () {
    signIn($this, $this->reader)->putJson("/api/v1/makers/{$this->maker->slug}/follow")->assertOk();
    $this->maker->forceFill(['follow_enabled' => false])->save();

    $this->getJson("/api/v1/makers/{$this->maker->slug}/follow")->assertJsonPath('data.is_following', true)->assertJsonPath('data.follow_enabled', false);
    signIn($this, User::factory()->create())->putJson("/api/v1/makers/{$this->maker->slug}/follow")->assertStatus(409);

    // The existing follower still gets posts and may leave
    publish($this, $this->maker);
    expect($this->reader->notifications()->where('type', 'post_new')->count())->toBe(1);
    signIn($this, $this->reader)->deleteJson("/api/v1/makers/{$this->maker->slug}/follow")->assertJsonPath('data.followers_count', 0);
});

// ---------- Moderation ----------

test('an administrator hides posts and comments', function () {
    $uuid = publish($this, $this->maker);
    $comment = signIn($this, $this->reader)->postJson("/api/v1/posts/{$uuid}/comments", ['body' => 'спам спам'])->json('data.uuid');
    $admin = User::factory()->create(['role' => Role::Admin]);

    signIn($this, $this->reader)->getJson('/api/v1/admin/community/posts')->assertForbidden();
    signIn($this, $admin)->postJson("/api/v1/admin/community/comments/{$comment}/hide", ['reason' => 'Спам у коментарях'])->assertOk()->assertJsonPath('data.hidden.reason', 'Спам у коментарях');
    $this->getJson("/api/v1/posts/{$uuid}")->assertJsonPath('data.comments_count', 0);

    $this->postJson("/api/v1/admin/community/posts/{$uuid}/hide", ['reason' => 'Порушує правила'])->assertOk();
    $this->getJson('/api/v1/admin/community/posts?status=hidden')->assertJsonCount(1, 'data');

    signIn($this, $this->reader)->getJson('/api/v1/posts')->assertJsonCount(0, 'data');
    $this->getJson("/api/v1/posts/{$uuid}")->assertNotFound();
    $this->putJson("/api/v1/posts/{$uuid}/like")->assertNotFound();

    // The author still sees it, with the reason
    signIn($this, $this->maker->user)->getJson('/api/v1/me/posts')->assertJsonPath('data.0.hidden.reason', 'Порушує правила');

    signIn($this, $admin)->postJson("/api/v1/admin/community/posts/{$uuid}/restore")->assertOk();
    $this->getJson('/api/v1/posts')->assertJsonCount(1, 'data');
});
