# Aircon service app

Laravel 13 + Filament 5 app for an aircon service shop. A customer sends an inquiry and sees an instant estimate, an admin turns it into a quote and books the job, and the technician's job order tracks the checklist, on-site charges and payment.

Built so far:

- **Phase 1 (MVP)**: inquiry form, price tables, instant estimate, admin booking, job orders, SMS confirmation.
- **Phase 2**: customer self-booking from the quote link, technician mobile view, on-site charges approved by customer signature, completion signature and receipt.
- **Phase 3**: cleaning reminders by SMS, online deposits (PayMongo: GCash, Maya, card), a customer portal with SMS-code sign-in, and an admin reports page.
- **Phase 4**: rescheduling and cancelling (customer and office), deposit links for office bookings, and refunds.
- **Go-live prep**: shop settings in the admin, queued SMS with retries and an SMS log, a readiness check, nightly backups, security headers, error pages. **To deploy, follow [DEPLOY.md](DEPLOY.md).**

## Run it locally

Needs PHP 8.3+ (Laravel Herd works), Composer and Node.

```powershell
composer install
npm install
npm run build
php artisan migrate --seed
php artisan storage:link
php artisan serve
php artisan queue:work      # sends SMS (they wait in the SMS log as "Queued" until a worker runs)
php artisan schedule:work   # reminders, nightly backup, health heartbeat
```

Set `QUEUE_CONNECTION=sync` in `.env` if you'd rather not run a worker locally.

- Public site and inquiry form: http://localhost:8000
- Admin panel: http://localhost:8000/admin (seeded local account: `admin@example.com` / `password`)
- Customer portal: http://localhost:8000/account (sign in with a customer's phone; the code is in the SMS log while `SMS_DRIVER=log`)
- Technician app: http://localhost:8000/tech (seeded local accounts: `juan@example.com`, `mark@example.com`, `rico@example.com`, password `password`)

The seeded passwords are for local testing only. Change them before going live. SMS links use `APP_URL`, so set it to the public address of the site.

Run the tests with `php artisan test`.

## How it fits together

| Step | Where | What happens |
|---|---|---|
| 1. Inquiry | `/` (Livewire `InquiryForm`) | Customer picks service, unit type, HP and quantity per unit, area, slot, photos. The estimate updates live. Customers are matched by phone number. |
| 2. Quote | Admin > Inquiries > **Create quote** | Builds a draft quote from the price tables. Lines and totals are saved on the quote, so later price changes don't touch it. Admin can add add-ons or edit lines, then **Send by SMS**. |
| 3. Booking | Customer: quote link `/quote/{token}`, or Admin > Quote > **Book job** | The customer picks an open half-day slot and accepts. Each slot holds as many jobs as there are active technicians (override with `BUSINESS_JOBS_PER_SLOT`); Sundays are closed. The office assigns a technician. |
| 4. Job order | Technician: `/tech` on their phone | Today's and upcoming jobs, call and map buttons, checklist, before/after photos, on-site parts and labor. New charges stay pending until the customer signs to approve them. |
| 3a. Deposit | Quote page, right after self-booking | If `BUSINESS_DEPOSIT_PERCENT` is above 0, the customer goes to checkout for that share of the quote. The rest is collected on site. |
| 5. Payment | Technician: **Complete job**, or Admin > Job order > **Complete and record payment** | Cash, GCash or Maya, amount received, customer signature. Unapproved charges are dropped. The customer gets a receipt link by SMS (`/receipt/{token}`, printable). |

