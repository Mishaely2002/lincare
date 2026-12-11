<?php

namespace App\Filament\Pages;

use App\Filament\Resources\DailyReports\DailyReportResource;
use App\Filament\Resources\EmailLogs\EmailLogResource;
use App\Mail\NotificationTestMail;
use App\Models\EmailLog;
use App\Models\Setting;
use App\Services\AuditLogger;
use App\Services\EmailDispatcher;
use App\Services\Notifications\NotificationCatalog;
use App\Services\Notifications\NotificationCenter;
use App\Services\OrderNotifier;
use App\Services\Reports\DailyReportSender;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;
use UnitEnum;

/**
 * Email notification settings + monitoring (administrators with settings.manage).
 * SMTP credentials stay in .env and are never shown here.
 */
class EmailNotifications extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBellAlert;

    protected static string|UnitEnum|null $navigationGroup = 'Administration';

    protected static ?string $navigationLabel = 'Notifications';

    protected static ?string $title = 'Notifications (email + dashboard)';

    protected static ?int $navigationSort = 6;

    public ?array $data = [];

    private static function keys(): array
    {
        return array_merge(['management_report_emails', 'staff_alert_email', 'market_boss_email', 'notify_include_care_accounts'], array_keys(EmailDispatcher::TOGGLES), NotificationCatalog::settingKeys());
    }

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->can('settings.manage');
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
        $all = Setting::allValues();
        $state = ['management_report_emails' => $all['management_report_emails'] ?? null, 'staff_alert_email' => $all['staff_alert_email'] ?? null, 'market_boss_email' => $all['market_boss_email'] ?? null];
        foreach (NotificationCatalog::EVENTS as $type => $def) {
            foreach (['mail', 'database'] as $channel) {
                $key = NotificationCatalog::settingKey($type, $channel);
                $state[$key] = isset($all[$key]) ? filter_var($all[$key], FILTER_VALIDATE_BOOL) : $def[$channel];
            }
        }
        foreach (array_merge(['notify_include_care_accounts'], array_keys(EmailDispatcher::TOGGLES)) as $toggle) {
            $state[$toggle] = EmailDispatcher::enabled($toggle);
        }
        $this->form->fill($state);
    }

    private static function emailListRule(): \Closure
    {
        return fn () => function (string $attribute, $value, $fail) {
            foreach (array_filter(preg_split('/[,;\s]+/', (string) $value) ?: []) as $email) {
                if (! EmailDispatcher::cleanAddress($email)) {
                    $fail("“{$email}” is not a valid email address.");
                }
            }
        };
    }

    public function form(Schema $schema): Schema
    {
        $toggles = collect(EmailDispatcher::TOGGLES)->map(fn ($label, $key) => Toggle::make($key)->label($label))->values()->all();

        return $schema->statePath('data')->components([
            Section::make('Recipients')->columns(1)->schema([
                Textarea::make('management_report_emails')->label('Management / owner email(s) — daily report')->rows(2)->maxLength(1000)
                    ->placeholder('owner@example.com, manager@example.com')
                    ->helperText('One consolidated report per business day. Separate several addresses with commas. Empty = MANAGEMENT_REPORT_EMAILS from .env ('.(config('notifications.management_emails') ?: 'not set').').')
                    ->rule(self::emailListRule()),
                Toggle::make('notify_include_care_accounts')->label('Send Customer Care alerts to every active Customer Care staff account')
                    ->helperText('Recipients come from Administration → Users (role Customer Care, active). No addresses are hard-coded.'),
                TextInput::make('staff_alert_email')->label('Extra internal alert email(s)')->maxLength(500)
                    ->helperText('Also receive Customer Care / staff alerts (e.g. a shared operations inbox). Same setting as in Store settings.')
                    ->rule(self::emailListRule()),
            ]),
            Section::make('Market Boss')->schema([
                TextInput::make('market_boss_email')->label('Market Boss email(s)')->maxLength(500)
                    ->helperText('Receive completed sales, payment confirmations, delivery completions and financial alerts — in addition to active accounts with the Market Boss role.')
                    ->rule(self::emailListRule()),
            ]),
            Section::make('Notification channels per event')
                ->description('Every event is sent by the same engine on two channels: email and the dashboard bell (unread count, history). Switch each channel on or off. Customer telephone numbers in Customer Care and rider notifications are click-to-call links.')
                ->collapsible()->columns(2)
                ->schema(collect(NotificationCatalog::EVENTS)->map(fn ($def, $type) => Fieldset::make($def['label'])
                    ->columns(2)->schema([
                        Toggle::make(NotificationCatalog::settingKey($type, 'mail'))->label('Email'),
                        Toggle::make(NotificationCatalog::settingKey($type, 'database'))->label('Dashboard'),
                    ]))->values()->all()),
            Section::make('Email switches (older settings, still applied)')->description('Switch individual email types on or off. Riders always receive emails at the address on their own account; customers at their order email.')
                ->collapsible()->collapsed()->columns(2)->schema($toggles),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        $count = fn (string $status) => EmailLog::where('status', $status)->count();

        return $schema->components([
            Section::make('Email activity')->columns(['default' => 2, 'lg' => 5])->schema([
                TextEntry::make('total')->label('Total emails')->state(fn () => number_format(EmailLog::count())),
                TextEntry::make('sent')->label('Accepted by mail server')->state(fn () => number_format($count('sent')))->color('success'),
                TextEntry::make('failed')->label('Failed')->state(fn () => number_format($count('failed')))->color('danger')
                    ->url(EmailLogResource::getUrl('index', ['tableFilters' => ['status' => ['value' => 'failed']]])),
                TextEntry::make('queued')->label('Waiting in queue')->state(fn () => number_format($count('queued')))->color('warning')
                    ->helperText(fn () => 'Queue jobs: '.DB::table('jobs')->count().' · failed jobs: '.DB::table('failed_jobs')->count()),
                TextEntry::make('last')->label('Latest activity')
                    ->state(fn () => ($l = EmailLog::latest('id')->first()) ? $l->typeLabel().' → '.$l->recipient_email.' ('.$l->created_at->diffForHumans().')' : 'No emails yet'),
                TextEntry::make('care')->label('Customer Care recipients right now')->columnSpanFull()
                    ->state(fn () => implode(', ', OrderNotifier::staffRecipients()) ?: 'None — add Customer Care staff or an extra alert email'),
                TextEntry::make('boss')->label('Market Boss recipients right now')->columnSpanFull()
                    ->state(fn () => implode(', ', app(NotificationCenter::class)->marketBossEmails()) ?: 'None — add a Market Boss account or email below'),
                TextEntry::make('management')->label('Daily report recipients right now')->columnSpanFull()
                    ->state(fn () => implode(', ', DailyReportSender::recipients()) ?: 'None configured'),
                TextEntry::make('smtp')->label('Mail transport')->columnSpanFull()
                    ->state(fn () => strtoupper((string) config('mail.default')).' · '.(config('mail.mailers.smtp.host') ?: '—').' · from '.config('mail.from.address').' · queue: '.config('queue.default'))
                    ->helperText('Credentials are kept in .env and are never displayed.'),
            ]),
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('save')
                ->footer([Actions::make([Action::make('save')->label('Save email settings')->submit('save')])]),
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('testEmail')->label('Send test email')->icon(Heroicon::OutlinedPaperAirplane)
                ->schema([TextInput::make('email')->label('Send to')->email()->required()->default(fn () => auth()->user()?->email)])
                ->action(function (array $data) {
                    abort_unless(static::canAccess(), 403);
                    $log = app(EmailDispatcher::class)->queue(new NotificationTestMail(auth()->user()->name), $data['email'], 'test');
                    $log && $log->status !== 'failed'
                        ? Notification::make()->success()->title('Test email queued')->body('It is sent when the queue worker runs. Check the Email log for the result.')->send()
                        : Notification::make()->danger()->title('The test email could not be queued')->body($log?->error_message ?? 'Invalid address.')->send();
                }),
            Action::make('logs')->label('Email log')->icon(Heroicon::OutlinedEnvelope)->color('gray')->url(EmailLogResource::getUrl('index')),
            Action::make('reports')->label('Daily reports')->icon(Heroicon::OutlinedPresentationChartLine)->color('gray')->url(DailyReportResource::getUrl('index')),
        ];
    }

    public function save(): void
    {
        abort_unless(static::canAccess(), 403);

        $data = $this->form->getState();
        $before = collect(Setting::allValues())->only(self::keys())->all();
        $clean = collect($data)->only(self::keys())->map(function ($v, $k) {
            if (in_array($k, ['management_report_emails', 'staff_alert_email', 'market_boss_email'], true)) {
                return implode(', ', EmailDispatcher::parseList((string) $v)) ?: null;
            }

            return (bool) $v;
        })->all();

        Setting::put($clean);
        AuditLogger::log('settings.email_updated', null, $before, $clean);

        Notification::make()->success()->title('Email settings saved')->send();
    }
}
