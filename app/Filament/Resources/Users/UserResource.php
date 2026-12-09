<?php

namespace App\Filament\Resources\Users;

use App\Models\User;
use App\Support\Access;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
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
use Illuminate\Validation\Rules\Password;
use Spatie\Permission\Models\Role;
use UnitEnum;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static string|UnitEnum|null $navigationGroup = 'Administration';

    protected static ?string $navigationLabel = 'Users & roles';

    protected static ?int $navigationSort = 1;

    /** Roles the current user may grant. */
    public static function assignableRoles(): array
    {
        $labels = Access::roleLabels();
        $roles = Role::orderBy('id')->pluck('name')->all();
        if (! auth()->user()?->hasRole(Access::SUPER_ADMIN)) {
            $roles = array_diff($roles, [Access::SUPER_ADMIN]);
        }

        return collect($roles)->mapWithKeys(fn ($r) => [$r => $labels[$r] ?? $r])->all();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Section::make('Account')->columns(2)->columnSpanFull()->schema([
                TextInput::make('name')->required()->maxLength(255),
                TextInput::make('email')->email()->required()->maxLength(255)->unique(ignoreRecord: true),
                TextInput::make('phone')->tel()->maxLength(20),
                TextInput::make('password')->password()->revealable()
                    ->required(fn (string $operation) => $operation === 'create')
                    ->dehydrated(fn (?string $state) => filled($state))
                    ->rule(Password::defaults())
                    ->helperText(fn (string $operation) => $operation === 'edit' ? 'Leave blank to keep the current password.' : 'At least 8 characters with letters and numbers.'),
                Toggle::make('is_active')->label('Account active')->default(true)
                    ->disabled(fn (?User $record) => $record?->is(auth()->user()))
                    ->helperText('Inactive users cannot sign in.'),
            ]),
            Section::make('Roles')->columnSpanFull()->schema([
                CheckboxList::make('role_names')->hiddenLabel()->columns(3)
                    ->options(fn () => self::assignableRoles())
                    ->descriptions(fn () => collect(Access::rolePermissions())->map(fn ($p) => $p ? count($p).' permissions' : 'No admin access')->all())
                    ->afterStateHydrated(fn (CheckboxList $component, ?User $record) => $component->state($record?->getRoleNames()->all() ?? []))
                    ->dehydrated(false),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with('roles'))
            ->columns([
                TextColumn::make('name')->searchable()->sortable()->description(fn (User $u) => $u->email),
                TextColumn::make('phone')->placeholder('—'),
                TextColumn::make('roles.name')->label('Roles')->badge()
                    ->formatStateUsing(fn ($state) => Access::roleLabels()[$state] ?? $state),
                IconColumn::make('is_active')->label('Active')->boolean(),
                TextColumn::make('last_login_at')->label('Last sign-in')->since()->placeholder('Never')->sortable(),
                TextColumn::make('created_at')->label('Joined')->date('d M Y')->sortable()->toggleable(),
            ])
            ->filters([
                SelectFilter::make('roles')->relationship('roles', 'name')->preload()
                    ->getOptionLabelFromRecordUsing(fn (Role $r) => Access::roleLabels()[$r->name] ?? $r->name),
                TernaryFilter::make('is_active')->label('Active'),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListUsers::route('/'),
            'create' => Pages\CreateUser::route('/create'),
            'edit' => Pages\EditUser::route('/{record}/edit'),
        ];
    }
}
