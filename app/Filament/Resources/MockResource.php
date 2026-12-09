<?php

namespace App\Filament\Resources;

use App\Filament\Concerns\StaffOnly;
use App\Filament\Resources\MockResource\Pages\CreateMock;
use App\Filament\Resources\MockResource\Pages\EditMock;
use App\Filament\Resources\MockResource\Pages\ListMocks;
use App\Filament\Resources\MockResource\RelationManagers\QuestionsRelationManager;
use App\Models\Mock;
use App\Services\MockBuilder;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

class MockResource extends Resource
{
    use StaffOnly;

    protected static ?string $model = Mock::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;

    protected static string|UnitEnum|null $navigationGroup = 'Exams';

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Select::make('entry_test_id')->relationship('entryTest', 'short_name')->required()->preload(),
            TextInput::make('title')->required()->columnSpan(2),
            TextInput::make('slug')->required()->unique(ignoreRecord: true),
            TextInput::make('duration_minutes')->numeric()->required()->suffix('min'),
            Select::make('build_mode')->options(['auto' => 'Auto-build from pattern', 'manual' => 'Hand-picked'])->default('auto'),
            Textarea::make('description')->columnSpanFull(),
            Toggle::make('is_pro')->label('Pro only'),
            Toggle::make('is_published')->default(true),
        ]);
    }

    public static function buildAction(): Action
    {
        return Action::make('build')->label('Auto-build from pattern')->icon(Heroicon::OutlinedSparkles)
            ->requiresConfirmation()
            ->modalDescription('Replaces this mock\'s questions with a fresh set following the entry test\'s sections and MCQ counts.')
            ->action(function (Mock $record) {
                $report = app(MockBuilder::class)->build($record);
                $short = collect($report['sections'])->filter(fn ($s) => $s['got'] < $s['wanted'])
                    ->map(fn ($s) => "{$s['section']}: {$s['got']}/{$s['wanted']}")->implode(', ');
                Notification::make()->success()->title("Built with {$report['total']} questions")
                    ->body($short ? "Not enough questions in the bank for: $short" : 'Every section is complete.')->send();
            });
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('title')->searchable()->weight('bold'),
                TextColumn::make('entryTest.short_name')->badge()->label('Test'),
                TextColumn::make('questions_count')->counts('questions')->label('Questions'),
                TextColumn::make('duration_minutes')->suffix(' min'),
                TextColumn::make('build_mode')->badge(),
                IconColumn::make('is_pro')->boolean()->label('Pro'),
                IconColumn::make('is_published')->boolean(),
                TextColumn::make('attempts_count')->counts(['attempts' => fn ($q) => $q->where('status', 'submitted')])->label('Attempts'),
            ])
            ->filters([SelectFilter::make('entryTest')->relationship('entryTest', 'short_name')])
            ->recordActions([static::buildAction(), EditAction::make()]);
    }

    public static function getRelations(): array
    {
        return [QuestionsRelationManager::class];
    }

    public static function getPages(): array
    {
        return ['index' => ListMocks::route('/'), 'create' => CreateMock::route('/create'), 'edit' => EditMock::route('/{record}/edit')];
    }
}
