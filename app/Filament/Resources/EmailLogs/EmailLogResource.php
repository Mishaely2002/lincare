<?php

namespace App\Filament\Resources\EmailLogs;

use App\Filament\Resources\Orders\OrderResource;
use App\Models\EmailLog;
use App\Services\AuditLogger;
use App\Services\EmailDispatcher;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Email activity: every queued business email with its SMTP outcome.
 * "Sent" = accepted by the mail server, not proof the recipient read it.
 */
class EmailLogResource extends Resource
{
    protected static ?string $model = EmailLog::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedEnvelope;

    protected static string|UnitEnum|null $navigationGroup = 'Administration';

    protected static ?string $navigationLabel = 'Email log';

    protected static ?int $navigationSort = 7;

    public static function statusColor(?string $status): string
    {
        return match ($status) {
            'sent' => 'success',
            'failed' => 'danger',
            default => 'warning',
        };
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextEntry::make('notification_type')->label('Type')->formatStateUsing(fn (EmailLog $r) => $r->typeLabel()),
            TextEntry::make('status')->badge()->color(fn ($state) => self::statusColor($state))
                ->formatStateUsing(fn ($state) => EmailLog::STATUSES[$state] ?? $state),
            TextEntry::make('recipient_email')->label('Recipient')->copyable(),
            TextEntry::make('subject')->placeholder('Set when the email is sent'),
            TextEntry::make('order.order_number')->label('Order')->placeholder('—'),
            TextEntry::make('reporting_date')->label('Report date')->date('d M Y')->placeholder('—'),
            TextEntry::make('attempts'),
            TextEntry::make('created_at')->label('Queued')->dateTime('d M Y H:i:s'),
            TextEntry::make('sent_at')->label('Accepted by mail server')->dateTime('d M Y H:i:s')->placeholder('—'),
            TextEntry::make('failed_at')->label('Failed')->dateTime('d M Y H:i:s')->placeholder('—'),
            TextEntry::make('error_message')->label('Error')->placeholder('—')->columnSpanFull(),
            TextEntry::make('retry_of_id')->label('Retry of log #')->placeholder('—'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with('order'))
            ->columns([
                TextColumn::make('created_at')->label('Queued')->dateTime('d M Y H:i')->sortable(),
                TextColumn::make('notification_type')->label('Type')->badge()->color('gray')
                    ->formatStateUsing(fn (EmailLog $r) => $r->typeLabel()),
                TextColumn::make('recipient_email')->label('Recipient')->searchable(),
                TextColumn::make('order.order_number')->label('Order')->placeholder('—')->searchable()
                    ->url(fn (EmailLog $r) => $r->order ? OrderResource::getUrl('view', ['record' => $r->order]) : null),
                TextColumn::make('reporting_date')->label('Report date')->date('d M Y')->placeholder('—')->toggleable(),
                TextColumn::make('status')->badge()->color(fn ($state) => self::statusColor($state))
                    ->formatStateUsing(fn ($state) => EmailLog::STATUSES[$state] ?? $state),
                TextColumn::make('attempts')->alignEnd(),
                TextColumn::make('error_message')->label('Error')->limit(50)->placeholder('—')->wrap()->toggleable(),
            ])
            ->filters([
                SelectFilter::make('status')->options(EmailLog::STATUSES),
                SelectFilter::make('notification_type')->label('Type')->options(EmailLog::TYPES),
            ])
            ->recordActions([
                ViewAction::make(),
                Action::make('preview')->label('Preview')->icon(Heroicon::OutlinedEye)->color('gray')
                    ->url(fn (EmailLog $r) => route('emails.preview', $r))->openUrlInNewTab(),
                Action::make('retry')->label('Retry')->icon(Heroicon::OutlinedArrowPath)->color('warning')
                    ->visible(fn (EmailLog $r) => $r->canRetry() && auth()->user()?->can('settings.manage'))
                    ->requiresConfirmation()
                    ->modalDescription('The email is rebuilt from current records and queued again as a new log entry.')
                    ->action(function (EmailLog $record) {
                        abort_unless(auth()->user()?->can('settings.manage'), 403);
                        $new = app(EmailDispatcher::class)->retry($record);
                        AuditLogger::log('email.retried', null, ['email_log_id' => $record->id], ['new_email_log_id' => $new?->id]);
                        $new
                            ? Notification::make()->success()->title('Email queued again')->send()
                            : Notification::make()->danger()->title('This email cannot be rebuilt (the related record is gone or no longer applies).')->send();
                    }),
            ]);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageEmailLogs::route('/')];
    }
}
