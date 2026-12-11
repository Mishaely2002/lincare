<?php

namespace App\Services\Notifications;

use App\Mail\DeliveryAssignmentMail;
use App\Mail\EventNotificationMail;
use App\Mail\OrderStatusMail;
use App\Mail\StaffOrderAlertMail;
use App\Models\DeliveryArea;
use App\Models\NotificationEvent;
use App\Models\Order;
use App\Models\Rider;
use App\Models\Setting;
use App\Models\User;
use App\Support\Contact;
use App\Support\Money;
use App\Support\Phone;
use Filament\Actions\Action;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Mail\Mailable;

/**
 * Builds the content of one event for one audience. The same content feeds
 * both channels (email + dashboard), so they always show the same facts.
 *
 * Privacy:
 * - customer telephone/address go only to Customer Care and the assigned rider
 * - Market Boss messages carry business figures, not customer contact details
 * - rider dashboard notifications store NO customer details: the rider pages
 *   show them live, and only while the order is still assigned to that rider
 */
class MessageBuilder
{
    /** Engine type → existing StaffOrderAlertMail event (Customer Care emails). */
    public const STAFF_MAIL_EVENTS = [
        'payment.received' => 'paid_order_needs_confirmation',
        'payment.late' => 'late_payment',
        'order.flagged' => 'flagged',
        'order.escalated' => 'escalated',
        'order.ready_for_dispatch' => 'ready_for_dispatch',
        'order.cancelled' => 'cancelled',
        'refund.recorded' => 'refund_recorded',
        'refund.completed' => 'refund_completed',
    ];

    /**
     * @return array{0: ?Mailable, 1: string} mailable + email-log type
     */
    public function mailable(NotificationEvent $event, string $audience, ?User $user): array
    {
        $order = $event->order;

        if ($audience === 'customer_care' && $order && isset(self::STAFF_MAIL_EVENTS[$event->type])) {
            return [new StaffOrderAlertMail($order, self::STAFF_MAIL_EVENTS[$event->type]), $event->type === 'payment.received' ? 'care_payment' : 'staff_alert'];
        }
        if ($event->type === 'rider.assigned' && $order?->rider) {
            return [new DeliveryAssignmentMail($order, $order->rider, 'assigned'), $event->value('reassigned') ? 'rider_reassigned' : 'rider_assigned'];
        }
        if ($event->type === 'rider.unassigned' && $order && ($previous = Rider::find($event->value('previous_rider_id')))) {
            return [new DeliveryAssignmentMail($order, $previous, 'removed'), 'rider_reassigned'];
        }
        if ($event->type === 'customer.order_update' && $order) {
            $sub = (string) $event->value('event');
            $type = match ($sub) {
                'payment_verified', 'payment_failed' => 'customer_payment',
                'out_for_delivery', 'delivered' => 'customer_delivery',
                default => 'customer_order',
            };

            return [new OrderStatusMail($order, $sub), $type];
        }

        return [new EventNotificationMail($event, $audience), $event->type];
    }

    /** Laravel database notification data in Filament's format (+ LinCare metadata under "lc"). */
    public function database(NotificationEvent $event, string $audience, User $user): array
    {
        $c = $this->content($event, $audience);

        $rows = [];
        foreach ($c['sections'] as $section) {
            foreach ($section['rows'] as $row) {
                if ($audience === 'rider' || count($rows) >= 8) {
                    break 2;                                  // riders: no stored customer details; others: keep it short
                }
                $rows[] = '<strong>'.e($row[0]).':</strong> '.e($row[1]);
            }
        }
        $body = e($c['summary']).($rows ? '<br>'.implode('<br>', $rows) : '');

        $actions = [];
        if ($c['action']) {
            $actions[] = Action::make('open')->label($c['action']['label'])->url($c['action']['url'])->button()->markAsRead();
        }
        if ($c['call'] && $audience !== 'rider') {
            $actions[] = Action::make('call')->label('Call '.$c['call']['display'])->url($c['call']['tel'])->color('success')->link();
        }

        $message = FilamentNotification::make()
            ->title($c['title'])
            ->body($body)
            ->icon($c['icon'])
            ->iconColor($c['color'])
            ->actions($actions)
            ->getDatabaseMessage();

        $message['lc'] = [
            'type' => $event->type,
            'event_id' => $event->id,
            'audience' => $audience,
            'order_id' => $event->order_id,
            'order_number' => $event->order?->order_number,
            'phone_tel' => $audience === 'rider' ? null : $c['call']['tel'] ?? null,
            'phone_display' => $audience === 'rider' ? null : $c['call']['display'] ?? null,
            'live_contact' => $audience === 'rider',
            'url' => $c['action']['url'] ?? null,
        ];

        return $message;
    }

