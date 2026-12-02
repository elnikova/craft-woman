<?php

use App\Models\User;
use Modules\Education\Infrastructure\Persistence\Course;
use Modules\Identity\Domain\MakerStatus;
use Modules\Identity\Infrastructure\Persistence\MakerProfile;
use Modules\Workshops\Infrastructure\Persistence\Workshop;

uses()->group('favorites');

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->maker = MakerProfile::factory()->approved()->create();
    $this->course = Course::factory()->published()->create(['maker_profile_uuid' => $this->maker->uuid]);
    $this->workshop = Workshop::factory()->published()->create(['maker_profile_uuid' => $this->maker->uuid]);
});

dataset('kinds', [
    'courses' => ['courses', fn () => test()->course],
    'workshops' => ['workshops', fn () => test()->workshop],
]);

test('saving is idempotent, listed newest first and removable', function (string $kind, Closure $item) {
    $first = $item();
    $second = $kind === 'courses'
        ? Course::factory()->published()->create(['maker_profile_uuid' => $this->maker->uuid])
        : Workshop::factory()->published()->create(['maker_profile_uuid' => $this->maker->uuid]);

    $this->putJson("/api/v1/me/favorites/{$kind}/{$first->uuid}")->assertUnauthorized();

    $this->actingAs($this->user);
    $this->putJson("/api/v1/me/favorites/{$kind}/{$first->uuid}")->assertNoContent();
    $this->travel(1)->seconds();
    $this->putJson("/api/v1/me/favorites/{$kind}/{$second->uuid}")->assertNoContent();
    $this->putJson("/api/v1/me/favorites/{$kind}/{$second->uuid}")->assertNoContent();

    $this->getJson("/api/v1/me/favorites/{$kind}/ids")->assertExactJson(['data' => [$second->uuid, $first->uuid]]);
    $this->getJson("/api/v1/me/favorites/{$kind}")->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.0.uuid', $second->uuid);

    $this->deleteJson("/api/v1/me/favorites/{$kind}/{$second->uuid}")->assertNoContent();
    $this->deleteJson("/api/v1/me/favorites/{$kind}/{$second->uuid}")->assertNoContent();
    $this->getJson("/api/v1/me/favorites/{$kind}/ids")->assertExactJson(['data' => [$first->uuid]]);

    // Product favorites are a separate list
    $this->getJson('/api/v1/me/favorites/ids')->assertExactJson(['data' => []]);
})->with('kinds');

test('drafts cannot be saved; suspended makers drop out of the list', function (string $kind, Closure $item) {
    $draft = $kind === 'courses'
        ? Course::factory()->create(['maker_profile_uuid' => $this->maker->uuid])
        : Workshop::factory()->create(['maker_profile_uuid' => $this->maker->uuid]);

    $this->actingAs($this->user);
    $this->putJson("/api/v1/me/favorites/{$kind}/{$draft->uuid}")->assertNotFound();
    $this->putJson("/api/v1/me/favorites/{$kind}/{$item()->uuid}")->assertNoContent();

    $this->maker->forceFill(['status' => MakerStatus::Suspended])->save();
    $this->getJson("/api/v1/me/favorites/{$kind}")->assertJsonCount(0, 'data');
    // The record stays, so it comes back when the maker does
    $this->getJson("/api/v1/me/favorites/{$kind}/ids")->assertJsonCount(1, 'data');
})->with('kinds');
