<?php

namespace App\Filament\Resources;

use App\Filament\Concerns\AdminOnly;
use App\Filament\Resources\PlanResource\Pages\CreatePlan;
use App\Filament\Resources\PlanResource\Pages\EditPlan;
use App\Filament\Resources\PlanResource\Pages\ListPlans;
use App\Models\Plan;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class PlanResource extends Resource
{
    use AdminOnly;

    protected static ?string $model = Plan::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCurrencyDollar;

    protected static string|UnitEnum|null $navigationGroup = 'Billing';

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Plans & pricing';

    public static function form(Schema $schema): Schema
    {
        $areas = ['free_only' => 'Free items only', 'all' => 'Everything'];

        return $schema->components([
            Section::make('Plan')->columns(4)->schema([
                TextInput::make('name')->required(),
                TextInput::make('slug')->required()->unique(ignoreRecord: true),
                TextInput::make('price')->numeric()->required()->prefix('Rs'),
                TextInput::make('duration_days')->numeric()->default(30)->suffix('days'),
                Textarea::make('description')->columnSpanFull(),
                Toggle::make('is_default')->label('Default free plan')->helperText('Applies to everyone without an active subscription'),
                Toggle::make('is_active')->default(true),
                TextInput::make('sort_order')->numeric()->default(0),
            ]),
            Section::make('Limits')->description('Leave a daily limit empty for unlimited.')->columns(3)->schema([
                TextInput::make('limits.daily_practice_questions')->numeric()->label('Practice questions / day'),
                TextInput::make('limits.daily_adaptive_tests')->numeric()->label('Adaptive tests / day'),
                TextInput::make('limits.daily_ai_requests')->numeric()->label('Raynuc AI requests / day'),
                Select::make('limits.mocks')->options($areas)->default('free_only')->label('Mocks'),
                Select::make('limits.library')->options($areas)->default('free_only')->label('Library'),
                Select::make('limits.events')->options($areas)->default('free_only')->label('Events'),
            ]),
            Section::make('Pricing page')->schema([
                TagsInput::make('features')->helperText('Bullet points shown on the pricing page')->required(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->weight('bold'),
                TextColumn::make('price')->formatStateUsing(fn ($state, Plan $r) => $state ? 'Rs '.number_format($state).' / '.$r->duration_days.' days' : 'Free'),
                TextColumn::make('limits.daily_adaptive_tests')->label('Adaptive/day')->placeholder('∞'),
                TextColumn::make('limits.daily_ai_requests')->label('AI/day')->placeholder('∞'),
                TextColumn::make('limits.mocks')->label('Mocks')->badge(),
                TextColumn::make('limits.library')->label('Library')->badge(),
                IconColumn::make('is_default')->boolean()->label('Default'),
                IconColumn::make('is_active')->boolean(),
                TextColumn::make('active_subscriptions')->label('Active subs')
                    ->state(fn (Plan $r) => $r->subscriptions()->where('status', 'active')->where('ends_at', '>', now())->count()),
            ])
            ->defaultSort('sort_order')
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ListPlans::route('/'), 'create' => CreatePlan::route('/create'), 'edit' => EditPlan::route('/{record}/edit')];
    }
}
