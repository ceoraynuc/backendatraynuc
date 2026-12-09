<?php

namespace App\Filament\Resources;

use App\Filament\Concerns\StaffOnly;
use App\Filament\Resources\LibraryItemResource\Pages\CreateLibraryItem;
use App\Filament\Resources\LibraryItemResource\Pages\EditLibraryItem;
use App\Filament\Resources\LibraryItemResource\Pages\ListLibraryItems;
use App\Models\LibraryItem;
use App\Models\Topic;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\MarkdownEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

class LibraryItemResource extends Resource
{
    use StaffOnly;

    protected static ?string $model = LibraryItem::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string|UnitEnum|null $navigationGroup = 'Library';

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Library items';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Item')->columns(3)->schema([
                Select::make('type')->options(LibraryItem::TYPES)->required()->live(),
                TextInput::make('title')->required()->columnSpan(2),
                TextInput::make('slug')->required()->unique(ignoreRecord: true),
                Select::make('access')->options(['free' => 'Free', 'pro' => 'Pro'])->default('free')->required(),
                TextInput::make('year')->numeric()->visible(fn (Get $get) => $get('type') === 'past_paper'),
                Select::make('subject_id')->relationship('subject', 'name')->live()->preload(),
                Select::make('topic_id')->label('Topic')->searchable()
                    ->options(fn (Get $get) => Topic::query()->when($get('subject_id'), fn ($q, $s) => $q->where('subject_id', $s))->orderBy('name')->pluck('name', 'id')),
                Select::make('entry_test_id')->relationship('entryTest', 'short_name')->preload(),
                Textarea::make('description')->columnSpanFull(),
            ]),
            Section::make('Content')->schema([
                MarkdownEditor::make('body')->helperText('For notes and formula sheets written here (Markdown + $LaTeX$)'),
                FileUpload::make('file_path')->label('File (PDF slides, past paper, formula sheet)')
                    ->disk('local')->directory('library')->acceptedFileTypes(['application/pdf', 'image/*'])->maxSize(51200)
                    ->helperText('Stored privately; served through the API only to users with access'),
                TextInput::make('video_url')->url()->label('Lecture video URL (YouTube / Vimeo / storage)'),
            ]),
            Section::make()->columns(2)->schema([
                Toggle::make('is_published')->default(true),
                Toggle::make('is_sample')->label('Sample / seed content'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('title')->searchable()->weight('bold')->limit(50),
                TextColumn::make('type')->badge()->formatStateUsing(fn ($state) => LibraryItem::TYPES[$state] ?? $state),
                TextColumn::make('subject.name'),
                TextColumn::make('topic.name')->toggleable(),
                TextColumn::make('access')->badge()->color(fn ($state) => $state === 'pro' ? 'warning' : 'success'),
                IconColumn::make('file_path')->label('File')->boolean()->getStateUsing(fn ($record) => (bool) $record->file_path),
                IconColumn::make('is_sample')->boolean()->label('Sample'),
                IconColumn::make('is_published')->boolean(),
                TextColumn::make('views')->sortable(),
            ])
            ->filters([
                SelectFilter::make('type')->options(LibraryItem::TYPES),
                SelectFilter::make('access')->options(['free' => 'Free', 'pro' => 'Pro']),
                SelectFilter::make('subject')->relationship('subject', 'name'),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ListLibraryItems::route('/'), 'create' => CreateLibraryItem::route('/create'), 'edit' => EditLibraryItem::route('/{record}/edit')];
    }
}