    /**
     * @return array{title:string, eyebrow:string, greeting:?string, intro:string, summary:string,
     *     sections: list<array{heading:string, rows: list<array{0:string,1:string,2?:?string}>}>,
     *     call: ?array{label:string, tel:string, display:string}, action: ?array{label:string, url:string},
     *     note: ?string, icon:string, color:string, subject:string}
     */
    public function content(NotificationEvent $event, string $audience): array
    {
        $order = $event->order?->loadMissing(['items', 'locationConfirmation', 'rider.user', 'successfulPayment']);
        $customer = $event->subjectUser;
        $ref = $order ? ' – '.$order->order_number : '';

        $base = [
            'greeting' => match ($audience) {
                'customer_care' => 'Hello Customer Care Team,',
                'market_boss' => 'Hello,',
                'customer' => 'Hello '.($order?->customer_name ?? $customer?->name ?? 'there').',',
                default => null,
            },
            'note' => in_array($audience, ['customer_care', 'market_boss'], true)
                ? 'Links open the LinCare admin dashboard and require a staff sign-in.' : null,
            'icon' => 'heroicon-o-bell-alert',
            'color' => 'primary',
            'call' => null,
            'action' => $order && in_array($audience, ['customer_care', 'market_boss'], true)
                ? ['label' => 'Open order in dashboard', 'url' => $this->adminOrderUrl($order)] : null,
        ];

        $c = match ($event->type) {
            'customer.registered' => [
                'title' => 'New customer registration',
                'eyebrow' => 'Customer Care · New customer',
                'intro' => 'A new customer has created a LinCare account.',
                'summary' => ($customer?->name ?? 'A customer').' registered.',
                'sections' => [$this->customerSection(null, $customer, ['Registered' => $this->when($customer?->created_at)])],
                'call' => $this->call($customer?->phone, 'Call customer'),
                'icon' => 'heroicon-o-user-plus', 'color' => 'success',
            ],
            'cart.activity' => [
                'title' => 'Cart activity',
                'eyebrow' => 'Customer Care · Cart activity',
                'intro' => 'A signed-in customer is adding products to their cart.',
                'summary' => ($customer?->name ?? 'A customer').' added '.$event->value('product', 'a product').' to their cart.',
                'sections' => [
                    $this->customerSection(null, $customer),
                    ['heading' => 'Cart', 'rows' => array_values(array_filter([
                        ['Product added', $event->value('product', '—').' × '.$event->value('quantity', 1)],
                        ($cart = $this->cartSummary($customer)) ? ['Cart now', $cart] : null,
                    ]))],
                ],
                'call' => $this->call($customer?->phone, 'Call customer'),
                'icon' => 'heroicon-o-shopping-cart',
            ],
            'checkout.started' => [
                'title' => 'Customer started checkout',
                'eyebrow' => 'Customer Care · Checkout',
                'intro' => 'A customer entered their delivery details and is reviewing the order before paying.',
                'summary' => ($customer?->name ?? 'A customer').' is at checkout ('.Money::format((int) $event->value('subtotal')).').',
                'sections' => [
                    $this->customerSection(null, $customer, ['Telephone given' => $event->value('phone')], $event->value('phone')),
                    ['heading' => 'Checkout', 'rows' => [
                        ['Delivery area', DeliveryArea::find($event->value('delivery_area_id'))?->label() ?? '—'],
                        ['Street / area', $event->value('street') ?: '—'],
                        ['Products total', Money::format((int) $event->value('subtotal'))],
                        ['Delivery', $event->value('free_delivery') ? 'Free delivery' : Money::format((int) $event->value('delivery_fee'))],
                    ]],
                ],
                'call' => $this->call($event->value('phone') ?: $customer?->phone, 'Call customer'),
                'icon' => 'heroicon-o-credit-card',
            ],
            'order.placed' => [
                'title' => 'New order — confirm the delivery location',
                'subject' => 'New Order – Confirm Delivery Location'.$ref,
                'eyebrow' => 'Customer Care · Order #'.$order?->order_number,
                'intro' => 'A customer has placed an order. Please call the customer to confirm the exact delivery location, nearby landmarks and directions, then record it in the dashboard. The order cannot be dispatched until the location is confirmed.',
                'summary' => 'Order #'.$order?->order_number.' by '.$order?->customer_name.' — location awaiting confirmation.',
                'sections' => [
                    $this->customerSection($order, null),
                    $this->addressSection($order),
                    $this->eligibilitySection($order),
                ],
                'call' => $this->call($order?->customer_phone, 'Call Customer to Confirm Location'),
                'action' => $order ? ['label' => 'Record location confirmation', 'url' => $this->adminOrderUrl($order)] : null,
                'icon' => 'heroicon-o-map-pin', 'color' => 'warning',
            ],
            'order.free_delivery' => [
                'title' => 'Order qualifies for free delivery',
                'eyebrow' => 'Customer Care · Order #'.$order?->order_number,
                'intro' => 'This order reached the free-delivery threshold for its delivery area.',
                'summary' => 'Order #'.$order?->order_number.' qualifies for free delivery.',
                'sections' => [$this->customerSection($order, null), $this->eligibilitySection($order)],
                'call' => $this->call($order?->customer_phone, 'Call customer'),
                'icon' => 'heroicon-o-gift', 'color' => 'success',
            ],
            'delivery.issue' => $this->issueContent($event, $order),
            'order.delivered' => [
                'title' => 'Delivery completed',
                'subject' => 'Delivery Completed'.$ref,
                'eyebrow' => 'Market Boss · Delivery report',
                'intro' => 'An order has been delivered to the customer.',
                'summary' => 'Order #'.$order?->order_number.' delivered ('.Money::format((int) $order?->total).').',
                'sections' => [$this->salesSection($order, [
                    'Delivered' => $this->when($order?->delivered_at),
                    'Rider' => $order?->rider?->name,
                    'Area' => $order ? trim($order->ward.', '.$order->district, ', ') : null,
                ])],
                'icon' => 'heroicon-o-truck', 'color' => 'success',
            ],
            'order.completed' => [
                'title' => 'Sale completed',
                'subject' => 'Sale Completed'.$ref,
                'eyebrow' => 'Market Boss · Completed sale',
                'intro' => 'An order has been completed: paid, delivered and confirmed.',
                'summary' => 'Sale #'.$order?->order_number.' completed — '.Money::format((int) $order?->total).'.',
                'sections' => [$this->salesSection($order, ['Completed' => $this->when($order?->completed_at)])],
                'icon' => 'heroicon-o-banknotes', 'color' => 'success',
            ],
            'rider.assigned' => [
                'title' => 'New delivery assigned',
                'eyebrow' => 'Rider · Order #'.$order?->order_number,
                'intro' => 'A delivery has been assigned to you. Open it to see the customer, call them and confirm the location.',
                'summary' => 'Order #'.$order?->order_number.' · '.trim(($order?->ward).', '.($order?->district), ', '),
                'sections' => [],
                'action' => $order ? ['label' => 'Open delivery', 'url' => route('rider.show', $order)] : null,
                'icon' => 'heroicon-o-truck',
            ],
            'rider.unassigned' => [
                'title' => 'Delivery reassigned',
                'eyebrow' => 'Rider · Order #'.$order?->order_number,
                'intro' => 'This order was reassigned to another rider and removed from your deliveries.',
                'summary' => 'Order #'.$order?->order_number.' was reassigned to another rider. You no longer need to deliver it.',
                'sections' => [],
                'action' => ['label' => 'My deliveries', 'url' => route('rider.index')],
                'icon' => 'heroicon-o-arrow-path', 'color' => 'gray',
            ],
            'customer.order_update' => $this->customerUpdate($event, $order),
            'location.request' => $this->locationRequest($event, $order),
            'location.gps_shared', 'location.live_started', 'location.gps_verified', 'location.gps_rejected' => $this->gpsContent($event, $order, $audience),
            default => $this->orderAlert($event, $order, $audience),
        };

        $c = array_merge($base, $c);
        $c['subject'] ??= $c['title'].$ref;

        return $c;
    }

