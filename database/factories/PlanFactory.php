<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

class PlanFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => 'Free', 'slug' => 'free', 'price' => 0, 'duration_days' => 0, 'is_default' => true,
            'limits' => ['daily_practice_questions' => 50, 'daily_adaptive_tests' => 1, 'daily_ai_requests' => 5,
                'mocks' => 'free_only', 'library' => 'free_only', 'events' => 'free_only'],
            'features' => ['Practice'],
        ];
    }

    public function pro(): static
    {
        return $this->state(fn () => [
            'name' => 'Pro', 'slug' => 'pro', 'price' => 399, 'duration_days' => 30, 'is_default' => false,
            'limits' => ['daily_practice_questions' => null, 'daily_adaptive_tests' => null, 'daily_ai_requests' => 60,
                'mocks' => 'all', 'library' => 'all', 'events' => 'all'],
        ]);
    }
}
