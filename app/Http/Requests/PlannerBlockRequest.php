<?php

namespace App\Http\Requests;

use App\Models\PlannerBlock;
use App\Models\Topic;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** Create (POST, all core fields required) or update (PUT, any field) a planner block. */
class PlannerBlockRequest extends FormRequest
{
    private ?PlannerBlock $existing = null;

    public function authorize(): bool
    {
        return true; // ownership: the block is looked up among the user's own blocks (404 otherwise)
    }

    /** The block being updated (null when creating). */
    public function block(): ?PlannerBlock
    {
        if ($this->existing === null && $this->route('block') !== null) {
            $this->existing = $this->user()->plannerBlocks()->findOrFail((int) $this->route('block'));
        }

        return $this->existing;
    }

    protected function prepareForValidation(): void
    {
        $this->block(); // 404 before validation for someone else's block
    }

    public function rules(): array
    {
        $req = $this->block() ? 'sometimes' : 'required';

        return [
            'title' => [$req, 'string', 'min:1', 'max:120'],
            'type' => [$req, Rule::in(PlannerBlock::TYPES)],
            'start_date' => [$req, 'date_format:Y-m-d'],
            'start_time' => [$req, 'date_format:H:i'],
            'end_time' => [$req, 'date_format:H:i'],
            'subject_id' => ['nullable', 'integer', 'exists:subjects,id'],
            'topic_id' => ['nullable', 'integer', 'exists:topics,id'],
            'description' => ['nullable', 'string', 'max:2000'],
            'color' => ['nullable', Rule::in(PlannerBlock::COLORS)],
            'repeat' => ['sometimes', Rule::in(PlannerBlock::REPEATS)],
            'repeat_days' => ['nullable', 'array', 'max:7'],
            'repeat_days.*' => ['integer', 'between:0,6'],
            'repeat_until' => ['nullable', 'date_format:Y-m-d'],
            'reminder_minutes' => ['nullable', 'integer', 'between:0,240'],
        ];
    }

    /** Cross-field checks against the merged (existing + incoming) values. */
    public function after(): array
    {
        return [function (Validator $v) {
            if ($v->errors()->isNotEmpty()) {
                return;
            }
            $m = $this->merged();
            if ($m['start_time'] !== null && $m['end_time'] !== null && $m['end_time'] <= $m['start_time']) {
                $v->errors()->add('end_time', 'The end time must be after the start time.');
            }
            if ($m['repeat'] === 'custom' && count($m['repeat_days']) === 0) {
                $v->errors()->add('repeat_days', 'Pick at least one day for a custom repeat.');
            }
            if ($m['repeat'] !== 'none' && $m['repeat_until'] !== null && $m['repeat_until'] < $m['start_date']) {
                $v->errors()->add('repeat_until', 'The repeat end date must be on or after the start date.');
            }
            if ($m['topic_id'] !== null && $m['subject_id'] !== null
                && (int) Topic::query()->whereKey($m['topic_id'])->value('subject_id') !== (int) $m['subject_id']) {
                $v->errors()->add('topic_id', 'The topic does not belong to the selected subject.');
            }
        }];
    }

    /** Attributes to save: validated input normalised (repeat_days only for custom repeats). */
    public function payload(): array
    {
        $data = $this->validated();
        $m = $this->merged();
        if (array_key_exists('topic_id', $data) && $data['topic_id'] !== null && $m['subject_id'] === null) {
            $data['subject_id'] = Topic::query()->whereKey($data['topic_id'])->value('subject_id'); // infer the subject
        }
        if (array_key_exists('repeat', $data) || array_key_exists('repeat_days', $data)) {
            $data['repeat_days'] = $m['repeat'] === 'custom' ? array_values(array_unique(array_map('intval', $m['repeat_days']))) : [];
            sort($data['repeat_days']);
        }
        if ($m['repeat'] === 'none' && (array_key_exists('repeat', $data) || array_key_exists('repeat_until', $data))) {
            $data['repeat_until'] = null;
        }

        return $data;
    }

    private function merged(): array
    {
        $b = $this->block();
        $get = fn (string $key, $default = null) => $this->exists($key) ? $this->input($key) : ($b?->{$key} ?? $default);

        return [
            'start_date' => $get('start_date') !== null ? substr((string) $get('start_date'), 0, 10) : null,
            'start_time' => $get('start_time'),
            'end_time' => $get('end_time'),
            'subject_id' => $get('subject_id'),
            'topic_id' => $get('topic_id'),
            'repeat' => $get('repeat', 'none') ?? 'none',
            'repeat_days' => (array) ($get('repeat_days', []) ?? []),
            'repeat_until' => $get('repeat_until') !== null ? substr((string) $get('repeat_until'), 0, 10) : null,
        ];
    }
}
