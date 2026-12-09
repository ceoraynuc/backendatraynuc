<?php

namespace App\Services;

use App\Models\Mock;
use App\Models\Question;
use App\Models\TestSection;
use Illuminate\Support\Collection;

/**
 * Builds a mock from its entry test's pattern: for every section take
 * `mcq_count` published questions of the section's subject, preferring
 * questions mapped to that entry test, with a difficulty mix of roughly
 * 30 % easy / 50 % medium / 20 % hard. When the bank has fewer questions than
 * the pattern asks for, the section is filled with what exists and the
 * shortfall is reported (we never duplicate questions).
 */
class MockBuilder
{
    private const MIX = ['easy' => 0.3, 'medium' => 0.5, 'hard' => 0.2];

    /** @return array{total:int, sections: array<int, array{section:string, wanted:int, got:int}>} */
    public function build(Mock $mock, ?float $scale = null): array
    {
        $test = $mock->entryTest()->with('sections')->firstOrFail();
        $report = ['total' => 0, 'sections' => []];
        $used = [];
        $attach = [];
        $position = 0;

        foreach ($test->sections as $section) {
            /** @var TestSection $section */
            $wanted = $scale ? max(1, (int) round($section->mcq_count * $scale)) : $section->mcq_count;
            $questions = $this->pickForSection($section, $wanted, $test->id, $used);
            foreach ($questions as $q) {
                $used[] = $q->id;
                $attach[$q->id] = ['test_section_id' => $section->id, 'position' => ++$position];
            }
            $report['sections'][] = ['section' => $section->name, 'wanted' => $wanted, 'got' => $questions->count()];
        }

        $mock->questions()->sync($attach);
        $mock->update(['build_mode' => 'auto']);
        $report['total'] = count($attach);

        return $report;
    }

    private function pickForSection(TestSection $section, int $wanted, int $entryTestId, array $exclude): Collection
    {
        if (! $section->subject_id) {
            return collect();
        }
        $base = fn () => Question::query()->published()
            ->where('subject_id', $section->subject_id)
            ->whereNotIn('id', $exclude);

        $picked = collect();
        foreach (self::MIX as $difficulty => $share) {
            $n = (int) round($wanted * $share);
            $mapped = $base()->where('difficulty', $difficulty)
                ->whereHas('entryTests', fn ($q) => $q->where('entry_tests.id', $entryTestId))
                ->inRandomOrder()->limit($n)->get();
            $picked = $picked->merge($mapped);
            if ($mapped->count() < $n) {
                $picked = $picked->merge($base()->where('difficulty', $difficulty)
                    ->whereNotIn('id', $picked->pluck('id'))
                    ->inRandomOrder()->limit($n - $mapped->count())->get());
            }
        }
        if ($picked->count() < $wanted) {
            $picked = $picked->merge($base()->whereNotIn('id', $picked->pluck('id'))
                ->inRandomOrder()->limit($wanted - $picked->count())->get());
        }

        return $picked->take($wanted)->shuffle()->values();
    }
}
