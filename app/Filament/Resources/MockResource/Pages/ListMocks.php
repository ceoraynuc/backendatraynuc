<?php

namespace App\Filament\Resources\MockResource\Pages;

use App\Filament\Resources\MockResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListMocks extends ListRecords
{
    protected static string $resource = MockResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
