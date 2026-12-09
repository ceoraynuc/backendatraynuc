<?php

namespace App\Filament\Widgets;

use App\Models\Attempt;
use App\Models\AttemptAnswer;
use App\Models\User;
use Filament\Widgets\ChartWidget;

class ActivityChart extends ChartWidget
{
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
                ['label' => 'Questions answered', 'data' => $count(AttemptAnswer::query()->whereNotNull('answered_at'), 'answered_at'), 'borderColor' => '#18181b', 'backgroundColor' => 'rgba(24,24,27,0.08)', 'fill' => true, 'tension' => 0.3],
                ['label' => 'Tests started', 'data' => $count(Attempt::query(), 'created_at'), 'borderColor' => '#0ea5e9', 'tension' => 0.3],
                ['label' => 'New students', 'data' => $count(User::query()->where('role', 'student'), 'created_at'), 'borderColor' => '#22c55e', 'tension' => 0.3],
            ],
            'labels' => $days->map(fn ($d) => $d->format('d M'))->all(),
        ];
    }

    protected function getType(): string
    {
        return 'line';
    }
}
