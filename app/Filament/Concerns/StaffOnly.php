<?php

namespace App\Filament\Concerns;

/** Content resources: admins and content editors. */
trait StaffOnly
{
    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->isStaff();
    }
}
