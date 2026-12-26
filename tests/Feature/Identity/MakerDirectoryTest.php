<?php

use App\Enums\Role;
use App\Models\User;
use Modules\Identity\Infrastructure\Persistence\MakerProfile;
use Modules\Marketplace\Infrastructure\Persistence\Category;
use Modules\Marketplace\Infrastructure\Persistence\Product;
use Modules\Marketplace\Infrastructure\Persistence\Tag;

function directoryNames(string $query = ''): array
{
    return collect(test()->getJson('/api/v1/makers'.($query ? "?{$query}" : ''))->assertOk()->json('data'))->pluck('display_name')->sort()->values()->all();
}

/** No random texts: faker's bio, story or city could contain the searched letters */
function craftMaker(string $name, array $attributes = []): MakerProfile
{
    return MakerProfile::factory()->approved()->create(['display_name' => $name, 'bio' => null, 'story' => null, 'city' => null, 'translations' => null, ...$attributes]);
}

test('search covers the name, bio, story, city and English translation', function () {
    craftMaker('Глиняна хата', ['bio' => 'Димлена кераміка']);
    craftMaker('Вовна', ['story' => 'Почала вʼязати у Карпатах']);
    craftMaker('Шкіряна справа', ['city' => 'Чернівці']);
    craftMaker('Свічкарня', ['translations' => ['en' => ['bio' => 'Beeswax candles']]]);

    expect(directoryNames('q=кераміка'))->toBe(['Глиняна хата'])
        ->and(directoryNames('q=КАРПАТ'))->toBe(['Вовна'])
        ->and(directoryNames('q=чернівці'))->toBe(['Шкіряна справа'])
        ->and(directoryNames('q=beeswax'))->toBe(['Свічкарня']);
});

test('search finds makers by the tags and categories of their published work', function () {
    $potter = craftMaker('Марко');
    $other = craftMaker('Оксана');
    $category = Category::create(['name' => 'Кераміка', 'slug' => 'keramika']);

    $mug = Product::factory()->published()->create(['maker_profile_uuid' => $potter->uuid]);
    $mug->tags()->attach(Tag::create(['name' => 'глечик', 'slug' => 'hlechyk']));
    $mug->categories()->attach($category);
    // A draft doesn't reveal what a maker makes
    $draft = Product::factory()->create(['maker_profile_uuid' => $other->uuid]);
    $draft->tags()->attach(Tag::create(['name' => 'глечики', 'slug' => 'hlechyky']));

    expect(directoryNames('q=глечик'))->toBe(['Марко'])
        ->and(directoryNames('q=керам'))->toBe(['Марко'])
        ->and(directoryNames('craft=keramika'))->toBe(['Марко']);
});

test('filters by country and city, case-insensitively', function () {
    craftMaker('Львівʼянка', ['country_code' => 'UA', 'city' => 'Львів']);
    craftMaker('Киянин', ['country_code' => 'UA', 'city' => 'Київ']);
    craftMaker('Варшавʼянка', ['country_code' => 'PL', 'city' => 'Варшава']);

    expect(directoryNames('country=ua'))->toBe(['Киянин', 'Львівʼянка'])
        ->and(directoryNames('country=UA&city=львів'))->toBe(['Львівʼянка'])
        ->and(directoryNames('country=PL&city=Львів'))->toBe([]);
});

test('lists filter options over public makers only', function () {
    craftMaker('А', ['country_code' => 'UA', 'city' => 'Львів']);
    craftMaker('Б', ['country_code' => 'UA', 'city' => 'Львів']);
    craftMaker('В', ['country_code' => 'PL', 'city' => 'Варшава']);
    MakerProfile::factory()->pendingReview()->create(['country_code' => 'DE', 'city' => 'Берлін']);
    $wood = Category::create(['name' => 'Дерево', 'slug' => 'derevo']);
    $spoons = Category::create(['name' => 'Ложки', 'slug' => 'lozhky', 'parent_uuid' => $wood->uuid]);
    $maker = MakerProfile::query()->where('display_name', 'В')->first();
    Product::factory()->published()->create(['maker_profile_uuid' => $maker->uuid])->categories()->attach($spoons);

    $this->getJson('/api/v1/makers?country=PL')
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        // Options don't shrink with the filters, so the visitor can switch
        ->assertJsonPath('meta.filters.countries', [['code' => 'UA', 'count' => 2], ['code' => 'PL', 'count' => 1]])
        ->assertJsonPath('meta.filters.cities', [
            ['name' => 'Варшава', 'country_code' => 'PL', 'count' => 1],
            ['name' => 'Львів', 'country_code' => 'UA', 'count' => 2],
        ])
        // Subcategories roll up to their top-level craft
        ->assertJsonPath('meta.filters.crafts', [['slug' => 'derevo', 'name' => 'Дерево', 'count' => 1]]);
});

test('sorts by rating and by name', function () {
    craftMaker('Б', ['rating_avg' => 4.2, 'rating_count' => 3]);
    craftMaker('А');
    craftMaker('В', ['rating_avg' => 4.9, 'rating_count' => 1]);

    $names = fn (string $sort) => collect($this->getJson("/api/v1/makers?sort={$sort}")->json('data'))->pluck('display_name')->all();

    expect($names('rating'))->toBe(['В', 'Б', 'А'])
        ->and($names('name'))->toBe(['А', 'Б', 'В']);
    $this->getJson('/api/v1/makers?sort=price')->assertUnprocessable();
});

test('search matches the words of translations, not the JSON keys around them', function () {
    craftMaker('Свічкарня', ['translations' => ['en' => ['bio' => 'Beeswax candles', 'story' => 'Since 2019']]]);

    expect(directoryNames('q=bio'))->toBe([])
        ->and(directoryNames('q=en'))->toBe([])
        ->and(directoryNames('q=story'))->toBe([])
        ->and(directoryNames('q=candles'))->toBe(['Свічкарня']);
});

test('percent and underscore in a search are literal characters', function () {
    craftMaker('Знижка 50% на все');
    craftMaker('Майстерня');

    expect(directoryNames('q='.urlencode('50%')))->toBe(['Знижка 50% на все'])
        ->and(directoryNames('q=_'))->toBe([])
        ->and(directoryNames('q='.urlencode('%')))->toBe(['Знижка 50% на все'])
        ->and(directoryNames('city='.urlencode('%')))->toBe([]);
});

test('pages never repeat or skip makers with the same approval date', function () {
    $at = now()->subDay();
    foreach (range(1, 7) as $i) {
        craftMaker("Майстер {$i}", ['approved_at' => $at]);
    }

    $first = $this->getJson('/api/v1/makers?per_page=3&page=1')->assertJsonPath('meta.filters.countries.0.count', 7);
    $pages = collect([$first, ...collect([2, 3])->map(fn ($p) => $this->getJson("/api/v1/makers?per_page=3&page={$p}")->assertJsonMissingPath('meta.filters'))])
        ->flatMap(fn ($r) => collect($r->json('data'))->pluck('uuid'));

    expect($pages)->toHaveCount(7)->and($pages->unique())->toHaveCount(7);
});

test('administrators see profile owners without a query per maker', function () {
    craftMaker('А');
    craftMaker('Б');

    // Strict models (AppServiceProvider) turn a lazy load into an exception here
    $this->actingAs(User::factory()->create(['role' => Role::Admin]))
        ->getJson('/api/v1/makers')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonStructure(['data' => [['owner' => ['uuid', 'name', 'email']]]]);
});
