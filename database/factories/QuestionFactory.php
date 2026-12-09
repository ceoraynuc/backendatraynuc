<?php

namespace Database\Factories;

use App\Models\Topic;
use Illuminate\Database\Eloquent\Factories\Factory;

class QuestionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'topic_id' => Topic::factory(),
            'subject_id' => fn (array $a) => Topic::query()->find($a['topic_id'])->subject_id,
            'stem' => fake()->unique()->sentence(10).'?',
            'options' => [
                ['key' => 'A', 'text' => 'Option one'],
                ['key' => 'B', 'text' => 'Option two'],
                ['key' => 'C', 'text' => 'Option three'],
                ['key' => 'D', 'text' => 'Option four'],
            ],
            'correct_option' => fake()->randomElement(['A', 'B', 'C', 'D']),
            'explanation' => 'Because of the rule.',
            'difficulty' => fake()->randomElement(['easy', 'medium', 'hard']),
            'tags' => [],
            'status' => 'published',
        ];
    }
}
