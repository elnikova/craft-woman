<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Modules\Identity\Application\DTOs\MakerProfileData;
use Modules\Identity\Application\Services\MakerProfileService;

/** Demo makers for local development: five approved (one abroad, for the location filter) and one waiting for review. */
class MakerSeeder extends Seeder
{
    public function run(MakerProfileService $makers): void
    {
        $demo = [
            ['Оксана Ткачук', 'oksana@craftwoman.local', 'Львів', 'Пледи й светри з карпатської вовни, вʼязані вручну.', true],
            ['Марко Зайченко', 'marko@craftwoman.local', 'Опішня', 'Димлена кераміка: чашки, тарілки, глечики.', true],
            ['Ірина Бойко', 'iryna@craftwoman.local', 'Полтава', 'Вишивка гладдю й хрестиком, схеми та майстер-класи.', true],
            ['Лука Мельник', 'luka@craftwoman.local', 'Київ', 'Гаманці та ремені з рослинного дублення, ручний шов.', true],
            ['Софія Коваль', 'sofia@craftwoman.local', 'Одеса', 'Свічки з соєвого воску та бджолиного.', false],
            ['Олена Гуменюк', 'olena@craftwoman.local', 'Варшава', 'Писанки й розпис по дереву за поліськими мотивами.', true, 'PL'],
        ];

        $englishBio = [
            'oksana@craftwoman.local' => 'Blankets and sweaters from Carpathian wool, knitted by hand.',
            'marko@craftwoman.local' => 'Smoked ceramics: mugs, plates and jugs.',
            'iryna@craftwoman.local' => 'Satin-stitch and cross-stitch embroidery, patterns and workshops.',
            'luka@craftwoman.local' => 'Vegetable-tanned wallets and belts, stitched by hand.',
            'olena@craftwoman.local' => 'Pysanky and wood painting with Polissia motifs.',
        ];

        foreach ($demo as $row) {
            [$name, $email, $city, $bio, $approve] = $row;
            $country = $row[5] ?? 'UA';
            if (User::where('email', $email)->exists()) {
                continue;
            }

            $user = User::create([
                'name' => $name,
                'email' => $email,
                'email_verified_at' => now(),
                'password' => Hash::make('password'),
                'role' => Role::Master,
            ]);

            $profile = $makers->createDraft($user, new MakerProfileData(
                displayName: $name,
                bio: $bio,
                countryCode: $country,
                city: $city,
                codEnabled: $email !== 'luka@craftwoman.local', // one maker takes prepayment only
                deliveryCurrency: 'EUR',
                deliveryDomesticMinor: 400,
                deliveryInternationalMinor: $email === 'iryna@craftwoman.local' ? null : 1500,
                translations: isset($englishBio[$email]) ? ['en' => ['bio' => $englishBio[$email]]] : null,
            ));
            $makers->submitForReview($profile);

            if ($approve) {
                $makers->approve($profile);
            }
        }
    }
}
