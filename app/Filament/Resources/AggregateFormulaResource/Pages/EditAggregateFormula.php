<?php

namespace App\Filament\Resources\AggregateFormulaResource\Pages;

use App\Filament\Resources\AggregateFormulaResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditAggregateFormula extends EditRecord
{
    protected static string $resource = AggregateFormulaResource::class;

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()];
    }
}
