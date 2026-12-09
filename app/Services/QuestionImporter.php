<?php

namespace App\Services;

use App\Models\EntryTest;
use App\Models\Question;
use App\Models\Subject;
use App\Models\Topic;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;

/**
 * CSV / Excel question import with row-level validation and a preview step.
 *
 * Columns (header row required, case-insensitive):
 *   subject, topic, difficulty, stem, option_a, option_b, option_c, option_d, [option_e],
 *   correct (A-E), explanation, [tags] (separated by ; or ,), [entry_tests] (short names or slugs separated by ;),
 *   [has_latex] (yes/no), [status] (published/draft)
 */
class QuestionImporter
{
    public const REQUIRED = ['subject', 'topic', 'stem', 'option_a', 'option_b', 'correct'];

    public const COLUMNS = ['subject', 'topic', 'difficulty', 'stem', 'option_a', 'option_b', 'option_c', 'option_d', 'option_e',
        'correct', 'explanation', 'tags', 'entry_tests', 'has_latex', 'status'];

    /** @return array<int, array<string, string>> */
    public function read(string $path, ?string $extension = null): array
    {
        $ext = strtolower($extension ?? pathinfo($path, PATHINFO_EXTENSION));
        $reader = in_array($ext, ['xlsx', 'xls'], true) ? new XlsxReader : new CsvReader;
        $reader->open($path);
        $rows = [];
        $header = null;
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $cells = array_map(fn ($v) => is_scalar($v) || $v === null ? trim((string) $v) : '', $row->toArray());
                if ($header === null) {
                    $header = array_map(fn ($h) => Str::snake(strtolower(preg_replace('/^\xEF\xBB\xBF/', '', $h))), $cells);

                    continue;
                }
                if (count(array_filter($cells, fn ($c) => $c !== '')) === 0) {
                    continue;
                }
                $rows[] = array_combine($header, array_pad(array_slice($cells, 0, count($header)), count($header), ''));
            }
            break; // first sheet only
        }
        $reader->close();

        return $rows;
    }

    /**
     * Validate rows. Returns each row with normalised data + errors + warnings.
     *
     * @return array<int, array{line:int, data: array, errors: array<string>, warnings: array<string>}>
     */
    public function validate(array $rows): array
    {
        $subjects = Subject::query()->get()->keyBy(fn ($s) => strtolower($s->name));
        $subjectsBySlug = Subject::query()->get()->keyBy('slug');
        $topics = Topic::query()->get()->groupBy('subject_id');
        $tests = EntryTest::query()->get();
        $existingStems = Question::query()->pluck('stem')->map(fn ($s) => $this->fingerprint($s))->flip();
        $seen = [];
        $out = [];

        foreach ($rows as $i => $row) {
            $errors = [];
            $warnings = [];
            $line = $i + 2; // header is line 1
            foreach (self::REQUIRED as $col) {
                if (($row[$col] ?? '') === '') {
                    $errors[] = "Missing \"$col\"";
                }
            }
            $subjectName = $row['subject'] ?? '';
            $subject = $subjects->get(strtolower($subjectName)) ?? $subjectsBySlug->get(Str::slug($subjectName));
            if ($subjectName !== '' && ! $subject) {
                $errors[] = "Unknown subject \"$subjectName\"";
            }
            $topic = null;
            if ($subject && ($row['topic'] ?? '') !== '') {
                $topic = ($topics->get($subject->id) ?? collect())->first(fn ($t) => strtolower($t->name) === strtolower($row['topic']));
                if (! $topic) {
                    $warnings[] = "New topic \"{$row['topic']}\" will be created under {$subject->name}";
                }
            }

            $options = [];
            foreach (Question::KEYS as $k) {
                $text = $row['option_'.strtolower($k)] ?? '';
                if ($text !== '') {
                    $options[] = ['key' => $k, 'text' => $text];
                }
            }
            if (count($options) < 2) {
                $errors[] = 'At least two options are required';
            }
            if (count(array_unique(array_map('strtolower', array_column($options, 'text')))) !== count($options)) {
                $errors[] = 'Options must be different from each other';
            }
            $correct = strtoupper($row['correct'] ?? '');
            if ($correct !== '' && ! in_array($correct, array_column($options, 'key'), true)) {
                $errors[] = "Correct answer \"$correct\" is not one of the options";
            }
            $difficulty = strtolower($row['difficulty'] ?? '') ?: 'medium';
            if (! array_key_exists($difficulty, Question::DIFFICULTIES)) {
                $errors[] = "Difficulty must be easy, medium or hard (got \"$difficulty\")";
            }
            $status = strtolower($row['status'] ?? '') ?: 'published';
            if (! in_array($status, ['published', 'draft'], true)) {
                $errors[] = 'Status must be published or draft';
            }
            if (($row['explanation'] ?? '') === '') {
                $warnings[] = 'No explanation';
            }
            $fp = $this->fingerprint($row['stem'] ?? '');
            if ($fp !== '' && isset($existingStems[$fp])) {
                $errors[] = 'Duplicate: this question already exists in the bank';
            } elseif ($fp !== '' && isset($seen[$fp])) {
                $errors[] = 'Duplicate of line '.$seen[$fp].' in this file';
            }
            $seen[$fp] = $line;

            $testIds = [];
            foreach (array_filter(array_map('trim', preg_split('/[;|]/', $row['entry_tests'] ?? ''))) as $ref) {
                $t = $tests->first(fn ($t) => strtolower($t->short_name) === strtolower($ref) || $t->slug === Str::slug($ref));
                $t ? $testIds[] = $t->id : $warnings[] = "Unknown entry test \"$ref\" ignored";
            }

            $out[] = [
                'line' => $line,
                'errors' => $errors,
                'warnings' => $warnings,
                'data' => [
                    'subject_id' => $subject?->id,
                    'subject' => $subject?->name ?? $subjectName,
                    'topic_id' => $topic?->id,
                    'topic' => $row['topic'] ?? '',
                    'stem' => $row['stem'] ?? '',
                    'options' => $options,
                    'correct_option' => $correct,
                    'explanation' => $row['explanation'] ?? '',
                    'difficulty' => $difficulty,
                    'tags' => array_values(array_filter(array_map('trim', preg_split('/[;,]/', $row['tags'] ?? '')))),
                    'entry_test_ids' => $testIds,
                    'has_latex' => in_array(strtolower($row['has_latex'] ?? ''), ['1', 'yes', 'true', 'y'], true) || str_contains($row['stem'] ?? '', '$'),
                    'status' => $status,
                ],
            ];
        }

        return $out;
    }

    /** Import valid rows only. Returns number imported. */
    public function import(array $validated, ?int $userId = null, string $source = 'import'): int
    {
        return DB::transaction(function () use ($validated, $userId, $source) {
            $n = 0;
            foreach ($validated as $row) {
                if (! empty($row['errors'])) {
                    continue;
                }
                $d = $row['data'];
                $topicId = $d['topic_id'] ?? Topic::query()->firstOrCreate(
                    ['subject_id' => $d['subject_id'], 'name' => $d['topic']],
                    ['slug' => $this->uniqueTopicSlug($d['subject'], $d['topic'])],
                )->id;
                $q = Question::query()->create([
                    'subject_id' => $d['subject_id'],
                    'topic_id' => $topicId,
                    'stem' => $d['stem'],
                    'options' => $d['options'],
                    'correct_option' => $d['correct_option'],
                    'explanation' => $d['explanation'] ?: null,
                    'difficulty' => $d['difficulty'],
                    'tags' => $d['tags'],
                    'has_latex' => $d['has_latex'],
                    'status' => $d['status'],
                    'source' => $source,
                    'created_by' => $userId,
                ]);
                if ($d['entry_test_ids']) {
                    $q->entryTests()->sync($d['entry_test_ids']);
                }
                $n++;
            }

            return $n;
        });
    }

    public static function templateCsv(): string
    {
        $rows = [
            self::COLUMNS,
            ['Physics', 'Kinematics', 'easy', 'A car starts from rest and accelerates at 2 m/s² for 5 s. What is its final speed?',
                '5 m/s', '10 m/s', '20 m/s', '2.5 m/s', '', 'B', 'v = u + at = 0 + 2 × 5 = 10 m/s.', 'kinematics;equations of motion', 'NUST NET;ECAT', 'no', 'published'],
        ];
        $fh = fopen('php://temp', 'r+');
        foreach ($rows as $r) {
            fputcsv($fh, $r, ',', '"', '\\');
        }
        rewind($fh);

        return stream_get_contents($fh);
    }

    private function fingerprint(string $stem): string
    {
        return preg_replace('/[^a-z0-9]+/', '', strtolower($stem));
    }

    private function uniqueTopicSlug(string $subject, string $topic): string
    {
        $base = Str::slug($subject.' '.$topic);
        $slug = $base;
        $i = 2;
        while (Topic::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }
}
