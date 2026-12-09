<?php

namespace App\Filament\Resources\Riders;

use App\Models\Rider;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rules\Password;
use UnitEnum;

/** Riders sign in on the storefront and land on /rider (their own deliveries only). */
class RiderResource extends Resource
{
    protected static ?string $model = Rider::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTruck;

    protected static string|UnitEnum|null $navigationGroup = 'Orders & delivery';

    protected static ?string $navigationLabel = 'Riders';

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('name')->label('Full name')->required()->maxLength(120)
                ->afterStateHydrated(fn (TextInput $c, ?Rider $record) => $c->state($record?->user?->name)),
            TextInput::make('email')->label('Sign-in email')->email()->required()->maxLength(255)
                ->afterStateHydrated(fn (TextInput $c, ?Rider $record) => $c->state($record?->user?->email))
                ->rule(fn (?Rider $record) => \Illuminate\Validation\Rule::unique('users', 'email')->ignore($record?->user_id)),
            TextInput::make('phone')->tel()->required()->maxLength(20)->regex('/^\+?[0-9 ]{9,15}$/'),
            TextInput::make('password')->password()->revealable()
                ->required(fn (string $operation) => $operation === 'create')
                ->rule(Password::defaults())
                ->helperText(fn (string $operation) => $operation === 'edit' ? 'Leave blank to keep the current password.' : 'The rider signs in at /login with this email and password.'),
            Select::make('vehicle')->options(['motorbike' => 'Motorbike', 'bicycle' => 'Bicycle', 'car' => 'Car', 'tricycle' => 'Bajaji / tricycle', 'on_foot' => 'On foot'])->default('motorbike')->required(),
            TextInput::make('plate_number')->maxLength(20),
            Toggle::make('is_active')->label('Active (can receive deliveries)')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('user')->withCount([
                'orders as active_orders_count' => fn (Builder $q) => $q->whereIn('status', ['confirmed', 'processing', 'ready_for_dispatch', 'out_for_delivery']),
                'orders as delivered_orders_count' => fn (Builder $q) => $q->whereIn('status', ['delivered', 'completed']),
            ]))
            ->columns([
                TextColumn::make('user.name')->label('Rider')->searchable()->weight('bold')->description(fn (Rider $r) => $r->user?->email),
                TextColumn::make('phone')->searchable(),
                TextColumn::make('vehicle')->formatStateUsing(fn ($state) => ucfirst(str_replace('_', ' ', $state)))
                    ->description(fn (Rider $r) => $r->plate_number),
                TextColumn::make('active_orders_count')->label('Active deliveries')->alignEnd(),
                TextColumn::make('delivered_orders_count')->label('Delivered')->alignEnd(),
                ToggleColumn::make('is_active')->label('Active'),
            ])
            ->recordActions([
                EditAction::make()->using(fn (Rider $record, array $data) => Pages\ManageRiders::saveRider($record, $data)),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageRiders::route('/')];
    }
}