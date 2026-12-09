<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\PaymentResource;
use App\Models\Payment;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

class PendingPayments extends TableWidget
{
    protected static ?int $sort = 3;

    protected int|string|array $columnSpan = 'full';

    protected static ?string $heading = 'Payments waiting for approval';

    public static function canView(): bool
    {
        return (bool) auth()->user()?->isAdmin();
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(Payment::query()->where('status', 'pending')->with('user', 'plan')->latest())
            ->columns([
                TextColumn::make('created_at')->since(),
                TextColumn::make('user.name'),
                TextColumn::make('plan.name')->badge(),
                TextColumn::make('amount')->formatStateUsing(fn ($state) => 'Rs '.number_format($state)),
                TextColumn::make('method')->badge()->color('gray'),
                TextColumn::make('reference'),
            ])
            ->recordActions([PaymentResource::receiptAction(), PaymentResource::approveAction(), PaymentResource::rejectAction()])
            ->paginated([5]);
    }
}
