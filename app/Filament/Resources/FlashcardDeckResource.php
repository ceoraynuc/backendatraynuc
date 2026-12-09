<?php

namespace App\Filament\Resources;

use App\Filament\Concerns\StaffOnly;
use App\Filament\Resources\FlashcardDeckResource\Pages\CreateFlashcardDeck;
use App\Filament\Resources\FlashcardDeckResource\Pages\EditFlashcardDeck;
use App\Filament\Resources\FlashcardDeckResource\Pages\ListFlashcardDecks;
use App\Models\FlashcardDeck;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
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

class FlashcardDeckResource extends Resource
{
    use StaffOnly;

    protected static ?string $model = FlashcardDeck::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSquare2Stack;

    protected static string|UnitEnum|null $navigationGroup = 'Library';

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Flashcards';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Deck')->columns(3)->schema([
                TextInput::make('title')->required()->columnSpan(2),
                TextInput::make('slug')->required()->unique(ignoreRecord: true),
                Select::make('subject_id')->relationship('subject', 'name')->preload(),
                Select::make('access')->options(['free' => 'Free', 'pro' => 'Pro'])->default('free'),
                Toggle::make('is_published')->default(true)->inline(false),
                Textarea::make('description')->columnSpanFull(),
                Toggle::make('is_sample')->label('Sample / seed content'),
            ]),
            Repeater::make('cards')->relationship()->orderColumn('sort_order')->columns(3)->collapsible()
                ->itemLabel(fn (array $state) => $state['front'] ?? null)
                ->schema([
                    TextInput::make('front')->required()->label('Word / prompt'),
                    Textarea::make('back')->required()->label('Meaning / answer')->rows(2),
                    Textarea::make('example')->rows(2),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('title')->searchable()->weight('bold'),
                TextColumn::make('subject.name'),
                TextColumn::make('cards_count')->counts('cards')->label('Cards'),
                TextColumn::make('access')->badge()->color(fn ($state) => $state === 'pro' ? 'warning' : 'success'),
                IconColumn::make('is_sample')->boolean()->label('Sample'),
                IconColumn::make('is_published')->boolean(),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ListFlashcardDecks::route('/'), 'create' => CreateFlashcardDeck::route('/create'), 'edit' => EditFlashcardDeck::route('/{record}/edit')];
    }
}
