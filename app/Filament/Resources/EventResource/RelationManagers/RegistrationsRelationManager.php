<?php

namespace App\Filament\Resources\EventResource\RelationManagers;

use App\Services\ScoringService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Registrations + leaderboard for an event. */
class RegistrationsRelationManager extends RelationManager
{
    protected static string $relationship = 'registrations';

    protected static ?string $title = 'Registrations & leaderboard';

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('rank')->sortable()->placeholder('—'),
                TextColumn::make('user.name')->searchable(),
                TextColumn::make('user.email')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('user.city'),
                TextColumn::make('score')->sortable()->placeholder('not submitted'),
                TextColumn::make('duration_seconds')->label('Time')
                    ->formatStateUsing(fn ($state) => $state ? gmdate('H:i:s', (int) $state) : '—'),
                TextColumn::make('created_at')->label('Registered')->since(),
            ])
            ->defaultSort(fn ($query) => $query->orderByRaw('rank IS NULL')->orderBy('rank'))
            ->headerActions([
                Action::make('rerank')->label('Recompute ranks')->icon('heroicon-o-arrow-path')
                    ->action(function () {
                        app(ScoringService::class)->rankEvent($this->getOwnerRecord()->id);
                        Notification::make()->success()->title('Leaderboard updated')->send();
                    }),
            ]);
    }
}