| 6. Follow-up | Daily `reminders:send` | When a job that included cleaning is completed, a reminder is set for 4 months later (`BUSINESS_CLEANING_REMINDER_MONTHS`, or the customer's own 3 to 6 month choice). On the due date the customer gets an SMS with a 14-day signed link that signs them in and opens the form pre-filled with their units. Booking again closes the reminder. |

Technician logins are linked in Admin > Technicians (*Login for the technician app*). Technicians can only see their own jobs and cannot open the admin panel. Signatures are stored on the private disk and only shown on the receipt.

Receipts are numbered `AR-…` and labelled as acknowledgement receipts. They are not BIR official receipts; issue those separately if your business needs them.

### Pricing engine

`app/Services/PricingEngine.php`

```
quote = base price (service × unit type × HP) + add-ons + travel fee − discounts
```

- **Base prices**: Admin > Pricing > Base prices. Amounts are editable inline in the table. If an exact HP isn't listed, the next bigger size is used.
- **Add-ons**: extra pipe per ft, bracket, drilling and so on. Added on the quote by the admin.
- **Travel fee**: per zone.
- **Discounts**: the best multi-unit discount that applies, a promo code, and a repeat-customer discount (customer has a completed job). Each is capped so the total never goes below zero.
- **Repairs** (services marked *two-stage*) are quoted at the diagnostic fee. Parts and labor are added on site and need the customer's approval.

### SMS

`app/Services/Sms/SmsSender.php`. Every message is stored in `sms_messages`.

Messages are recorded first and sent by the queue worker, with 3 retries over about 12 minutes. Admin > Settings > SMS log lists every message (sign-in codes hidden) and can resend failed ones.

- `SMS_DRIVER=log` (default): messages go to `storage/logs/laravel.log`.
- `SMS_DRIVER=semaphore`: sends through [Semaphore](https://semaphore.co). Set `SEMAPHORE_API_KEY` and `SMS_SENDER_NAME`.

### Online deposits

`app/Services/Payments/`. Paid deposits show on the job order, the technician's screen (as "Collect on site"), the receipt and Admin > Online payments.

- `PAYMENTS_DRIVER=fake` (default): a local test checkout at `/pay/test/{token}` where you simulate paying. It returns 404 in production.
- `PAYMENTS_DRIVER=paymongo`: [PayMongo Checkout](https://developers.paymongo.com/reference/create-a-checkout). Set `PAYMONGO_SECRET_KEY`, create a webhook for `checkout_session.payment.paid` pointing at `https://your-site/webhooks/paymongo`, and put its secret in `PAYMONGO_WEBHOOK_SECRET`. The webhook signature and timestamp are checked, and repeat deliveries are ignored. This driver is covered by tests with a faked API but has not been run against PayMongo yet, so try it with test keys first.

### Changing a booking

`app/Services/BookingChanges.php`

- **Customers** can reschedule (to an open slot) or cancel from their quote page until 24 hours before the slot starts (`BUSINESS_CHANGE_CUTOFF_HOURS`; morning slots start at 8am, afternoon at 1pm, Manila time). After that the page tells them to call. The portal links to the quote page.
- **The office** uses **Reschedule** and **Cancel job** on the job order. The office may book a full slot (it warns first). Date, slot and status can't be edited directly on an existing job, so the customer is always texted.
- Cancelling frees the slot and stops unpaid deposit links. A paid deposit stays *Paid* and shows as **Refund due**: a badge on Admin > Online payments, a *Refund due* filter, and a **Refund deposit** button on the job.

### Deposits and refunds from the office

- **Ask for deposit** on a scheduled job texts the customer a `/pay/{token}` link for any amount (default: the shop's deposit percent, or 20% if deposits are off for self-booking). The link goes to checkout while unpaid and shows the status afterwards.
- **Refund** (on the job, or per payment in Online payments) either refunds online through PayMongo's refunds API, or records a refund you already made another way, with its reference. The customer gets an SMS. Refunds need the PayMongo payment ID, which is saved from the webhook. Payments made before this was added must be refunded in the PayMongo dashboard and recorded here.
- Reports count money on the day it is received and subtract refunds on the day they are made, so past periods don't change.

### Customer portal

`/account`. Customers don't have passwords. They enter their phone number and get a 6-digit code by SMS (valid 10 minutes, 5 tries, 3 requests per 10 minutes). The form gives the same answer for unknown numbers. Signed in, they see upcoming jobs (with a deposit button if one is unpaid), open quotes, past jobs with receipts, and can change or turn off cleaning reminders.

### Reports

Admin > Reports. Pick a period (this month, last month, last 90 days, this year, or custom dates). It shows money collected (on site and online, counted on the day received), jobs completed, average job value, how many inquiries were booked, money collected per week (chart and table), services on completed jobs, and a technician breakdown.

### Shop settings

Admin > Settings > Shop settings: name, phone, Messenger link, hours, service area, slots, closed days, change cutoff, deposit percent and reminder interval. Saved values override `config/business.php` and its `.env` defaults (`app/Support/ShopSettings.php`).

### Operations commands

| Command | What it does |
|---|---|
| `php artisan app:check` | Lists what still needs setting up for production (also shown on the admin dashboard). Exits with an error while anything must be fixed. |
| `php artisan app:create-admin` | Creates or resets an admin login. |
| `php artisan app:backup` | Zips the database, signatures and photos into `storage/app/backups`. Runs nightly at 2am. |
| `php artisan reminders:send` | Sends due cleaning reminders. Runs daily at 9am. |

## Design

The public site follows the design system generated with the ui-ux-pro-max skill, saved in `design-system/aircon-service/MASTER.md`: flat style, trust blue `#1E40AF` with an orange call to action, Poppins headings and Open Sans body (self-hosted through Vite). The CTA orange is darkened to `#C2410C` so white button text meets 4.5:1 contrast. Tokens live in `resources/css/app.css`.

## Scope decisions (open questions in the plan)

| Question | What Phase 1 assumes |
|---|---|
| One shop or multi-tenant? | One shop. |
| Customer self-booking? | Yes from Phase 2, through the quote link after the admin has reviewed the quote. The admin can still book for the customer. |
| Cleaning as a service? | Yes. General and Chemical cleaning are seeded and flagged as cleaning, which drives the reminders. |
| Parts inventory? | Not tracked. On-site parts are free-text lines on the job order. |

## Not built yet

- Partial refunds and cancellation fees. Refunds are always the full payment.
- Rebooking from a cancelled quote. The customer sends a new inquiry instead.
