<?php

namespace App\Filament\Resources\Orders\Pages;

use App\Filament\Resources\Orders\OrderResource;
use App\Models\DeliveryArea;
use App\Models\DeliveryLocationConfirmation;
use App\Models\Order;
use App\Models\Rider;
use App\Services\DeliveryCoordinator;
use App\Services\OrderWorkflow;
use App\Services\Payments\PaymentService;
use App\Support\Money;
use App\Support\Phone;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;

/**
 * Order workflow actions. Each action is shown only to users with the right
 * permission AND re-checks that permission on the server when it runs; the
 * workflow service then enforces the allowed status transitions.
 */
class ViewOrder extends ViewRecord
{
    protected static string $resource = OrderResource::class;

    public function getTitle(): string
    {
        return 'Order #'.$this->record->order_number;
    }

    public function getSubheading(): ?string
    {
        /** @var Order $o */
        $o = $this->record;

        $location = in_array($o->status, ['pending_payment', 'awaiting_customer_care_confirmation', 'confirmed', 'processing', 'ready_for_dispatch'], true)
            && ! $o->locationConfirmed() ? ' Delivery location: '.(DeliveryLocationConfirmation::STATUSES[$o->locationStatus()] ?? 'not confirmed').'.' : '';

        return match ($o->status) {
            'pending_payment' => 'Not paid. Nothing should be prepared until ClickPesa payment is verified.',
            'awaiting_customer_care_confirmation' => 'Paid. Customer Care: contact the customer if needed, then confirm.',
            'confirmed' => 'Confirmed. Check stock and start preparing.',
            'processing' => 'Being prepared. Mark ready when packed.',
            'ready_for_dispatch' => $o->rider_id ? 'Packed. Waiting for the rider to collect.' : 'Packed. Assign a rider.',
            'out_for_delivery' => 'With the rider.',
            'delivered' => 'Delivered. Waiting for customer confirmation.',
            default => null,
        }.$location;
    }

