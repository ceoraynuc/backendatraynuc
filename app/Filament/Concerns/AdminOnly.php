<?php

namespace App\Filament\Concerns;

/** Resources/pages only admins can open (billing, users, settings). Editors manage content. */
trait AdminOnly
{
    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->isAdmin();
    }
}
