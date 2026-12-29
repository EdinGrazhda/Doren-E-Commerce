<?php

namespace Database\Factories;

use App\Models\CrawlerVisit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CrawlerVisit>
 */
class CrawlerVisitFactory extends Factory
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
            'crawler' => 'Google',
            'path' => '/',
            'hits' => 1,
            'last_seen_at' => now()->subHours(2),
        ];
    }
}