    protected function getHeaderActions(): array
    {
        return [
            // ── Customer Care ──────────────────────────────────
            $this->step('confirm', 'Confirm order', 'confirmed', 'orders.care', Heroicon::OutlinedCheckBadge, 'success')
                ->visible(fn () => $this->is('awaiting_customer_care_confirmation') && $this->can('orders.care') && ! $this->record->flagged_at)
                ->modalDescription('Confirm that the customer, address and items are correct. The customer is emailed.'),

            Action::make('note')->label('Add note')->icon(Heroicon::OutlinedPencilSquare)->color('gray')
                ->visible(fn () => $this->can('orders.care') || $this->can('orders.manage'))
                ->schema([
                    Select::make('type')->options(['note' => 'Note', 'call' => 'Call made to customer'])->default('note')->required(),
                    Textarea::make('note')->required()->maxLength(1000)->rows(3),
                ])
                ->action(function (array $data) {
                    $this->guard(['orders.care', 'orders.manage']);
                    app(OrderWorkflow::class)->addNote($this->record, $data['note'], $data['type'], auth()->user());
                    $this->done('Note added');
                }),

            ActionGroup::make([
                Action::make('flag')->label('Flag an issue')->icon(Heroicon::OutlinedFlag)->color('danger')
                    ->visible(fn () => $this->can('orders.care') && ! $this->record->flagged_at && ! $this->is('completed', 'cancelled'))
                    ->schema([Textarea::make('reason')->label('What is wrong?')->required()->maxLength(250)])
                    ->action(function (array $data) {
                        $this->guard(['orders.care']);
                        app(OrderWorkflow::class)->flag($this->record, $data['reason'], auth()->user());
                        $this->done('Order flagged; staff were notified');
                    }),
                Action::make('escalate')->label('Escalate to admin')->icon(Heroicon::OutlinedArrowUpCircle)->color('warning')
                    ->visible(fn () => $this->can('orders.care') && ! $this->is('completed', 'cancelled'))
                    ->schema([Textarea::make('reason')->required()->maxLength(250)])
                    ->action(function (array $data) {
                        $this->guard(['orders.care']);
                        app(OrderWorkflow::class)->flag($this->record, $data['reason'], auth()->user(), escalate: true);
                        $this->done('Escalated');
                    }),
                Action::make('resolve')->label('Mark issue resolved')->icon(Heroicon::OutlinedCheck)->color('success')
                    ->visible(fn () => ($this->can('orders.care') || $this->can('orders.manage')) && $this->record->flagged_at)
                    ->schema([Textarea::make('note')->label('How was it resolved?')->required()->maxLength(250)])
                    ->action(function (array $data) {
                        $this->guard(['orders.care', 'orders.manage']);
                        app(OrderWorkflow::class)->resolveFlag($this->record, $data['note'], auth()->user());
                        $this->done('Issue resolved');
                    }),
                Action::make('recheckPayment')->label('Re-check payment with ClickPesa')->icon(Heroicon::OutlinedArrowPath)
                    ->visible(fn () => $this->is('pending_payment') && $this->can('orders.view') && app(PaymentService::class)->available())
                    ->action(function () {
                        $this->guard(['orders.view']);
                        $status = app(PaymentService::class)->verifyOrder($this->record);
                        $this->done('ClickPesa says: '.(Order::PAYMENT_STATUSES[$status] ?? $status));
                    }),
            ])->label('Issues')->icon(Heroicon::OutlinedEllipsisVertical)->button()->color('gray'),

            // ── Delivery location (Customer Care, by telephone) ─
            Action::make('callCustomer')
                ->label(fn () => $this->record->locationConfirmed() ? 'Call customer' : 'Call Customer to Confirm Location')
                ->icon(Heroicon::OutlinedPhone)->color('success')
                ->url(fn () => Phone::tel($this->record->customer_phone))
                ->visible(fn () => ($this->can('orders.care') || $this->can('orders.manage')) && Phone::tel($this->record->customer_phone)
                    && ! $this->is('completed', 'cancelled')),

            ActionGroup::make([
                Action::make('recordLocation')->label('Record location confirmation')->icon(Heroicon::OutlinedMapPin)
                    ->visible(fn () => ($this->can('orders.care') || $this->can('orders.manage')) && ! $this->is('out_for_delivery', 'delivered', 'completed', 'cancelled'))
                    ->modalDescription(fn () => 'Call '.$this->record->customer_name.' on '.$this->record->customer_phone.' and record what was agreed. The order cannot be dispatched until the location is confirmed.')
                    ->fillForm(function () {
                        $loc = $this->record->locationConfirmation;

                        return [
                            'status' => $loc && $loc->location_confirmation_status !== 'awaiting' ? $loc->location_confirmation_status : 'location_confirmed',
                            'confirmed_address' => $loc?->confirmed_address ?? trim(implode(', ', array_filter([$this->record->house_number, $this->record->street]))),
                            'delivery_area_id' => $loc?->delivery_area_id ?? $this->record->delivery_area_id,
                            'landmark' => $loc?->landmark ?? $this->record->landmark,
                            'additional_directions' => $loc?->additional_directions,
                            'alternative_contact_number' => $loc?->alternative_contact_number,
                            'contact_notes' => $loc?->contact_notes,
                            'confirmed_at' => now(),
                        ];
                    })
                    ->schema([
                        Select::make('status')->label('Result of the call')->required()->native(false)
                            ->options(collect(DeliveryLocationConfirmation::STATUSES)->except('awaiting')->all()),
                        TextInput::make('confirmed_address')->label('Confirmed address (street, house)')->maxLength(255)
                            ->required(fn ($get) => $get('status') === 'location_confirmed'),
                        Select::make('delivery_area_id')->label('District / ward')->native(false)->searchable()
                            ->options(fn () => DeliveryArea::orderBy('district')->orderBy('ward')->get()->mapWithKeys(fn (DeliveryArea $a) => [$a->id => $a->label()])->all()),
                        TextInput::make('landmark')->label('Nearby landmark')->maxLength(255),
                        Textarea::make('additional_directions')->label('Directions for the rider')->rows(2)->maxLength(1000),
                        TextInput::make('alternative_contact_number')->label('Alternative phone number (if given)')->tel()->maxLength(20)->rule(fn () => Phone::rule()),
                        Textarea::make('contact_notes')->label('Customer contact notes')->rows(2)->maxLength(1000),
                        DateTimePicker::make('confirmed_at')->label('Date and time of the call')->seconds(false)->maxDate(now()->addMinutes(5)),
                    ])
                    ->action(function (array $data) {
                        $this->guard(['orders.care', 'orders.manage']);
                        $this->run(fn () => app(DeliveryCoordinator::class)->recordConfirmation($this->record, $data, auth()->user()), 'Location record saved');
                    }),
                Action::make('requestLocation')->label('Email customer for location details')->icon(Heroicon::OutlinedEnvelope)
                    ->visible(fn () => ($this->can('orders.care') || $this->can('orders.manage')) && $this->record->customer_email
                        && ! $this->is('delivered', 'completed', 'cancelled'))
                    ->modalDescription(fn () => 'Sends an email to '.$this->record->customer_email.' with the order reference and the Customer Care contact details.')
                    ->schema([
                        CheckboxList::make('items')->label('Ask the customer for')->options(DeliveryCoordinator::REQUEST_ITEMS)
                            ->default(array_keys(DeliveryCoordinator::REQUEST_ITEMS))->columns(2),
                        Textarea::make('message')->label('Personal message (optional)')->rows(3)->maxLength(1000),
                    ])
                    ->action(function (array $data) {
                        $this->guard(['orders.care', 'orders.manage']);
                        $this->run(fn () => app(DeliveryCoordinator::class)->requestDetails($this->record, $data['items'] ?? [], $data['message'] ?? null, auth()->user()), 'Email sent to the customer');
                    }),
                Action::make('verifyGps')->label('Verify GPS location')->icon(Heroicon::OutlinedCheckBadge)
                    ->visible(fn () => ($this->can('orders.care') || $this->can('orders.manage')) && $this->record->currentGpsLocation
                        && ! $this->is('delivered', 'completed', 'cancelled'))
                    ->modalDescription(fn () => 'Check the pin on the map (GPS delivery location section). Accuracy: '
                        .($this->record->currentGpsLocation?->accuracy_m !== null ? '± '.number_format($this->record->currentGpsLocation->accuracy_m).' m' : 'not reported')
                        .'. Call '.$this->record->customer_name.' on '.$this->record->customer_phone.' if anything is unclear.')
                    ->fillForm(function () {
                        $loc = $this->record->locationConfirmation;
                        $pin = $this->record->currentGpsLocation;

                        return [
                            'decision' => 'approved',
                            'confirm_location' => true,
                            'confirmed_address' => $loc?->confirmed_address ?? trim(implode(', ', array_filter([$this->record->house_number, $this->record->street]))),
                            'delivery_area_id' => $loc?->delivery_area_id ?? $this->record->delivery_area_id,
                            'landmark' => $pin?->landmark ?? $loc?->landmark ?? $this->record->landmark,
                            'additional_directions' => $pin?->directions ?? $loc?->additional_directions,
                        ];
                    })
                    ->schema([
                        \Filament\Forms\Components\Radio::make('decision')->label('Decision')->required()->live()
                            ->options(['approved' => 'Approve — the pin is the right delivery place', 'rejected' => 'Reject — ask the customer to share again']),
                        \Filament\Forms\Components\Toggle::make('confirm_location')->label('Also mark the delivery location as confirmed (allows dispatch)')
                            ->visible(fn ($get) => $get('decision') === 'approved'),
                        TextInput::make('confirmed_address')->label('Confirmed address (street, house)')->maxLength(255)
                            ->visible(fn ($get) => $get('decision') === 'approved')
                            ->required(fn ($get) => $get('decision') === 'approved' && $get('confirm_location')),
                        Select::make('delivery_area_id')->label('District / ward')->native(false)->searchable()
                            ->visible(fn ($get) => $get('decision') === 'approved')
                            ->options(fn () => DeliveryArea::orderBy('district')->orderBy('ward')->get()->mapWithKeys(fn (DeliveryArea $a) => [$a->id => $a->label()])->all()),
                        TextInput::make('landmark')->label('Landmark')->maxLength(255)->visible(fn ($get) => $get('decision') === 'approved'),
                        Textarea::make('additional_directions')->label('Directions for the rider')->rows(2)->maxLength(1000)->visible(fn ($get) => $get('decision') === 'approved'),
                        Textarea::make('notes')->label(fn ($get) => $get('decision') === 'rejected' ? 'Message to the customer (why, what to do)' : 'Notes (optional)')
                            ->rows(2)->maxLength(1000)->required(fn ($get) => $get('decision') === 'rejected'),
                    ])
                    ->action(function (array $data) {
                        $this->guard(['orders.care', 'orders.manage']);
                        $pin = $this->record->currentGpsLocation;
                        abort_unless($pin, 404);
                        $this->run(fn () => app(\App\Services\GpsLocationService::class)->verify($pin, auth()->user(), $data['decision'], $data),
                            $data['decision'] === 'approved' ? 'GPS location verified' : 'Location rejected — the customer has been asked to share again');
                    }),
                Action::make('setGps')->label('Enter GPS coordinates')->icon(Heroicon::OutlinedMapPin)
                    ->visible(fn () => ($this->can('orders.care') || $this->can('orders.manage')) && ! $this->is('delivered', 'completed', 'cancelled'))
                    ->modalDescription('Use this when the customer gives you exact coordinates by phone. The point is saved as verified and replaces any earlier pin.')
                    ->schema([
                        TextInput::make('latitude')->label('Latitude (e.g. -6.7924)')->required()->numeric()->rule('between:-90,90'),
                        TextInput::make('longitude')->label('Longitude (e.g. 39.2083)')->required()->numeric()->rule('between:-180,180'),
                        TextInput::make('landmark')->label('Landmark')->maxLength(255),
                        Textarea::make('directions')->label('Directions for the rider')->rows(2)->maxLength(1000),
                    ])
                    ->action(function (array $data) {
                        $this->guard(['orders.care', 'orders.manage']);
                        $this->run(fn () => app(\App\Services\GpsLocationService::class)->share($this->record, auth()->user(), $data, 'care'), 'GPS location saved');
                    }),
            ])->label('Location')->icon(Heroicon::OutlinedMapPin)->button()->color('warning')
                ->visible(fn () => ($this->can('orders.care') || $this->can('orders.manage')) && ! $this->is('completed', 'cancelled')),

            // ── Fulfilment ─────────────────────────────────────
            $this->step('process', 'Start preparing', 'processing', ['orders.fulfil', 'orders.manage'], Heroicon::OutlinedArchiveBox)
                ->visible(fn () => $this->is('confirmed') && ($this->can('orders.fulfil') || $this->can('orders.manage')))
                ->modalDescription('Confirm the items are in stock and start picking.'),
            $this->step('ready', 'Ready for dispatch', 'ready_for_dispatch', ['orders.fulfil', 'orders.manage'], Heroicon::OutlinedCube)
                ->visible(fn () => $this->is('processing') && ($this->can('orders.fulfil') || $this->can('orders.manage'))),

            // ── Delivery ───────────────────────────────────────
            Action::make('assignRider')->label(fn () => $this->record->rider_id ? 'Reassign rider' : 'Assign rider')
                ->icon(Heroicon::OutlinedTruck)->color('primary')
                ->visible(fn () => $this->is('confirmed', 'processing', 'ready_for_dispatch') && $this->can('orders.manage'))
                ->schema([
                    Select::make('rider_id')->label('Rider')->required()->native(false)
                        ->options(fn () => Rider::active()->with('user')->get()->mapWithKeys(fn (Rider $r) => [$r->id => $r->name.' · '.$r->phone])->all())
                        ->default(fn () => $this->record->rider_id),
                ])
                ->action(function (array $data) {
                    $this->guard(['orders.manage']);
                    $this->run(fn () => app(OrderWorkflow::class)->assignRider($this->record, Rider::findOrFail($data['rider_id']), auth()->user()), 'Rider assigned');
                }),
            $this->step('dispatch', 'Mark out for delivery', 'out_for_delivery', 'orders.manage', Heroicon::OutlinedTruck)
                ->visible(fn () => $this->is('ready_for_dispatch') && $this->record->rider_id && $this->can('orders.manage'))
                ->modalDescription('Normally the rider does this from their dashboard. Stock is deducted now and the customer receives a delivery code.'),
            Action::make('delivered')->label('Mark delivered')->icon(Heroicon::OutlinedHomeModern)->color('success')
                ->visible(fn () => $this->is('out_for_delivery') && $this->can('orders.manage'))
                ->schema([Textarea::make('note')->label('Delivery note')->required()->maxLength(250)
                    ->helperText('Riders confirm with the customer\'s code; when an admin marks delivery, record how it was confirmed.')])
                ->action(function (array $data) {
                    $this->guard(['orders.manage']);
                    $this->run(fn () => app(OrderWorkflow::class)->transition($this->record, 'delivered', auth()->user(), 'Marked delivered by staff: '.$data['note'], ['note' => $data['note']]), 'Marked delivered');
                }),
            $this->step('complete', 'Complete order', 'completed', 'orders.manage', Heroicon::OutlinedCheckCircle, 'success')
                ->visible(fn () => $this->is('delivered') && $this->can('orders.manage'))
                ->modalDescription('Use when the customer has confirmed receipt by phone.'),

            // ── Cancellation & refunds ─────────────────────────
            Action::make('cancel')->label('Cancel order')->icon(Heroicon::OutlinedXCircle)->color('danger')
                ->visible(fn () => app(OrderWorkflow::class)->canTransition($this->record, 'cancelled') && $this->can('orders.manage'))
                ->modalDescription(fn () => $this->record->isPaid()
                    ? 'This order is PAID ('.Money::format($this->record->total).'). Cancelling releases the stock and records a pending refund that must be completed manually.'
                    : 'The order is not paid. Cancelling releases the reserved stock.')
                ->schema([Textarea::make('reason')->required()->maxLength(250)])
                ->action(function (array $data) {
                    $this->guard(['orders.manage']);
                    $this->run(fn () => app(OrderWorkflow::class)->transition($this->record, 'cancelled', auth()->user(), 'Cancelled by staff: '.$data['reason'], ['reason' => $data['reason']]), 'Order cancelled');
                }),
            Action::make('completeRefund')->label('Record refund paid')->icon(Heroicon::OutlinedBanknotes)->color('warning')
                ->visible(fn () => $this->record->refunds()->where('status', 'pending')->exists() && $this->can('refunds.manage'))
                ->modalDescription(fn () => 'Only complete this after the money has actually been returned to the customer ('
                    .Money::format((int) $this->record->refunds()->where('status', 'pending')->value('amount')).'). ClickPesa has no refund API, so record the transfer reference as proof.')
                ->schema([TextInput::make('provider_reference')->label('Refund transaction reference')->required()->maxLength(120)])
                ->action(function (array $data) {
                    $this->guard(['refunds.manage']);
                    $refund = $this->record->refunds()->where('status', 'pending')->firstOrFail();
                    $this->run(fn () => app(OrderWorkflow::class)->completeRefund($refund, $data['provider_reference'], auth()->user()), 'Refund recorded as completed');
                }),
        ];
    }

