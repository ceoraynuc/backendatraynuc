<?php

namespace App\Filament\Resources\AggregateFormulaResource\Pages;

use App\Filament\Resources\AggregateFormulaResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListAggregateFormulas extends ListRecords
{
    protected static string $resource = AggregateFormulaResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
