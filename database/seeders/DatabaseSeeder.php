<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // Seed default admin user
        $this->call(AdminUserSeeder::class);

        // Marketplace categories
        $this->call(CategorySeeder::class);

        // Exchange rates for approximate prices in the visitor's currency
        $this->call(ExchangeRateSeeder::class);

        // Demo makers (approved + one pending review)
        $this->call(MakerSeeder::class);

        // Demo products for the approved makers
        $this->call(ProductSeeder::class);
        $this->call(CourseSeeder::class);
        $this->call(WorkshopSeeder::class);

        // Demo posts, follows and reviews (olena@craftwoman.local / password)
        $this->call(CommunitySeeder::class);

        // Create test users
        User::factory(10)->create();
    }
}