    private function step(string $name, string $label, string $to, string|array $permission, $icon, string $color = 'primary'): Action
    {
        return Action::make($name)->label($label)->icon($icon)->color($color)->requiresConfirmation()
            ->action(function () use ($to, $permission, $label) {
                $this->guard((array) $permission);
                $this->run(fn () => app(OrderWorkflow::class)->transition($this->record, $to, auth()->user()), $label.' — done');
            });
    }

    private function is(string ...$statuses): bool
    {
        return in_array($this->record->status, $statuses, true);
    }

    private function can(string $permission): bool
    {
        return (bool) auth()->user()?->can($permission);
    }

    /** Server-side permission check (never rely on hidden buttons). */
    private function guard(array $permissions): void
    {
        $user = auth()->user();
        abort_unless($user && $user->is_active && collect($permissions)->contains(fn ($p) => $user->can($p)), 403);
    }

    private function run(callable $fn, string $success): void
    {
        try {
            $fn();
        } catch (\DomainException $e) {
            Notification::make()->danger()->title($e->getMessage())->send();

            return;
        }
        $this->done($success);
    }

    private function done(string $message): void
    {
        Notification::make()->success()->title($message)->send();
        // Header actions are cached per request: reload so the right buttons show for the new status.
        $this->redirect(OrderResource::getUrl('view', ['record' => $this->record]));
    }
}
