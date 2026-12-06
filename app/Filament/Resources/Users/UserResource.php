<?php

namespace App\Filament\Resources\Users;

use App\Enums\Role;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Resources\Users\Pages\ViewUser;
use App\Models\User;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Logins and roles (admin only). Staff get a role from the access matrix in App\Enums\Role.
 * Nobody can change their own roles or disable themselves, so an admin cannot lock the office out.
 */
class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserCircle;

    protected static string|UnitEnum|null $navigationGroup = 'Settings';

    protected static ?string $navigationLabel = 'Logins & roles';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'email';

    private static function changesOwnAccess(?User $record): bool
    {
        return $record !== null && auth()->user()?->can('changeAccess', $record) === false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columns(2)->schema([
                TextInput::make('name')->maxLength(255),
                TextInput::make('email')->label('E-mail')->email()->required()->unique(ignoreRecord: true),
                TextInput::make('password')->password()->revealable()
                    ->required(fn (string $operation) => $operation === 'create')
                    ->visible(fn (string $operation) => $operation === 'create')
                    ->minLength(12)
                    ->helperText('Staff can change it later with "Forgot password".'),
                Select::make('roles')->relationship('roles', 'name')->multiple()->preload()
                    ->getOptionLabelFromRecordUsing(fn ($record) => Role::from($record->name)->getLabel())
                    ->disabled(fn (?User $record) => self::changesOwnAccess($record))
                    ->helperText(fn (?User $record) => self::changesOwnAccess($record) ? 'You cannot change your own roles.' : 'What each role may do is listed in docs/access.md.'),
                Toggle::make('disabled_at')->label('Login disabled')
                    ->formatStateUsing(fn ($state) => $state !== null)
                    ->dehydrateStateUsing(fn ($state, ?User $record) => $state ? ($record->disabled_at ?? now()) : null)
                    ->disabled(fn (?User $record) => self::changesOwnAccess($record))
                    ->helperText('A disabled login can no longer open the staff panel.'),
            ]),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columns(3)->schema([
                TextEntry::make('email')->label('E-mail'),
                TextEntry::make('name')->placeholder('-'),
                TextEntry::make('roles.name')->label('Roles')->badge()
                    ->formatStateUsing(fn (string $state) => Role::from($state)->getLabel())->placeholder('none'),
                TextEntry::make('last_login_at')->label('Last login')->dateTime()->placeholder('never'),
                TextEntry::make('disabled_at')->label('Disabled since')->dateTime()->placeholder('active'),
                TextEntry::make('password_state')->label('Password')->badge()
                    ->state(fn (User $record) => $record->password === null ? 'Reset needed (old MD5 password)' : 'Set')
                    ->color(fn (string $state) => $state === 'Set' ? 'success' : 'warning'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('email')
            ->columns([
                TextColumn::make('email')->label('E-mail')->searchable()->sortable(),
                TextColumn::make('name')->searchable()->placeholder('-'),
                TextColumn::make('roles.name')->label('Roles')->badge()
                    ->formatStateUsing(fn (string $state) => Role::from($state)->getLabel()),
                TextColumn::make('last_login_at')->label('Last login')->since()->sortable()->placeholder('never'),
                IconColumn::make('password_set')->label('Password set')->boolean()->state(fn (User $record) => $record->password !== null),
                IconColumn::make('disabled')->label('Disabled')->boolean()->state(fn (User $record) => $record->disabled_at !== null)
                    ->trueColor('danger')->falseColor('gray'),
            ])
            ->filters([
                TernaryFilter::make('staff')->label('Staff')->default(true)
                    ->queries(
                        true: fn (Builder $query) => $query->whereHas('roles', fn (Builder $r) => $r->whereIn('name', self::staffRoleNames())),
                        false: fn (Builder $query) => $query->whereDoesntHave('roles', fn (Builder $r) => $r->whereIn('name', self::staffRoleNames())),
                        blank: fn (Builder $query) => $query,
                    ),
                SelectFilter::make('roles')->relationship('roles', 'name')->multiple()->preload()
                    ->getOptionLabelFromRecordUsing(fn ($record) => Role::from($record->name)->getLabel()),
                TernaryFilter::make('password')->label('Password set')->nullable(),
            ])
            ->recordActions([ViewAction::make(), EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListUsers::route('/'),
            'create' => CreateUser::route('/create'),
            'view' => ViewUser::route('/{record}'),
            'edit' => EditUser::route('/{record}/edit'),
        ];
    }

    /** @return list<string> */
    private static function staffRoleNames(): array
    {
        return array_map(fn (Role $r) => $r->value, Role::staff());
    }
}
