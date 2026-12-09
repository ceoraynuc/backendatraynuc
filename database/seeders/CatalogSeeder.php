<?php

namespace Database\Seeders;

use App\Models\AggregateFormula;
use App\Models\EntryTest;
use App\Models\Subject;
use App\Models\Topic;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/** Subjects, topics, entry tests (patterns from public sources, see docs/SOURCES.md) and aggregate formulas. */
class CatalogSeeder extends Seeder
{
    public const SUBJECTS = [
        'Mathematics' => ['sigma', ['Algebra & Quadratics', 'Sequences & Series', 'Trigonometry', 'Functions & Graphs', 'Matrices & Determinants',
            'Permutations, Combinations & Probability', 'Coordinate Geometry', 'Differentiation', 'Integration', 'Vectors', 'Complex Numbers', 'Logarithms & Exponents']],
        'Physics' => ['atom', ['Measurements & Units', 'Kinematics', "Newton's Laws & Dynamics", 'Work, Energy & Power', 'Circular Motion & Gravitation',
            'Oscillations & Waves', 'Thermodynamics', 'Electrostatics', 'Current Electricity', 'Magnetism & Electromagnetic Induction', 'Optics', 'Modern Physics']],
        'Chemistry' => ['flask-conical', ['Atomic Structure', 'Chemical Bonding', 'Gases & States of Matter', 'Stoichiometry & Mole Concept', 'Thermochemistry',
            'Chemical Equilibrium', 'Acids, Bases & Salts', 'Electrochemistry', 'Periodic Table & Periodicity', 'Organic Chemistry Basics', 'Hydrocarbons', 'Reaction Kinetics']],
        'Biology' => ['dna', ['Cell Biology', 'Biomolecules', 'Enzymes', 'Genetics & Inheritance', 'Circulatory System', 'Nervous System', 'Respiration',
            'Plant Biology', 'Evolution', 'Microorganisms & Immunity']],
        'English' => ['languages', ['Synonyms', 'Antonyms', 'Tenses', 'Prepositions', 'Sentence Correction', 'Word Analogies', 'Articles & Determiners', 'Subject-Verb Agreement']],
        'IQ / Analytical' => ['brain', ['Number Series', 'Letter Series', 'Analogies & Classification', 'Logical Deduction', 'Data Sufficiency', 'Directions & Distance',
            'Blood Relations', 'Coding-Decoding']],
        'Computer Basics' => ['cpu', ['Hardware & Components', 'Number Systems', 'Software & Operating Systems', 'Networking & Internet', 'Programming Fundamentals',
            'Logic Gates & Data Representation']],
    ];

    public function run(): void
    {
        $order = 0;
        foreach (self::SUBJECTS as $name => [$icon, $topics]) {
            $subject = Subject::query()->updateOrCreate(['slug' => Str::slug($name)], [
                'name' => $name, 'icon' => $icon, 'sort_order' => $order++,
            ]);
            foreach ($topics as $i => $topic) {
                Topic::query()->updateOrCreate(['slug' => Str::slug($subject->slug.' '.$topic)], [
                    'subject_id' => $subject->id, 'name' => $topic, 'sort_order' => $i,
                ]);
            }
        }

        $data = json_decode(file_get_contents(database_path('seeders/data/entry_tests.json')), true);
        $subjects = Subject::query()->pluck('id', 'name');

        foreach ($data['tests'] as $i => $t) {
            $test = EntryTest::query()->updateOrCreate(['slug' => Str::slug($t['short_name'])], [
                'name' => $t['name'],
                'short_name' => $t['short_name'],
                'university' => $t['university'],
                'description' => $t['description'],
                'duration_minutes' => $t['duration_minutes'],
                'total_mcqs' => $t['total_mcqs'],
                'marks_per_correct' => $t['marks_per_correct'],
                'negative_marking' => $t['negative_marking'],
                'official_url' => $t['official_url'],
                'source_urls' => $t['source_urls'] ?? [],
                'confidence' => $t['confidence'] ?? 'medium',
                'notes' => $t['notes'] ?? null,
                'sort_order' => $i,
            ]);
            $test->sections()->delete();
            foreach ($t['sections'] as $j => $s) {
                $test->sections()->create([
                    'name' => $s['name'],
                    'subject_id' => $subjects[$s['subject']] ?? null,
                    'mcq_count' => $s['mcq_count'],
                    'marks_per_correct' => $s['marks_per_correct'] ?? null,
                    'negative_marking' => $s['negative_marking'] ?? null,
                    'sort_order' => $j,
                ]);
            }
        }

        $tests = EntryTest::query()->get();
        foreach ($data['aggregate_formulas'] as $f) {
            $alias = ['UET' => 'ecat', 'PMDC' => 'mdcat'];
            $aliasSlug = collect($alias)->first(fn ($slug, $k) => str_starts_with($f['university'], $k));
            $test = ($aliasSlug ? $tests->firstWhere('slug', $aliasSlug) : null)
                ?? $tests->first(fn ($t) => str_starts_with(strtolower($t->short_name), strtolower(strtok($f['university'], ' '))))
                ?? $tests->first(fn ($t) => str_contains(strtolower($t->university), strtolower($f['university'])));
            AggregateFormula::query()->updateOrCreate(['slug' => Str::slug($f['university'].' '.$f['program'])], [
                'entry_test_id' => $test?->id,
                'university' => $f['university'],
                'program' => $f['program'],
                'components' => $f['components'],
                'source_url' => $f['source_url'] ?? null,
                'confidence' => $f['confidence'] ?? 'medium',
                'notes' => $f['notes'] ?? null,
            ]);
        }
    }
}