    // ── Event-specific content ───────────────────────────────────

    private function orderAlert(NotificationEvent $event, ?Order $order, string $audience): array
    {
        $title = StaffOrderAlertMail::EVENTS[self::STAFF_MAIL_EVENTS[$event->type] ?? ''] ?? NotificationCatalog::label($event->type);
        if ($event->type === 'payment.received' && $audience === 'market_boss') {
            $title = 'Payment confirmed';
        }
        $payment = $order?->successfulPayment;

        if ($audience === 'market_boss') {
            $extra = match ($event->type) {
                'payment.received' => [
                    'Amount paid' => Money::format((int) ($payment?->collected_amount ?? $payment?->amount ?? $order?->total)),
                    'Payment method' => 'ClickPesa'.($payment?->channel ? ' · '.$payment->channel : ''),
                    'Reference' => $payment?->reference,
                    'Verified' => $this->when($payment?->verified_at ?? $order?->paid_at),
                ],
                'refund.recorded', 'refund.completed' => [
                    'Refund amount' => Money::format((int) $order?->refunds()->latest('id')->value('amount')),
                    'Reason' => $order?->refunds()->latest('id')->value('reason'),
                ],
                default => ['Reason' => $order?->cancel_reason],
            };

            return [
                'title' => $title,
                'eyebrow' => 'Market Boss · Financial alert',
                'intro' => match ($event->type) {
                    'payment.received' => 'A customer payment was verified by ClickPesa.',
                    'order.cancelled' => 'An order was cancelled.',
                    default => 'A refund was recorded for an order.',
                },
                'summary' => $title.' — order #'.$order?->order_number.' ('.Money::format((int) $order?->total).').',
                'sections' => [$this->salesSection($order, $extra)],
                'icon' => $event->type === 'payment.received' ? 'heroicon-o-banknotes' : 'heroicon-o-exclamation-triangle',
                'color' => $event->type === 'payment.received' ? 'success' : 'danger',
            ];
        }

        $extra = $event->type === 'payment.received' ? [
            'Amount paid' => Money::format((int) ($payment?->collected_amount ?? $payment?->amount ?? $order?->total)),
            'Reference' => $payment?->reference,
        ] : array_filter([
            'Status' => $order?->statusLabel(),
            'Issue' => $order?->flag_reason,
            'Cancel reason' => $order?->cancel_reason,
        ]);

        return [
            'title' => $title,
            'eyebrow' => 'Customer Care · Order #'.$order?->order_number,
            'intro' => $title.'.',
            'summary' => $title.' — order #'.$order?->order_number.' ('.$order?->customer_name.').',
            'sections' => [$this->customerSection($order, null, $extra)],
            'call' => $this->call($order?->customer_phone, 'Call customer'),
            'icon' => $event->type === 'payment.received' ? 'heroicon-o-banknotes' : 'heroicon-o-flag',
            'color' => in_array($event->type, ['order.flagged', 'order.escalated', 'order.cancelled', 'refund.recorded'], true) ? 'danger' : 'primary',
        ];
    }

