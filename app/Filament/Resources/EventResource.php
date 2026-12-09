<?php

namespace App\Filament\Resources;

use App\Filament\Concerns\StaffOnly;
use App\Filament\Resources\EventResource\Pages\CreateEvent;
use App\Filament\Resources\EventResource\Pages\EditEvent;
use App\Filament\Resources\EventResource\Pages\ListEvents;
use App\Filament\Resources\EventResource\RelationManagers\RegistrationsRelationManager;
use App\Models\Event;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

class EventResource extends Resource
{
    use StaffOnly;

    protected static ?string $model = Event::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTrophy;

    protected static string|UnitEnum|null $navigationGroup = 'Exams';

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'Events (Prepathon / Mockathon)';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Event')->columns(3)->schema([
                Select::make('type')->options(['prepathon' => 'Prepathon', 'mockathon' => 'Mockathon'])->required(),
                TextInput::make('title')->required()->columnSpan(2),
                TextInput::make('slug')->required()->unique(ignoreRecord: true),
                Select::make('entry_test_id')->relationship('entryTest', 'short_name')->preload(),
                Select::make('mock_id')->relationship('mock', 'title')->preload()->label('Paper (mock)')->required()
                    ->helperText('Create the paper as a mock first (auto-build or hand-pick)'),
                Textarea::make('description')->columnSpanFull(),
            ]),
            Section::make('Schedule')->columns(3)->schema([
                DateTimePicker::make('registration_opens_at'),
                DateTimePicker::make('registration_closes_at'),
                TextInput::make('duration_minutes')->numeric()->required()->suffix('min'),
                DateTimePicker::make('starts_at')->required(),
                DateTimePicker::make('ends_at')->required()->after('starts_at'),
                TextInput::make('max_participants')->numeric()->placeholder('unlimited'),
                Toggle::make('is_pro_only')->label('Pro members only'),
                Toggle::make('is_published')->default(true),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('title')->searchable()->weight('bold'),
                TextColumn::make('type')->badge(),
                TextColumn::make('entryTest.short_name')->label('Test'),
                TextColumn::make('starts_at')->dateTime('d M Y, H:i')->sortable(),
                TextColumn::make('ends_at')->dateTime('d M Y, H:i'),
                TextColumn::make('status')->state(fn (Event $r) => $r->status())->badge()
                    ->color(fn ($state) => match ($state) {
                        'live' => 'success', 'upcoming' => 'info', default => 'gray'
                    }),
                TextColumn::make('registrations_count')->counts('registrations')->label('Registered'),
            ])
            ->defaultSort('starts_at', 'desc')
            ->filters([SelectFilter::make('type')->options(['prepathon' => 'Prepathon', 'mockathon' => 'Mockathon'])])
            ->recordActions([EditAction::make()]);
    }

    public static function getRelations(): array
    {
        return [RegistrationsRelationManager::class];
    }

    public static function getPages(): array
    {
        return ['index' => ListEvents::route('/'), 'create' => CreateEvent::route('/create'), 'edit' => EditEvent::route('/{record}/edit')];
    }
}
