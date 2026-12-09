<?php

namespace Database\Seeders;

use App\Models\EntryTest;
use App\Models\Question;
use App\Models\Subject;
use App\Models\Topic;
use Database\Seeders\Generators\ParametricQuestions;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * ORIGINAL seed MCQs written for Raynuc Learning (data/questions/*.json) plus
 * template-generated numerical questions with computed answers. All flagged
 * is_sample = true so the admin can tell them apart from curated content.
 */
class QuestionSeeder extends Seeder
{
    public function run(): void
    {
        $subjects = Subject::query()->get()->keyBy('name');
        $topics = Topic::query()->get()->groupBy('subject_id');
        $files = [
            'physics' => 'Physics', 'chemistry' => 'Chemistry', 'biology' => 'Biology', 'mathematics' => 'Mathematics',
            'english' => 'English', 'iq' => 'IQ / Analytical', 'computer' => 'Computer Basics',
        ];

        $items = [];
        foreach ($files as $file => $subject) {
            foreach (json_decode(file_get_contents(database_path("seeders/data/questions/{$file}.json")), true) as $q) {
                $items[] = $q + ['subject' => $subject, 'source' => 'original-seed'];
            }
        }
        foreach ((new ParametricQuestions)->generate() as $q) {
            $items[] = $q + ['source' => 'original-generated'];
        }

        // Which entry tests include each subject (for exam mapping).
        $testsBySubject = [];
        foreach (EntryTest::query()->with('sections')->get() as $test) {
            foreach ($test->sections as $s) {
                if ($s->subject_id) {
                    $testsBySubject[$s->subject_id][] = $test->id;
                }
            }
        }

        $existing = Question::query()->pluck('stem')->flip();
        $keys = ['A', 'B', 'C', 'D', 'E'];

        DB::transaction(function () use ($items, $subjects, $topics, $testsBySubject, $existing, $keys) {
            foreach ($items as $q) {
                if (isset($existing[$q['stem']])) {
                    continue;
                }
                $subject = $subjects[$q['subject']] ?? null;
                if (! $subject) {
                    continue;
                }
                $topic = ($topics[$subject->id] ?? collect())->firstWhere('name', $q['topic'])
                    ?? Topic::query()->create(['subject_id' => $subject->id, 'name' => $q['topic'], 'slug' => Str::slug($subject->slug.' '.$q['topic'])]);

                $question = Question::query()->create([
                    'subject_id' => $subject->id,
                    'topic_id' => $topic->id,
                    'stem' => $q['stem'],
                    'options' => array_map(fn ($text, $i) => ['key' => $keys[$i], 'text' => $text], $q['options'], array_keys($q['options'])),
                    'correct_option' => $keys[$q['answer']],
                    'explanation' => $q['explanation'],
                    'difficulty' => $q['difficulty'],
                    'tags' => $q['tags'] ?? [],
                    'has_latex' => str_contains($q['stem'].$q['explanation'].implode('', $q['options']), '$'),
                    'status' => 'published',
                    'is_sample' => true,
                    'source' => $q['source'],
                ]);
                $question->entryTests()->sync(array_unique($testsBySubject[$subject->id] ?? []));
            }
        });
    }
}
