<?php

namespace App\Filament\Resources;

use App\Filament\Concerns\StaffOnly;
use App\Filament\Resources\QuestionResource\Pages\CreateQuestion;
use App\Filament\Resources\QuestionResource\Pages\EditQuestion;
use App\Filament\Resources\QuestionResource\Pages\ImportQuestions;
use App\Filament\Resources\QuestionResource\Pages\ListQuestions;
use App\Models\Question;
use App\Models\Topic;
use BackedEnum;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\MarkdownEditor;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;
use UnitEnum;

class QuestionResource extends Resource
{
    use StaffOnly;

    protected static ?string $model = Question::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQuestionMarkCircle;

    protected static string|UnitEnum|null $navigationGroup = 'Question bank';

    protected static ?int $navigationSort = 3;

    protected static ?string $recordTitleAttribute = 'stem';

    public static function getNavigationBadge(): ?string
    {
        return (string) Question::query()->published()->count();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Classification')->columns(3)->schema([
                Select::make('subject_id')->relationship('subject', 'name')->required()->live()->preload()
                    ->afterStateUpdated(fn (Set $set) => $set('topic_id', null)),
                Select::make('topic_id')->label('Topic')->required()->searchable()
                    ->options(fn (Get $get) => Topic::query()->where('subject_id', $get('subject_id'))->orderBy('name')->pluck('name', 'id')),
                Select::make('difficulty')->options(Question::DIFFICULTIES)->default('medium')->required(),
                Select::make('entryTests')->relationship('entryTests', 'short_name')->multiple()->preload()
                    ->label('Exam mapping')->helperText('Which entry tests this question is typical for')->columnSpan(2),
                Select::make('status')->options(['published' => 'Published', 'draft' => 'Draft', 'archived' => 'Archived'])->default('published')->required(),
            ]),
            Section::make('Question')->schema([
                Textarea::make('stem')->required()->rows(4)->helperText('Use $...$ for inline LaTeX, e.g. $\\frac{1}{2}mv^2$'),
                FileUpload::make('image_path')->label('Image (optional)')->image()->disk('public')->directory('questions')->maxSize(2048),
                Repeater::make('options')->required()->minItems(2)->maxItems(5)->reorderable(false)
                    ->default([['key' => 'A', 'text' => ''], ['key' => 'B', 'text' => ''], ['key' => 'C', 'text' => ''], ['key' => 'D', 'text' => '']])
                    ->schema([
                        Grid::make(12)->schema([
                            Select::make('key')->options(array_combine(Question::KEYS, Question::KEYS))->required()->columnSpan(2),
                            TextInput::make('text')->required()->columnSpan(10),
                        ]),
                    ]),
                Grid::make(3)->schema([
                    Select::make('correct_option')->label('Correct answer')->options(array_combine(Question::KEYS, Question::KEYS))->required(),
                    Toggle::make('has_latex')->label('Contains LaTeX')->inline(false),
                    Toggle::make('is_sample')->label('Sample / seed content')->inline(false),
                ]),
                MarkdownEditor::make('explanation')->required()
                    ->helperText('Step-by-step explanation shown after answering. "Explain with Raynuc" shows this text instead of calling the AI, and still counts as one of the student\'s Raynuc requests.'),
                TagsInput::make('tags'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('id')->sortable(),
                TextColumn::make('stem')->limit(90)->searchable()->wrap()->width('32rem'),
                TextColumn::make('subject.name')->badge()->sortable(),
                TextColumn::make('topic.name')->toggleable(),
                TextColumn::make('difficulty')->badge()->color(fn ($state) => match ($state) {
                    'easy' => 'success', 'hard' => 'danger', default => 'warning'
                }),
                TextColumn::make('correct_option')->label('Key'),
                TextColumn::make('status')->badge()->color(fn ($state) => $state === 'published' ? 'success' : 'gray'),
                IconColumn::make('is_sample')->boolean()->label('Sample')->toggleable(isToggledHiddenByDefault: true),
                IconColumn::make('has_explanation')->label('Explained')->boolean()
                    ->state(fn (Question $r) => trim((string) $r->explanation) !== ''),
                TextColumn::make('accuracy')->label('Students correct')
                    ->state(fn (Question $r) => $r->times_answered ? round(100 * $r->times_correct / $r->times_answered).'% of '.$r->times_answered : '—')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('error_reports_count')->counts(['errorReports' => fn ($q) => $q->where('status', 'open')])->label('Open reports')->toggleable(),
            ])
            ->defaultSort('id', 'desc')
            ->filters([
                SelectFilter::make('subject')->relationship('subject', 'name'),
                SelectFilter::make('topic')->relationship('topic', 'name')->searchable(),
                SelectFilter::make('difficulty')->options(Question::DIFFICULTIES),
                SelectFilter::make('status')->options(['published' => 'Published', 'draft' => 'Draft', 'archived' => 'Archived']),
                SelectFilter::make('entryTests')->relationship('entryTests', 'short_name')->label('Exam'),
                TernaryFilter::make('is_sample')->label('Sample content'),
                TernaryFilter::make('has_explanation')->label('Explanation')
                    ->trueLabel('Has an explanation')->falseLabel('Missing an explanation')
                    ->queries(
                        true: fn ($q) => $q->whereNotNull('explanation')->where('explanation', '!=', ''),
                        false: fn ($q) => $q->where(fn ($w) => $w->whereNull('explanation')->orWhere('explanation', '')),
                    ),
            ])
            ->recordActions([EditAction::make()])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('publish')->icon(Heroicon::OutlinedEye)->action(fn (Collection $records) => $records->each->update(['status' => 'published'])),
                    BulkAction::make('draft')->label('Move to draft')->icon(Heroicon::OutlinedEyeSlash)->action(fn (Collection $records) => $records->each->update(['status' => 'draft'])),
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListQuestions::route('/'),
            'create' => CreateQuestion::route('/create'),
            'import' => ImportQuestions::route('/import'),
            'edit' => EditQuestion::route('/{record}/edit'),
        ];
    }
}
