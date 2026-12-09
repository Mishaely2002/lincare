# Lin Care Home & LinCare Supermarket

Laravel 12 application for Lin Care Home Company Limited and LinCare Supermarket.

## Core features

- Company landing page and service request form
- Supermarket catalogue, categories, search and promotions
- Product imports and exports
- Inventory receipts, adjustments and movement ledger
- Guest and customer carts (guest cart is kept through sign-in / registration)
- Checkout with delivery areas, server-side delivery fees and 100% ClickPesa payment
- Order workflow: Customer Care confirmation, preparation, rider delivery with code, refunds
- Customer profiles, wishlists, saved addresses and My Orders timeline
- Filament staff administration and role-based permissions
- MySQL as the authoritative database
- Laravel Scout with Meilisearch and MySQL fallback

## Local setup

Prerequisites:

- PHP 8.2
- Composer
- MySQL/MariaDB
- Meilisearch

```powershell
$env:Path = "C:\xampp\php;$env:Path"
php C:\xampp\php\composer.phar install
copy .env.example .env
php artisan key:generate
php artisan migrate --seed
php artisan storage:link
```

Run tests:

```powershell
php artisan test
```

Run the development services:

```powershell
powershell -ExecutionPolicy Bypass -File scripts\dev.ps1
```

The scheduler must also run every minute in production (`php artisan schedule:run`);
it re-checks ClickPesa payments and cancels unpaid orders when their payment window ends
(`php artisan orders:expire-unpaid`).

## Ordering workflow

```
Cart (guest OK) → sign in at "Proceed to checkout" → delivery details → review
→ order created (stock reserved, status pending_payment) → ClickPesa hosted payment
→ server-side verification → awaiting_customer_care_confirmation → confirmed
→ processing → ready_for_dispatch → rider assigned → out_for_delivery (stock deducted,
customer receives a 6-digit delivery code) → delivered (rider enters code) → completed
(customer confirms receipt)            … or cancelled at any point before dispatch
```

- **Payment**: full payment through ClickPesa only (no cash on delivery). An order is
  paid only when ClickPesa's payment-status API (`GET /payments/{orderReference}`)
  reports `SUCCESS`/`SETTLED` for the exact amount in TZS. The return page and the
  webhook only *trigger* that check; screenshots, SMS or browser messages are never proof.
- **Delivery fee**: free for Dar es Salaam areas when the product subtotal is at least the threshold (default TSh 70,000),
  otherwise the area's fee or the default fee. Set in
  Admin → Store settings and Admin → Delivery areas.
- **Unpaid orders** hold stock for the payment window (default 60 minutes), then are
  cancelled automatically and the stock is released. A payment that arrives late
  reinstates the order if stock is still available, otherwise it is flagged for a refund.
- **Refunds**: ClickPesa has no documented refund API. Cancelling a paid order records a
  pending refund; staff return the money manually and record the transfer reference.
- **Emails** (queued, de-duplicated, never block an order): payment pending / received /
  failed, confirmed, preparing, ready, out for delivery (with code), delivered, cancelled,
  refund recorded / completed; internal alerts go to *Internal alert email(s)* in Store settings.

### Roles

| Role | Where | Can do |
|---|---|---|
| Customer | storefront | shop, pay, track own orders, confirm receipt, cancel/request cancellation |
| Customer Care | /admin | view orders, confirm paid orders, notes, flag/escalate, re-check payments |
| Inventory Manager | /admin | stock, plus start preparing / mark ready for dispatch |
| Rider | /rider (sign in at /login) | own assigned orders only: start delivery, confirm with code, report failed attempt |
| Super Administrator | /admin | everything: riders, delivery areas, settings, cancellations, refunds |

Create Customer Care staff in Admin → Users & roles; register riders in Admin → Riders.

### ClickPesa setup (required before customers can order)

1. KYC-verified ClickPesa merchant account (ClickPesa has **no sandbox**).
2. ClickPesa dashboard → Settings → Developers → create an application; copy the
   Client ID and API key into `.env` as `CLICKPESA_CLIENT_ID` / `CLICKPESA_API_KEY`
   (and `CLICKPESA_CHECKSUM_KEY` only if checksum is enabled).
3. In the ClickPesa dashboard set the Return URL to `https://<your-domain>/payments/clickpesa/return`
   and the webhook URL to `https://<your-domain>/webhooks/clickpesa`. Both need a public HTTPS domain.
4. Until credentials are set, checkout shows "Online payment is not available" and no orders can be placed.

## Email notifications & daily report

All business emails use the existing Mailtrap SMTP settings in `.env` and are **queued**
(database queue, 3–5 tries with backoff). A mail failure never blocks an order or payment.

| Event (existing workflow) | Who gets it |
|---|---|
| Order placed (awaiting ClickPesa payment) | Customer |
| ClickPesa **verified** a payment → order awaits confirmation | All active **Customer Care** staff accounts + extra alert emails; customer ("Payment Verified") |
| ClickPesa payment failed | Customer ("Payment Requires Attention") |
| Confirmed / preparing / ready / cancelled / refunds | Customer (+ staff alerts) |
| Rider assigned | That rider only (delivery details, no payment data) |
| Rider reassigned | New rider (details) + previous rider ("assignment updated", no customer data) |
| Out for delivery / delivered | Customer |
| Daily report 23:59 EAT | Management email(s) |

Payments are verified only by ClickPesa (server-side); emails never change an order or payment status.

**Settings:** Admin → Administration → *Email notifications* (recipients, on/off switches, activity, test email),
*Email log* (status, errors, retry) and *Daily reports* (history, view, resend, generate).
`MANAGEMENT_REPORT_EMAILS` in `.env` is the fallback for the management recipients.

**Commands**

```powershell
php artisan queue:work --tries=3          # sends queued emails (scripts\dev.ps1 starts it)
php artisan schedule:work                 # local scheduler; production: cron `* * * * * php artisan schedule:run`
php artisan reports:daily                 # today's report (once per recipient)
php artisan reports:daily 2026-12-03 --force          # resend a day
php artisan reports:daily --to=you@example.com        # send to one address for testing
php artisan queue:failed / queue:retry all            # inspect / retry failed jobs
```

Production: keep `queue:work` running under a supervisor (NSSM/Task Scheduler on Windows, Supervisor on Linux),
run the scheduler every minute, keep `APP_TIMEZONE=Africa/Dar_es_Salaam`, and verify a Mailtrap sending domain
(the demo domain only delivers to the Mailtrap account owner's address).
