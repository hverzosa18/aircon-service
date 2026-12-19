# Aircon service app

Laravel 13 + Filament 5 app for an aircon service shop. A customer sends an inquiry and sees an instant estimate, an admin turns it into a quote and books the job, and the technician's job order tracks the checklist, on-site charges and payment.

Built so far:

- **Phase 1 (MVP)**: inquiry form, price tables, instant estimate, admin booking, job orders, SMS confirmation.
- **Phase 2**: customer self-booking from the quote link, technician mobile view, on-site charges approved by customer signature, completion signature and receipt.

## Run it locally

Needs PHP 8.3+ (Laravel Herd works), Composer and Node.

```powershell
composer install
npm install
npm run build
php artisan migrate --seed
php artisan storage:link
php artisan serve
```

- Public site and inquiry form: http://localhost:8000
- Admin panel: http://localhost:8000/admin (seeded local account: `admin@example.com` / `password`)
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
| 5. Payment | Technician: **Complete job**, or Admin > Job order > **Complete and record payment** | Cash, GCash or Maya, amount received, customer signature. Unapproved charges are dropped. The customer gets a receipt link by SMS (`/receipt/{token}`, printable). |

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

- `SMS_DRIVER=log` (default): messages go to `storage/logs/laravel.log`.
- `SMS_DRIVER=semaphore`: sends through [Semaphore](https://semaphore.co). Set `SEMAPHORE_API_KEY` and `SMS_SENDER_NAME`.

### Shop details

Name, phone, Messenger link, hours and service area shown on the public site come from `config/business.php` (`APP_NAME`, `BUSINESS_PHONE`, `BUSINESS_MESSENGER_URL`, `BUSINESS_HOURS`, `BUSINESS_SERVICE_AREA` in `.env`). The current values are placeholders.

## Design

The public site follows the design system generated with the ui-ux-pro-max skill, saved in `design-system/aircon-service/MASTER.md`: flat style, trust blue `#1E40AF` with an orange call to action, Poppins headings and Open Sans body (self-hosted through Vite). The CTA orange is darkened to `#C2410C` so white button text meets 4.5:1 contrast. Tokens live in `resources/css/app.css`.

## Scope decisions (open questions in the plan)

| Question | What Phase 1 assumes |
|---|---|
| One shop or multi-tenant? | One shop. |
| Customer self-booking? | Yes from Phase 2, through the quote link after the admin has reviewed the quote. The admin can still book for the customer. |
| Cleaning as a service? | Yes, General and Chemical cleaning are seeded and flagged for future reminders. |
| Parts inventory? | Not tracked. On-site parts are free-text lines on the job order. |

## Next phases

- **Phase 3**: cleaning reminders every 3 to 6 months, online deposits, reports, customer portal.
