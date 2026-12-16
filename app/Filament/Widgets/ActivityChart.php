<?php

namespace App\Filament\Widgets;

use App\Models\Attempt;
use App\Models\AttemptAnswer;
use App\Models\User;
use Filament\Widgets\ChartWidget;

class ActivityChart extends ChartWidget
{
    /** No automatic refresh: the numbers update when the page is opened. */
    protected ?string $pollingInterval = null;

    protected static ?int $sort = 2;

    protected ?string $heading = 'Last 14 days';

    protected int|string|array $columnSpan = 'full';

    protected ?string $maxHeight = '260px';

    protected function getData(): array
    {
        $days = collect(range(13, 0))->map(fn ($i) => now()->subDays($i)->startOfDay());
        $count = fn ($query, $col) => $days->map(fn ($d) => (clone $query)->whereBetween($col, [$d, $d->copy()->endOfDay()])->count())->all();

        return [
            'datasets' => [
                ['label' => 'Questions answered', 'data' => $count(AttemptAnswer::query()->whereNotNull('answered_at'), 'answered_at'), 'borderColor' => '#2d6b5b', 'backgroundColor' => 'rgba(45,107,91,0.10)', 'fill' => true, 'tension' => 0.3],
                ['label' => 'Tests started', 'data' => $count(Attempt::query(), 'created_at'), 'borderColor' => '#e9a93a', 'tension' => 0.3],
                ['label' => 'New students', 'data' => $count(User::query()->where('role', 'student'), 'created_at'), 'borderColor' => '#3e9a80', 'tension' => 0.3],
            ],
            'labels' => $days->map(fn ($d) => $d->format('d M'))->all(),
        ];
    }

    protected function getOptions(): array
    {
        // Counts never go below zero; keep whole-number ticks even when every day is 0.
        return [
            'scales' => ['y' => ['beginAtZero' => true, 'suggestedMax' => 5, 'ticks' => ['precision' => 0]]],
            'plugins' => ['legend' => ['position' => 'bottom']],
        ];
    }

    protected function getType(): string
    {
        return 'line';
    }
}
