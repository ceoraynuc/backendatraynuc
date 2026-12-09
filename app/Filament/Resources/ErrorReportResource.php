<?php

namespace App\Filament\Resources;

use App\Filament\Concerns\StaffOnly;
use App\Filament\Resources\ErrorReportResource\Pages\EditErrorReport;
use App\Filament\Resources\ErrorReportResource\Pages\ListErrorReports;
use App\Models\ErrorReport;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

class ErrorReportResource extends Resource
{
    use StaffOnly;

    protected static ?string $model = ErrorReport::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFlag;

    protected static string|UnitEnum|null $navigationGroup = 'Question bank';

    protected static ?int $navigationSort = 5;

    protected static ?string $navigationLabel = 'Error reports';

    public static function getNavigationBadge(): ?string
    {
        $n = ErrorReport::query()->where('status', 'open')->count();

        return $n ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Report')->schema([
                Text::make(fn (?ErrorReport $record) => 'Question #'.$record?->question_id.': '.$record?->question?->stem),
                Text::make(fn (?ErrorReport $record) => 'Reason: '.$record?->reason.' — '.($record?->message ?: 'no message')),
            ]),
            Select::make('status')->options(['open' => 'Open', 'resolved' => 'Resolved', 'dismissed' => 'Dismissed'])->required(),
            Textarea::make('admin_note'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('created_at')->since()->sortable(),
                TextColumn::make('question.stem')->limit(60)->label('Question')->searchable(),
                TextColumn::make('reason')->badge(),
                TextColumn::make('message')->limit(60),
                TextColumn::make('user.name')->label('Reported by'),
                TextColumn::make('status')->badge()->color(fn ($state) => match ($state) {
                    'open' => 'danger', 'resolved' => 'success', default => 'gray'
                }),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([SelectFilter::make('status')->options(['open' => 'Open', 'resolved' => 'Resolved', 'dismissed' => 'Dismissed'])->default('open')])
            ->recordActions([
                Action::make('question')->label('Edit question')->icon(Heroicon::OutlinedPencilSquare)
                    ->url(fn (ErrorReport $r) => QuestionResource::getUrl('edit', ['record' => $r->question_id])),
                Action::make('resolve')->icon(Heroicon::OutlinedCheck)->color('success')
                    ->visible(fn (ErrorReport $r) => $r->status === 'open')
                    ->action(fn (ErrorReport $r) => $r->update(['status' => 'resolved', 'resolved_by' => auth()->id(), 'resolved_at' => now()])),
                EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListErrorReports::route('/'), 'edit' => EditErrorReport::route('/{record}/edit')];
    }
}