    private function issueContent(NotificationEvent $event, ?Order $order): array
    {
        $reason = NotificationCatalog::ISSUES[$event->value('reason')] ?? 'Delivery problem';
        $rider = Rider::with('user')->find($event->value('rider_id'));

        return [
            'title' => 'Rider report: '.$reason,
            'subject' => 'Delivery Problem: '.$reason.($order ? ' – '.$order->order_number : ''),
            'eyebrow' => 'Customer Care · Delivery coordination',
            'intro' => 'The rider needs help with this delivery. Please contact the customer, update the location record and tell the rider.',
            'summary' => $reason.' — order #'.$order?->order_number.($rider ? ' (rider '.$rider->name.')' : '').'.',
            'sections' => [
                ['heading' => 'Rider report', 'rows' => array_values(array_filter([
                    ['Problem', $reason],
                    $event->value('notes') ? ['Rider notes', (string) $event->value('notes')] : null,
                    $rider ? ['Rider', $rider->name] : null,
                    $rider ? $this->phoneRow('Rider telephone', $rider->phone) : null,
                ]))],
                $this->customerSection($order, null),
                $this->addressSection($order),
            ],
            'call' => $this->call($order?->customer_phone, 'Call customer'),
            'icon' => 'heroicon-o-exclamation-triangle', 'color' => 'danger',
        ];
    }

