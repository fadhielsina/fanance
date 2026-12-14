<?php

namespace Database\Factories;

use App\Models\Category;
use App\Models\Loan;
use App\Models\Service;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Loan>
 */
class LoanFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'category_id' => Category::factory(),
            'service_id' => Service::factory(),
            'tenor' => fake()->randomElement([3, 6, 12]),
            'start_date' => fake()->dateTimeBetween('now', '+1 month'),
            'amount' => fake()->numberBetween(1, 20) * 50_000,
        ];
    }
}
