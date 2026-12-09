<?php

namespace App\Filament\Resources\QuestionResource\Pages;

use App\Filament\Resources\QuestionResource;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

class ListQuestions extends ListRecords
{
    protected static string $resource = QuestionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('import')->label('Import CSV / Excel')->icon(Heroicon::OutlinedArrowUpTray)->color('gray')
                ->url(QuestionResource::getUrl('import')),
            CreateAction::make(),
        ];
    }
}
