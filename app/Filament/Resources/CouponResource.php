<?php

namespace App\Filament\Resources;

use App\Filament\Concerns\AdminOnly;
use App\Filament\Resources\CouponResource\Pages\ManageCoupons;
use App\Models\Coupon;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class CouponResource extends Resource
{
    use AdminOnly;

    protected static ?string $model = Coupon::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTicket;

    protected static string|UnitEnum|null $navigationGroup = 'Billing';

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('code')->required()->unique(ignoreRecord: true)->dehydrateStateUsing(fn ($state) => strtoupper($state)),
            Select::make('plan_id')->relationship('plan', 'name')->placeholder('Any paid plan'),
            Select::make('type')->options(['percent' => 'Percent off', 'fixed' => 'Fixed Rs off'])->required()->default('percent'),
            TextInput::make('value')->numeric()->required(),
            TextInput::make('max_uses')->numeric()->placeholder('unlimited'),
            DateTimePicker::make('expires_at'),
            Toggle::make('is_active')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')->weight('bold')->searchable()->copyable(),
                TextColumn::make('value')->formatStateUsing(fn ($state, Coupon $r) => $r->type === 'percent' ? $state.'%' : 'Rs '.$state),
                TextColumn::make('plan.name')->placeholder('Any'),
                TextColumn::make('used_count')->formatStateUsing(fn ($state, Coupon $r) => $state.' / '.($r->max_uses ?? '∞'))->label('Used'),
                TextColumn::make('expires_at')->dateTime()->placeholder('never'),
                IconColumn::make('is_active')->boolean(),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageCoupons::route('/')];
    }
}
