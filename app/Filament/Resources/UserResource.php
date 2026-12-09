<?php

namespace App\Filament\Resources;

use App\Filament\Concerns\AdminOnly;
use App\Filament\Resources\UserResource\Pages\CreateUser;
use App\Filament\Resources\UserResource\Pages\EditUser;
use App\Filament\Resources\UserResource\Pages\ListUsers;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Hash;
use UnitEnum;

class UserResource extends Resource
{
    use AdminOnly;

    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static string|UnitEnum|null $navigationGroup = 'Users & site';

    protected static ?int $navigationSort = 1;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Account')->columns(3)->schema([
                TextInput::make('name')->required(),
                TextInput::make('email')->email()->required()->unique(ignoreRecord: true),
                Select::make('role')->options(User::ROLES)->required()->default('student'),
                TextInput::make('password')->password()->revealable()
                    ->dehydrateStateUsing(fn ($state) => filled($state) ? Hash::make($state) : null)
                    ->dehydrated(fn ($state) => filled($state))
                    ->required(fn (string $operation) => $operation === 'create')
                    ->helperText('Leave empty to keep the current password'),
                DateTimePicker::make('email_verified_at'),
                Toggle::make('is_banned')->label('Suspended')->inline(false),
            ]),
            Section::make('Profile')->columns(3)->schema([
                TextInput::make('phone'),
                TextInput::make('city'),
                TextInput::make('class_level'),
                TagsInput::make('target_universities')->columnSpanFull(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('email')->searchable(),
                TextColumn::make('role')->badge()->color(fn ($state) => match ($state) {
                    'admin' => 'danger', 'editor' => 'warning', default => 'gray'
                }),
                TextColumn::make('city')->toggleable(),
                TextColumn::make('plan')->state(fn (User $r) => $r->currentPlan()?->name)->badge()->color(fn ($state) => $state === 'Pro' ? 'success' : 'gray'),
                IconColumn::make('email_verified_at')->boolean()->label('Verified')->getStateUsing(fn (User $r) => $r->email_verified_at !== null),
                TextColumn::make('current_streak')->label('Streak')->sortable(),
                TextColumn::make('attempts_count')->counts('attempts')->label('Attempts')->sortable(),
                TextColumn::make('created_at')->date()->sortable()->label('Joined'),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('role')->options(User::ROLES),
                TernaryFilter::make('email_verified_at')->nullable()->label('Email verified'),
            ])
            ->recordActions([
                Action::make('grant')->label('Grant plan')->icon(Heroicon::OutlinedGift)->color('success')
                    ->schema([
                        Select::make('plan_id')->options(Plan::query()->where('is_default', false)->pluck('name', 'id'))->required(),
                        TextInput::make('days')->numeric()->default(30)->required(),
                    ])
                    ->action(function (User $record, array $data) {
                        Subscription::query()->create([
                            'user_id' => $record->id, 'plan_id' => $data['plan_id'], 'status' => 'active',
                            'starts_at' => now(), 'ends_at' => now()->addDays((int) $data['days']),
                        ]);
                        Notification::make()->success()->title('Plan granted')->send();
                    }),
                EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListUsers::route('/'), 'create' => CreateUser::route('/create'), 'edit' => EditUser::route('/{record}/edit')];
    }
}
