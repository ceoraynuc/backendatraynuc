<?php

namespace App\Filament\Resources;

use App\Filament\Concerns\StaffOnly;
use App\Filament\Resources\AggregateFormulaResource\Pages\CreateAggregateFormula;
use App\Filament\Resources\AggregateFormulaResource\Pages\EditAggregateFormula;
use App\Filament\Resources\AggregateFormulaResource\Pages\ListAggregateFormulas;
use App\Models\AggregateFormula;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class AggregateFormulaResource extends Resource
{
    use StaffOnly;

    protected static ?string $model = AggregateFormula::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalculator;

    protected static string|UnitEnum|null $navigationGroup = 'Exams';

    protected static ?int $navigationSort = 4;

    protected static ?string $navigationLabel = 'Aggregate formulas';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            TextInput::make('university')->required(),
            TextInput::make('program')->required(),
            TextInput::make('slug')->required()->unique(ignoreRecord: true),
            Select::make('entry_test_id')->relationship('entryTest', 'short_name')->preload(),
            TextInput::make('source_url')->url()->columnSpan(2),
            Repeater::make('components')->columnSpanFull()->columns(4)->required()
                ->helperText('Weights should add up to 100')
                ->schema([
                    TextInput::make('key')->required()->helperText('e.g. net, hssc, ssc'),
                    TextInput::make('label')->required(),
                    TextInput::make('weight')->numeric()->required()->suffix('%'),
                    TextInput::make('max_marks')->numeric()->placeholder('varies'),
                ]),
            Select::make('confidence')->options(['high' => 'High (official)', 'medium' => 'Medium', 'low' => 'Low'])->default('medium'),
            Toggle::make('is_active')->default(true)->inline(false),
            Textarea::make('notes')->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('university')->searchable()->weight('bold'),
                TextColumn::make('program')->limit(40),
                TextColumn::make('components')->label('Formula')
                    ->state(fn (AggregateFormula $r) => collect($r->components)->map(fn ($c) => $c['label'].' '.$c['weight'].'%')->implode(' + ')),
                TextColumn::make('confidence')->badge(),
                IconColumn::make('is_active')->boolean(),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ListAggregateFormulas::route('/'), 'create' => CreateAggregateFormula::route('/create'), 'edit' => EditAggregateFormula::route('/{record}/edit')];
    }
}
