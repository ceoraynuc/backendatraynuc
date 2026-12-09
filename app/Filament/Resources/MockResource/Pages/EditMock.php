<?php

namespace App\Filament\Resources\MockResource\Pages;

use App\Filament\Resources\MockResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditMock extends EditRecord
{
    protected static string $resource = MockResource::class;

    protected function getHeaderActions(): array
    {
        return [MockResource::buildAction()->after(fn () => $this->dispatch('refreshRelationManager')), DeleteAction::make()];
    }
}
