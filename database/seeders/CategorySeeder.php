<?php

namespace Database\Seeders;

use App\Models\Category;
use Illuminate\Database\Seeder;

class CategorySeeder extends Seeder
{
    /**
     * Seed the master categories.
     */
    public function run(): void
    {
        $categoryNames = ['Kredivo', 'Shopee', 'Jenius', 'Tunaiku', 'BRI', 'FIF', 'BSI'];

        foreach ($categoryNames as $categoryName) {
            Category::firstOrCreate(['name' => $categoryName]);
        }
    }
}
