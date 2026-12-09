<?php

namespace App\Filament\Resources;

use App\Filament\Concerns\AdminOnly;
use App\Filament\Resources\PaymentResource\Pages\EditPayment;
use App\Filament\Resources\PaymentResource\Pages\ListPayments;
use App\Models\Payment;
use App\Services\Payments\PaymentService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

class PaymentResource extends Resource
{
    use AdminOnly;

    protected static ?string $model = Payment::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static string|UnitEnum|null $navigationGroup = 'Billing';

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'Payment approvals';

    public static function getNavigationBadge(): ?string
    {
        $n = Payment::query()->where('status', 'pending')->count();

        return $n ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Payment')->columns(2)->schema([
                Text::make(fn (?Payment $record) => 'Student: '.$record?->user?->name.' <'.$record?->user?->email.'>'),
                Text::make(fn (?Payment $record) => 'Plan: '.$record?->plan?->name.' · Rs '.number_format((int) $record?->amount)),
                Text::make(fn (?Payment $record) => 'Method: '.$record?->method.' · Ref: '.($record?->reference ?: '—')),
                Text::make(fn (?Payment $record) => 'Status: '.$record?->status),
                Text::make(fn (?Payment $record) => 'Student note: '.($record?->notes ?: '—'))->columnSpanFull(),
            ]),
            Textarea::make('admin_note')->label('Admin note (shown to the student if rejected)'),
        ]);
    }

    public static function approveAction(): Action
    {
        return Action::make('approve')->icon(Heroicon::OutlinedCheckCircle)->color('success')
            ->visible(fn (Payment $record) => $record->status === 'pending')
            ->requiresConfirmation()
            ->modalDescription(fn (Payment $record) => "Activate {$record->plan->name} for {$record->user->name} for {$record->plan->duration_days} days. Only approve after you see the money in the account.")
            ->schema([Textarea::make('note')->label('Note (optional)')])
            ->action(function (Payment $record, array $data) {
                $sub = app(PaymentService::class)->approve($record, auth()->user(), $data['note'] ?? null);
                Notification::make()->success()->title('Approved')->body('Pro active until '.$sub->ends_at->format('d M Y'))->send();
            });
    }

    public static function rejectAction(): Action
    {
        return Action::make('reject')->icon(Heroicon::OutlinedXCircle)->color('danger')
            ->visible(fn (Payment $record) => $record->status === 'pending')
            ->schema([Textarea::make('note')->label('Reason (shown to the student)')->required()])
            ->action(function (Payment $record, array $data) {
                app(PaymentService::class)->reject($record, auth()->user(), $data['note']);
                Notification::make()->title('Rejected')->send();
            });
    }

    public static function receiptAction(): Action
    {
        return Action::make('receipt')->icon(Heroicon::OutlinedDocumentMagnifyingGlass)->color('gray')
            ->visible(fn (Payment $record) => (bool) $record->receipt_path)
            ->url(fn (Payment $record) => route('admin.receipts.show', $record), shouldOpenInNewTab: true);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('id')->label('#')->sortable(),
                TextColumn::make('created_at')->since()->sortable()->label('Submitted'),
                TextColumn::make('user.name')->searchable()->description(fn (Payment $r) => $r->user?->email),
                TextColumn::make('plan.name')->badge(),
                TextColumn::make('amount')->formatStateUsing(fn ($state) => 'Rs '.number_format($state)),
                TextColumn::make('coupon.code')->placeholder('—')->label('Coupon'),
                TextColumn::make('method')->badge()->color('gray'),
                TextColumn::make('reference')->searchable()->copyable(),
                TextColumn::make('status')->badge()->color(fn ($state) => match ($state) {
                    'approved' => 'success', 'rejected' => 'danger', default => 'warning'
                }),
                TextColumn::make('reviewer.name')->label('Reviewed by')->toggleable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([SelectFilter::make('status')->options(['pending' => 'Pending', 'approved' => 'Approved', 'rejected' => 'Rejected'])])
            ->recordActions([static::receiptAction(), static::approveAction(), static::rejectAction()]);
    }

    public static function getPages(): array
    {
        return ['index' => ListPayments::route('/'), 'edit' => EditPayment::route('/{record}/edit')];
    }
}
