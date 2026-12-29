<?php

namespace Database\Factories;

use App\Models\StorefrontVisit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StorefrontVisit>
 */
class StorefrontVisitFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'visited_on' => now()->toDateString(),
            'visitor_hash' => hash('sha256', fake()->uuid()),
            'path' => '/',
            'source' => 'Direct',
            'views' => 1,
            'last_seen_at' => now()->subHours(2),
        ];
    }
}