    private function customerUpdate(NotificationEvent $event, ?Order $order): array
    {
        [, $heading, $body] = OrderStatusMail::EVENTS[$event->value('event')] ?? [null, 'Order update', 'Your order status changed.'];

        return [
            'title' => $heading,
            'eyebrow' => 'Order #'.$order?->order_number,
            'intro' => $body,
            'summary' => $body,
            'sections' => [],
            'action' => $order ? ['label' => 'View my order', 'url' => route('account.orders.show', $order)] : null,
            'icon' => 'heroicon-o-shopping-bag',
        ];
    }

    private function locationRequest(NotificationEvent $event, ?Order $order): array
    {
        $labels = [
            'exact_location' => 'Your exact location',
            'landmark' => 'A nearby landmark',
            'building' => 'House or building identification (number, colour, gate)',
            'directions' => 'Directions for the rider',
        ];
        $asked = array_values(array_intersect_key($labels, array_flip((array) $event->value('items', []))));
        $carePhone = Contact::phone();
        $careEmail = Contact::email();

        return [
            'title' => 'Help us find you for delivery',
            'subject' => 'Delivery Location Details Needed – Order '.$order?->order_number,
            'eyebrow' => 'Order #'.$order?->order_number,
            'intro' => 'Thank you for your order. To deliver it without delay, our Customer Care team needs a few more details about your location.',
            'summary' => 'Customer Care needs more delivery details for order #'.$order?->order_number.'.',
            'sections' => array_values(array_filter([
                $asked ? ['heading' => 'Please send us', 'rows' => array_map(fn ($l) => ['•', $l], $asked)] : null,
                $event->value('message') ? ['heading' => 'Message from Customer Care', 'rows' => [['', (string) $event->value('message')]]] : null,
                ['heading' => 'Address we have', 'rows' => [['Address', $order ? implode(', ', $order->addressLines()) : '—']]],
                ['heading' => 'Contact Customer Care', 'rows' => array_values(array_filter([
                    $carePhone ? $this->phoneRow('Telephone', $carePhone) : null,
                    $careEmail ? ['Email', $careEmail, 'mailto:'.$careEmail] : null,
                    ['Order reference', (string) $order?->order_number],
                ]))],
            ])),
            'call' => $this->call($carePhone, 'Call Customer Care'),
            'action' => $order ? ['label' => 'View my order', 'url' => route('account.orders.show', $order)] : null,
            'note' => 'You can reply by calling Customer Care, or answer this email.',
            'icon' => 'heroicon-o-map-pin', 'color' => 'warning',
        ];
    }

