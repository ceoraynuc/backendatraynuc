<?php

namespace App\Filament\Widgets;

use App\Models\AiUsageLog;
use App\Models\Attempt;
use App\Models\ErrorReport;
use App\Models\Payment;
use App\Models\Question;
use App\Models\Subscription;
use App\Models\User;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class PlatformStats extends StatsOverviewWidget
{
    /** No automatic refresh: the numbers update when the page is opened. */
    protected ?string $pollingInterval = null;

    protected static ?int $sort = 1;

    protected function getStats(): array
    {
        $today = now()->startOfDay();
        $students = User::query()->where('role', 'student');

        return [
            Stat::make('Students', (clone $students)->count())
                ->description((clone $students)->where('created_at', '>=', now()->subDays(7))->count().' joined this week'),
            Stat::make('Active Pro', Subscription::query()->where('status', 'active')->where('ends_at', '>', now())->distinct('user_id')->count('user_id')),
            Stat::make('Published questions', Question::query()->published()->count())
                ->description(Question::query()->where('is_sample', true)->count().' are sample seed content'),
            Stat::make('Attempts today', Attempt::query()->where('created_at', '>=', $today)->count())
                ->description(Attempt::query()->where('mode', 'mock')->where('status', 'submitted')->count().' mocks submitted all-time'),
            Stat::make('Pending payments', Payment::query()->where('status', 'pending')->count())
                ->color('warning')->url(route('filament.admin.resources.payments.index')),
            Stat::make('Open error reports', ErrorReport::query()->where('status', 'open')->count())
                ->color('danger')->url(route('filament.admin.resources.error-reports.index')),
            Stat::make('AI requests today', AiUsageLog::query()->where('created_at', '>=', $today)->where('status', 'ok')->count()),
            Stat::make('Revenue (approved, 30 days)', 'Rs '.number_format((int) Payment::query()->where('status', 'approved')->where('reviewed_at', '>=', now()->subDays(30))->sum('amount'))),
        ];
    }
}
