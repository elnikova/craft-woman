<?php

use App\Models\User;
use Modules\Community\Infrastructure\Persistence\Post;
use Modules\Identity\Infrastructure\Persistence\MakerProfile;

test('password guessing is stopped after five tries for one e-mail', function () {
    $user = User::factory()->create(['email' => 'ira@example.com']);

    foreach (range(1, 5) as $i) {
        $this->postJson('/api/v1/login', ['email' => 'IRA@example.com', 'password' => "wrong-{$i}"])->assertStatus(422);
    }
    $this->postJson('/api/v1/login', ['email' => 'ira@example.com', 'password' => 'password'], ['Accept-Language' => 'uk'])
        ->assertStatus(429)
        ->assertHeader('Retry-After')
        ->assertJsonPath('message', fn (string $m) => str_starts_with($m, 'Забагато спроб входу.'));

    // Another account from the same address still works
    User::factory()->create(['email' => 'olha@example.com']);
    $this->postJson('/api/v1/login', ['email' => 'olha@example.com', 'password' => 'password'])->assertOk();
});

test('comments are limited per user', function () {
    $maker = MakerProfile::factory()->approved()->create();
    $post = Post::query()->create(['maker_profile_uuid' => $maker->uuid, 'body' => 'Привіт']);
    $this->actingAs(User::factory()->create());

    foreach (range(1, 20) as $i) {
        $this->postJson("/api/v1/posts/{$post->uuid}/comments", ['body' => "коментар {$i}"])->assertCreated();
    }
    $this->postJson("/api/v1/posts/{$post->uuid}/comments", ['body' => 'ще один'], ['Accept-Language' => 'en'])
        ->assertStatus(429)
        ->assertJsonPath('message', fn (string $m) => str_starts_with($m, 'Too many actions in a row.'));
});
