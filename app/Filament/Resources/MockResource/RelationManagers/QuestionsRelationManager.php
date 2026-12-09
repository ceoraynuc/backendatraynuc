<?php

namespace App\Filament\Resources\MockResource\RelationManagers;

use Filament\Actions\AttachAction;
use Filament\Actions\DetachAction;
use Filament\Actions\DetachBulkAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Hand-pick questions for a mock (or review an auto-built paper). */
class QuestionsRelationManager extends RelationManager
{
    protected static string $relationship = 'questions';

    protected $listeners = ['refreshRelationManager' => '$refresh'];

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('stem')
            ->columns([
                TextColumn::make('pivot.position')->label('#'),
                TextColumn::make('stem')->limit(80)->searchable(),
                TextColumn::make('subject.name')->badge(),
                TextColumn::make('topic.name'),
                TextColumn::make('difficulty')->badge(),
            ])
            ->headerActions([
                AttachAction::make()->preloadRecordSelect()->recordSelectSearchColumns(['stem'])->multiple()
                    ->after(fn () => $this->getOwnerRecord()->update(['build_mode' => 'manual'])),
            ])
            ->recordActions([DetachAction::make()])
            ->toolbarActions([DetachBulkAction::make()]);
    }
}