    /** GPS events. Coordinates are never written into emails or notification texts — the links open the secured map. */
    private function gpsContent(NotificationEvent $event, ?Order $order, string $audience): array
    {
        $pin = \App\Models\DeliveryGpsLocation::find($event->value('gps_location_id'));
        $accuracy = $pin?->accuracy_m !== null ? '± '.number_format($pin->accuracy_m).' m' : 'not reported';
        $riderLink = $order ? ['label' => 'Open delivery map', 'url' => route('rider.show', $order)] : null;
        $customerLink = $order ? ['label' => 'View my order', 'url' => route('account.orders.show', $order)] : null;
        $ref = (string) $order?->order_number;

        return match ($event->type) {
            'location.gps_shared' => [
                'title' => 'Customer shared a GPS delivery location',
                'eyebrow' => $audience === 'rider' ? 'Delivery · Order #'.$ref : 'Customer Care · Location verification',
                'intro' => $audience === 'rider'
                    ? 'The customer shared their location on the map. Open your delivery page to see it and start navigation.'
                    : 'The customer shared their GPS location. Check it on the map, call the customer if needed, then approve or reject it.',
                'summary' => ($order?->customer_name ?? 'The customer').' shared a GPS location for order #'.$ref.' (accuracy '.$accuracy.').',
                'sections' => $audience === 'rider' ? [] : [
                    $this->customerSection($order, null),
                    ['heading' => 'Shared location', 'rows' => array_values(array_filter([
                        ['Accuracy', $accuracy],
                        $pin?->landmark ? ['Landmark', $pin->landmark] : null,
                        $pin?->directions ? ['Directions', $pin->directions] : null,
                        ['Shared', $this->when($pin?->created_at)],
                        ['Map', 'Open the order in the dashboard (staff sign-in required)'],
                    ]))],
                ],
                'call' => $this->call($order?->customer_phone, 'Call customer'),
                'action' => $audience === 'rider' ? $riderLink : ($order ? ['label' => 'Verify on the map', 'url' => $this->adminOrderUrl($order)] : null),
                'icon' => 'heroicon-o-map-pin', 'color' => 'warning',
            ],
            'location.live_started' => [
                'title' => 'Customer is sharing live location',
                'eyebrow' => 'Order #'.$ref,
                'intro' => 'The customer turned on live location sharing. Your map updates automatically while they keep their page open.',
                'summary' => ($order?->customer_name ?? 'The customer').' is sharing live location for order #'.$ref.'.',
                'sections' => [],
                'call' => $audience === 'rider' ? null : $this->call($order?->customer_phone, 'Call customer'),
                'action' => $audience === 'rider' ? $riderLink : ($order ? ['label' => 'Open order', 'url' => $this->adminOrderUrl($order)] : null),
                'icon' => 'heroicon-o-signal', 'color' => 'success',
            ],
            'location.gps_verified' => [
                'title' => $audience === 'rider' ? 'Delivery location verified' : 'Your delivery location is confirmed',
                'eyebrow' => 'Order #'.$ref,
                'intro' => $audience === 'rider'
                    ? 'Customer Care verified the customer\'s GPS location. Open your delivery page for navigation.'
                    : 'Thank you! Customer Care checked the location you shared and the rider will use it for your delivery.',
                'summary' => 'GPS delivery location verified for order #'.$ref.'.',
                'sections' => [],
                'action' => $audience === 'rider' ? $riderLink : $customerLink,
                'icon' => 'heroicon-o-check-badge', 'color' => 'success',
            ],
            'location.gps_rejected' => [
                'title' => 'Please share your delivery location again',
                'subject' => 'Please Share Your Delivery Location Again – Order '.$ref,
                'eyebrow' => 'Order #'.$ref,
                'intro' => 'Customer Care could not use the location you shared for this order. Please open your order and press "Share my location" again from where you want to receive it.',
                'summary' => 'Customer Care needs a new location for order #'.$ref.'.',
                'sections' => array_values(array_filter([
                    $event->value('notes') ? ['heading' => 'Message from Customer Care', 'rows' => [['', (string) $event->value('notes')]]] : null,
                    ['heading' => 'Contact Customer Care', 'rows' => array_values(array_filter([
                        ($p = Contact::phone()) ? $this->phoneRow('Telephone', $p) : null,
                        ($m = Contact::email()) ? ['Email', $m, 'mailto:'.$m] : null,
                        ['Order reference', $ref],
                    ]))],
                ])),
                'call' => $this->call(Contact::phone(), 'Call Customer Care'),
                'action' => $customerLink ? ['label' => 'Share my location', 'url' => $customerLink['url'].'#gps'] : null,
                'icon' => 'heroicon-o-map-pin', 'color' => 'warning',
            ],
        };
    }

    // ── Sections ─────────────────────────────────────────────────

