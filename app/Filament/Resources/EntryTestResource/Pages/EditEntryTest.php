<?php

namespace App\Filament\Resources\EntryTestResource\Pages;

use App\Filament\Resources\EntryTestResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditEntryTest extends EditRecord
{
    protected static string $resource = EntryTestResource::class;

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()];
    }
}
