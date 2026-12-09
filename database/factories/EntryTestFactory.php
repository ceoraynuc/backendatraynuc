<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class EntryTestFactory extends Factory
{
    public function definition(): array
    {
        $short = strtoupper(fake()->unique()->lexify('???')).' Test';

        return [
            'name' => $short.' (Engineering)', 'short_name' => $short, 'slug' => Str::slug($short),
            'university' => fake()->company().' University', 'duration_minutes' => 60, 'total_mcqs' => 10,
            'marks_per_correct' => 1, 'negative_marking' => 0, 'confidence' => 'medium',
        ];
    }
}
