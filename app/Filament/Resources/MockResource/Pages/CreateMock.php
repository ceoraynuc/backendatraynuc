<?php

namespace App\Filament\Resources\MockResource\Pages;

use App\Filament\Resources\MockResource;
use Filament\Resources\Pages\CreateRecord;

class CreateMock extends CreateRecord
{
    protected static string $resource = MockResource::class;
}