    /** @param array<string, ?string> $extra */
    private function customerSection(?Order $order, ?User $user, array $extra = [], ?string $phoneOverride = null): array
    {
        $phone = $phoneOverride ?: ($order?->customer_phone ?? $user?->phone);
        $email = $order?->customer_email ?? $user?->email;
        $rows = [
            ['Customer name', $order?->customer_name ?? $user?->name ?? '—'],
            $this->phoneRow('Telephone', $phone),
            $email ? ['Email', $email, 'mailto:'.$email] : ['Email', '—'],
        ];
        if ($order) {
            $rows[] = ['Order reference', $order->order_number];
        }
        foreach ($extra as $label => $value) {
            if (filled($value) && $label !== 'Telephone given') {
                $rows[] = [$label, (string) $value];
            }
        }

        return ['heading' => 'Customer', 'rows' => $rows];
    }

    private function addressSection(?Order $order): array
    {
        if (! $order) {
            return ['heading' => 'Delivery address', 'rows' => [['Address', '—']]];
        }
        $loc = $order->locationConfirmation;

        return ['heading' => 'Delivery address', 'rows' => array_values(array_filter([
            ['Region', $order->region ?: '—'],
            ['District', $order->district ?: '—'],
            ['Ward', $order->ward ?: '—'],
            ['Street / area', $order->street ?: '—'],
            $order->house_number ? ['House number', $order->house_number] : null,
            $order->landmark ? ['Landmark', $order->landmark] : null,
            $order->delivery_instructions ? ['Instructions', $order->delivery_instructions] : null,
            ['Location status', $loc?->statusLabel() ?? 'Awaiting Location Confirmation'],
        ]))];
    }

    private function eligibilitySection(?Order $order): array
    {
        if (! $order) {
            return ['heading' => 'Delivery', 'rows' => []];
        }
        $snap = $order->pricing_snapshot ?? [];
        $free = (bool) ($snap['free_delivery'] ?? $order->delivery_fee === 0);

        return ['heading' => 'Delivery eligibility', 'rows' => array_values(array_filter([
            ['Delivery area', $order->deliveryArea?->is_active === false ? 'Area no longer active — check with the customer' : 'Served area'],
            ['Products total', Money::format($order->subtotal)],
            ['Delivery fee', $free ? 'Free delivery' : Money::format($order->delivery_fee)],
            $free ? ['Free delivery', 'Qualifies (products total at least '.Money::format((int) ($snap['threshold'] ?? Setting::int('free_delivery_threshold'))).' in '.$order->region.')'] : null,
            ['Order total', Money::format($order->total)],
            ['Payment', $order->paymentLabel()],
        ]))];
    }

    /** @param array<string, ?string> $extra */
    private function salesSection(?Order $order, array $extra = []): array
    {
        $rows = [
            ['Order reference', (string) $order?->order_number],
            ['Order total', Money::format((int) $order?->total)],
            ['Items', (string) $order?->items->sum('quantity')],
        ];
        foreach ($extra as $label => $value) {
            if (filled($value)) {
                $rows[] = [$label, (string) $value];
            }
        }

        return ['heading' => 'Sale', 'rows' => $rows];
    }

    // ── Helpers ──────────────────────────────────────────────────

    /** @return array{0:string,1:string,2:?string} */
    private function phoneRow(string $label, ?string $phone): array
    {
        return filled($phone) ? [$label, trim($phone), Phone::tel($phone)] : [$label, '—', null];
    }

    /** @return ?array{label:string, tel:string, display:string} */
    private function call(?string $phone, string $label): ?array
    {
        $tel = Phone::tel($phone);

        return $tel ? ['label' => $label, 'tel' => $tel, 'display' => trim((string) $phone)] : null;
    }

    private function cartSummary(?User $user): ?string
    {
        $cart = $user?->cart()->with('items')->first();
        if (! $cart || $cart->items->isEmpty()) {
            return null;
        }

        return $cart->items->sum('quantity').' item(s) · '.Money::format((int) $cart->items->sum(fn ($i) => $i->unit_price * $i->quantity));
    }

    private function when($at): ?string
    {
        return $at ? $at->timezone(config('notifications.report_timezone', 'Africa/Dar_es_Salaam'))->format('d M Y, H:i').' (EAT)' : null;
    }

    private function adminOrderUrl(Order $order): string
    {
        return url('/admin/orders/'.$order->order_number);
    }
}
