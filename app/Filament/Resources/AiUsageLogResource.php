<?php

namespace App\Filament\Resources;

use App\Filament\Concerns\AdminOnly;
use App\Filament\Resources\AiUsageLogResource\Pages\ManageAiUsageLogs;
use App\Models\AiUsageLog;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

class AiUsageLogResource extends Resource
{
    use AdminOnly;

    protected static ?string $model = AiUsageLog::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCpuChip;

    protected static string|UnitEnum|null $navigationGroup = 'Raynuc AI';

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'AI usage logs';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('created_at')->dateTime()->sortable(),
                TextColumn::make('user.name')->searchable(),
                TextColumn::make('kind')->badge(),
                TextColumn::make('driver'),
                TextColumn::make('model'),
                TextColumn::make('question_id')->label('Question #'),
                TextColumn::make('prompt_tokens')->label('In tok.'),
                TextColumn::make('completion_tokens')->label('Out tok.'),
                TextColumn::make('latency_ms')->suffix(' ms'),
                TextColumn::make('status')->badge()->color(fn ($state) => match ($state) {
                    'ok' => 'success', 'blocked' => 'warning', default => 'danger'
                }),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('status')->options(['ok' => 'OK', 'error' => 'Error', 'blocked' => 'Blocked (live exam)']),
                SelectFilter::make('kind')->options(['explain' => 'Explain', 'ask' => 'Ask']),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageAiUsageLogs::route('/')];
    }
}
