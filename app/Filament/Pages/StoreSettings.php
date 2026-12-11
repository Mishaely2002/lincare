<?php

namespace App\Filament\Pages;

use App\Models\Setting;
use App\Services\AuditLogger;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/** Delivery charges, free-delivery threshold, payment window and support contacts. */
class StoreSettings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static string|UnitEnum|null $navigationGroup = 'Administration';

    protected static ?string $navigationLabel = 'Store settings';

    protected static ?string $title = 'Store settings';

    protected static ?int $navigationSort = 5;

    public ?array $data = [];

    private const KEYS = [
        'free_delivery_threshold', 'default_delivery_fee', 'payment_window_minutes',
        'support_phone', 'support_whatsapp', 'support_email', 'staff_alert_email',
        'delivery_hours', 'delivery_instructions', 'market_boss_email', 'require_location_confirmation',
    ];

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->can('settings.manage');
    }

    public function mount(): void
    {
        $all = Setting::allValues();
        $this->form->fill(collect(self::KEYS)->mapWithKeys(fn ($k) => [$k => $all[$k] ?? null])->all()
            + ['require_location_confirmation' => \App\Services\DeliveryCoordinator::confirmationRequired()]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Section::make('Delivery charges')->columns(2)->schema([
                TextInput::make('free_delivery_threshold')->label('Free delivery in Dar es Salaam when products total at least (TSh)')
                    ->integer()->required()->minValue(0)->maxValue(100000000),
                TextInput::make('default_delivery_fee')->label('Default delivery fee (TSh)')
                    ->integer()->required()->minValue(0)->maxValue(1000000)
                    ->helperText('Used for areas without their own fee (Delivery areas).'),
                TextInput::make('delivery_hours')->label('Delivery hours')->maxLength(120)->placeholder('e.g. Mon–Sat 8:00–20:00'),
                Textarea::make('delivery_instructions')->label('Delivery information shown at checkout')->maxLength(500)->rows(2),
            ]),
            Section::make('Delivery location confirmation')->schema([
                Toggle::make('require_location_confirmation')->label('Customer Care must confirm the delivery location by telephone before a rider is assigned or the order is marked ready for dispatch'),
            ]),
            Section::make('Payment')->schema([
                TextInput::make('payment_window_minutes')->label('Payment window (minutes)')->integer()->required()->minValue(10)->maxValue(1440)
                    ->helperText('Unpaid orders are cancelled and their stock released after this time.'),
            ]),
            Section::make('Customer Care & business contacts')->columns(2)
                ->description('Used in customer emails, order confirmations, location requests, delivery messages, the footer and checkout. Telephone numbers become click-to-call links. Leave blank to use the values from .env / config — nothing is invented.')
                ->schema([
                    TextInput::make('support_phone')->label('Customer Care telephone')->tel()->maxLength(20)->regex('/^\+?[0-9 ]{9,15}$/')->rule(fn () => \App\Support\Phone::rule()),
                    TextInput::make('support_whatsapp')->label('WhatsApp number')->tel()->maxLength(20)->regex('/^\+?[0-9 ]{9,15}$/'),
                    TextInput::make('support_email')->label('Customer Care email')->email()->maxLength(255),
                    TextInput::make('market_boss_email')->label('Market Boss email(s)')->maxLength(500)
                        ->helperText('Completed sales, payment, delivery and financial alerts. Separate several with commas.')
                        ->rule(fn () => function (string $attribute, $value, $fail) {
                            foreach (array_filter(array_map('trim', explode(',', (string) $value))) as $email) {
                                if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                                    $fail("“{$email}” is not a valid email address.");
                                }
                            }
                        }),
                    TextInput::make('staff_alert_email')->label('Internal alert email(s)')->maxLength(500)
                        ->helperText('Where staff notifications go (new paid orders, flagged issues, refunds). Separate several with commas.')
                        ->rule(fn () => function (string $attribute, $value, $fail) {
                            foreach (array_filter(array_map('trim', explode(',', (string) $value))) as $email) {
                                if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                                    $fail("“{$email}” is not a valid email address.");
                                }
                            }
                        }),
                ]),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('save')
                ->footer([Actions::make([Action::make('save')->label('Save settings')->submit('save')])]),
        ]);
    }

    public function save(): void
    {
        abort_unless(static::canAccess(), 403);

        $data = $this->form->getState();
        $before = collect(Setting::allValues())->only(self::KEYS)->all();

        Setting::put(collect($data)->only(self::KEYS)->map(fn ($v) => is_string($v) ? (trim($v) === '' ? null : trim($v)) : $v)->all());
        AuditLogger::log('settings.updated', null, $before, collect($data)->only(self::KEYS)->all());

        Notification::make()->success()->title('Settings saved')->send();
    }
}
