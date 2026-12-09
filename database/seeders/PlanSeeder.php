<?php

namespace Database\Seeders;

use App\Models\Plan;
use Illuminate\Database\Seeder;

class PlanSeeder extends Seeder
{
    public function run(): void
    {
        Plan::query()->updateOrCreate(['slug' => 'free'], [
            'name' => 'Free',
            'description' => 'Start practising today: topic-wise MCQs, a daily adaptive test and Raynuc AI help.',
            'price' => 0,
            'duration_days' => 0,
            'is_default' => true,
            'sort_order' => 0,
            'limits' => [
                'daily_practice_questions' => 50,
                'daily_adaptive_tests' => 1,
                'daily_ai_requests' => 5,
                'mocks' => 'free_only',
                'library' => 'free_only',
                'events' => 'free_only',
            ],
            'features' => [
                '50 practice questions per day',
                '1 adaptive test per day',
                '5 Raynuc AI explanations per day',
                'Free university mocks',
                'Free notes and formula sheets',
                'Join free Prepathon and Mockathon events',
            ],
        ]);

        Plan::query()->updateOrCreate(['slug' => 'pro'], [
            'name' => 'Pro',
            'description' => 'Everything unlocked for serious entry-test preparation.',
            'price' => 399,
            'duration_days' => 30,
            'is_default' => false,
            'sort_order' => 1,
            'limits' => [
                'daily_practice_questions' => null,
                'daily_adaptive_tests' => null,
                'daily_ai_requests' => 60,
                'mocks' => 'all',
                'library' => 'all',
                'events' => 'all',
            ],
            'features' => [
                'Unlimited practice and adaptive tests',
                'All university mocks with percentile',
                'Full library: notes, slides, lectures, past papers, flashcards',
                '60 Raynuc AI requests per day',
                'Pro-only events',
                'Detailed analytics and "Study next" plan',
            ],
        ]);
    }
}
