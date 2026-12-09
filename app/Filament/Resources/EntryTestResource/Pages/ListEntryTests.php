<?php

namespace App\Filament\Resources\EntryTestResource\Pages;

use App\Filament\Resources\EntryTestResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListEntryTests extends ListRecords
{
    protected static string $resource = EntryTestResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
