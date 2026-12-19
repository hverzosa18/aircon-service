# Aircon service app

Laravel 13 + Filament 5 app for an aircon service shop. A customer sends an inquiry and sees an instant estimate, an admin turns it into a quote and books the job, and the technician's job order tracks the checklist, on-site charges and payment.

This is **Phase 1 (MVP)** of the plan: inquiry form, price tables, instant estimate, admin booking, job orders and SMS confirmation.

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
- Admin panel: http://localhost:8000/admin (seeded local account: `admin@example.com` / `password`; change it before going live)

Run the tests with `php artisan test`.

## How it fits together

| Step | Where | What happens |
|---|---|---|
| 1. Inquiry | `/` (Livewire `InquiryForm`) | Customer picks service, unit type, HP and quantity per unit, area, slot, photos. The estimate updates live. Customers are matched by phone number. |
| 2. Quote | Admin > Inquiries > **Create quote** | Builds a draft quote from the price tables. Lines and totals are saved on the quote, so later price changes don't touch it. Admin can add add-ons or edit lines, then **Send by SMS**. |
| 3. Booking | Admin > Quote > **Book job** | Pick date, slot and technician. Creates the job order and texts the confirmation. |
| 4. Job order | Admin > Job orders | Checklist, on-site parts and labor (only lines marked *Customer approved* are billed), notes. |
| 5. Payment | Job order > **Complete and record payment** | Cash, GCash or Maya, amount paid. |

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
| Customer self-booking? | No; every booking goes through an admin (self-booking is Phase 2). |
| Cleaning as a service? | Yes, General and Chemical cleaning are seeded and flagged for future reminders. |
| Parts inventory? | Not tracked. On-site parts are free-text lines on the job order. |

## Next phases

- **Phase 2**: customer self-booking, technician mobile view, on-site charges approval by the customer, signature, receipt.
- **Phase 3**: cleaning reminders every 3 to 6 months, online deposits, reports, customer portal.
