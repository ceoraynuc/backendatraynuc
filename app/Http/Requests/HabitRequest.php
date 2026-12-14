<?php

namespace App\Http\Requests;

use App\Models\Habit;
use App\Models\PlannerBlock;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** Create (POST) or update (PUT, any field + status) a habit. */
class HabitRequest extends FormRequest
{
    private ?Habit $existing = null;

    public function authorize(): bool
    {
        return true; // ownership: looked up among the user's own habits (404 otherwise)
    }

    public function habit(): ?Habit
    {
        if ($this->existing === null && $this->route('habit') !== null) {
            $this->existing = $this->user()->habits()->findOrFail((int) $this->route('habit'));
        }

        return $this->existing;
    }

    protected function prepareForValidation(): void
    {
        $this->habit();
    }

    public function rules(): array
    {
        $updating = $this->habit() !== null;

        return [
            'name' => [$updating ? 'sometimes' : 'required', 'string', 'min:1', 'max:80'],
            'icon' => ['nullable', 'string', 'max:30'],
            'color' => ['nullable', Rule::in(PlannerBlock::COLORS)],
            'frequency' => [$updating ? 'sometimes' : 'required', Rule::in(Habit::FREQUENCIES)],
            'days' => ['nullable', 'array', 'max:7'],
            'days.*' => ['integer', 'between:0,6'],
            'times_per_week' => ['nullable', 'integer', 'between:1,7'],
            'target_count' => ['sometimes', 'integer', 'between:1,10000'],
            'unit' => ['nullable', 'string', 'max:30'],
            'time_of_day' => ['nullable', 'date_format:H:i'],
            'status' => ['sometimes', Rule::in(Habit::STATUSES)],
        ];
    }

    public function after(): array
    {
        return [function (Validator $v) {
            if ($v->errors()->isNotEmpty()) {
                return;
            }
            $m = $this->merged();
            if ($m['frequency'] === 'days' && count($m['days']) === 0) {
                $v->errors()->add('days', 'Pick at least one day.');
            }
            if ($m['frequency'] === 'weekly' && $m['times_per_week'] === null) {
                $v->errors()->add('times_per_week', 'Say how many times per week.');
            }
        }];
    }

    public function payload(): array
    {
        $data = $this->validated();
        $m = $this->merged();
        if (array_key_exists('frequency', $data) || array_key_exists('days', $data)) {
            $days = $m['frequency'] === 'days' ? array_values(array_unique(array_map('intval', $m['days']))) : [];
            sort($days);
            $data['days'] = $days;
        }
        if (array_key_exists('frequency', $data) || array_key_exists('times_per_week', $data)) {
            $data['times_per_week'] = $m['frequency'] === 'weekly' ? (int) $m['times_per_week'] : null;
        }

        return $data;
    }

    private function merged(): array
    {
        $h = $this->habit();
        $get = fn (string $key, $default = null) => $this->exists($key) ? $this->input($key) : ($h?->{$key} ?? $default);

        return [
            'frequency' => $get('frequency', 'daily') ?? 'daily',
            'days' => (array) ($get('days', []) ?? []),
            'times_per_week' => $get('times_per_week'),
        ];
    }
}
