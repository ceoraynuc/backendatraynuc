<?php

namespace App\Filament\Resources;

use App\Filament\Concerns\StaffOnly;
use App\Filament\Resources\EntryTestResource\Pages\CreateEntryTest;
use App\Filament\Resources\EntryTestResource\Pages\EditEntryTest;
use App\Filament\Resources\EntryTestResource\Pages\ListEntryTests;
use App\Models\EntryTest;
use App\Models\Subject;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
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
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class EntryTestResource extends Resource
{
    use StaffOnly;

    protected static ?string $model = EntryTest::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAcademicCap;

    protected static string|UnitEnum|null $navigationGroup = 'Exams';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'short_name';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Test')->columns(3)->schema([
                TextInput::make('name')->required()->columnSpan(2),
                TextInput::make('short_name')->required(),
                TextInput::make('slug')->required()->unique(ignoreRecord: true),
                TextInput::make('university')->required()->columnSpan(2),
                Textarea::make('description')->columnSpanFull(),
            ]),
            Section::make('University page')
                ->description('What students see when they pick this university: its official logo, the fields they can apply for (with the subjects each needs), and the admission rounds with test dates.')
                ->columns(2)->schema([
                    FileUpload::make('logo_path')->label('Official logo')->image()->disk('public')->directory('university-logos')
                        ->visibility('public')->maxSize(1024)->imageEditor()->helperText('Square PNG or SVG on a transparent or white background works best.'),
                    Repeater::make('rounds')->label('Admission rounds')->columns(2)->defaultItems(0)->reorderable()
                        ->schema([
                            TextInput::make('name')->required()->placeholder('Series 1')->maxLength(60),
                            DatePicker::make('test_date')->native(false)->displayFormat('d M Y')->format('Y-m-d'),
                        ])->itemLabel(fn (array $state) => $state['name'] ?? null),
                    Repeater::make('fields')->label('Fields of study')->columnSpanFull()->columns(3)->defaultItems(0)->reorderable()
                        ->schema([
                            TextInput::make('name')->required()->placeholder('Engineering')->maxLength(80),
                            Select::make('subjects')->multiple()->columnSpan(2)
                                ->options(fn () => Subject::query()->orderBy('name')->pluck('name', 'slug')->all())
                                ->helperText('Subjects this field is tested on.'),
                        ])->itemLabel(fn (array $state) => $state['name'] ?? null),
                ]),
            Section::make('Pattern')->description('Keep this in sync with the official notice each admission cycle.')->columns(4)->schema([
                TextInput::make('total_mcqs')->numeric()->required(),
                TextInput::make('duration_minutes')->numeric()->required()->suffix('min'),
                TextInput::make('marks_per_correct')->numeric()->default(1)->required(),
                TextInput::make('negative_marking')->numeric()->default(0)->helperText('Marks deducted per wrong answer'),
                Repeater::make('sections')->relationship()->orderColumn('sort_order')->columnSpanFull()->columns(6)
                    ->schema([
                        TextInput::make('name')->required()->columnSpan(2),
                        Select::make('subject_id')->relationship('subject', 'name')->label('Subject (question pool)'),
                        TextInput::make('mcq_count')->numeric()->required()->label('MCQs'),
                        TextInput::make('marks_per_correct')->numeric()->placeholder('test default'),
                        TextInput::make('negative_marking')->numeric()->placeholder('test default'),
                        TextInput::make('duration_minutes')->numeric()->label('Section timer (min)')->placeholder('none'),
                    ]),
            ]),
            Section::make('Sources')->columns(2)->schema([
                TextInput::make('official_url')->url(),
                Select::make('confidence')->options(['high' => 'High (official)', 'medium' => 'Medium (reputable secondary)', 'low' => 'Low (estimate)'])->required(),
                TagsInput::make('source_urls')->columnSpanFull(),
                Textarea::make('notes')->columnSpanFull()->rows(4),
                Toggle::make('is_active')->default(true),
                TextInput::make('sort_order')->numeric()->default(0),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                ImageColumn::make('logo_path')->disk('public')->label('Logo')->square()->size(36),
                TextColumn::make('short_name')->searchable()->sortable()->weight('bold'),
                TextColumn::make('university')->limit(40),
                TextColumn::make('total_mcqs')->label('MCQs'),
                TextColumn::make('duration_minutes')->suffix(' min')->label('Time'),
                TextColumn::make('negative_marking')->label('Negative'),
                TextColumn::make('sections_count')->counts('sections')->label('Sections'),
                TextColumn::make('confidence')->badge()->color(fn ($state) => match ($state) {
                    'high' => 'success', 'medium' => 'warning', default => 'danger'
                }),
                IconColumn::make('is_active')->boolean(),
                TextColumn::make('updated_at')->since()->label('Pattern updated'),
            ])
            ->defaultSort('sort_order')
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ListEntryTests::route('/'), 'create' => CreateEntryTest::route('/create'), 'edit' => EditEntryTest::route('/{record}/edit')];
    }
}
