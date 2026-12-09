<?php

namespace Database\Factories;

use App\Models\Subject;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class TopicFactory extends Factory
{
    public function definition(): array
    {
        $name = ucfirst(fake()->unique()->words(2, true)).' '.fake()->unique()->numberBetween(1, 99999);

        return ['subject_id' => Subject::factory(), 'name' => $name, 'slug' => Str::slug($name)];
    }
}
