<?php

// Shop details shown on the public site. Replace the placeholders with your own.
return [
    'name' => env('APP_NAME', 'CoolFix Aircon'),
    'phone' => env('BUSINESS_PHONE', '0917 000 0000'),
    'messenger_url' => env('BUSINESS_MESSENGER_URL', 'https://m.me/'),
    'service_area' => env('BUSINESS_SERVICE_AREA', 'Metro Manila and nearby'),
    'hours' => env('BUSINESS_HOURS', 'Mon to Sat, 8am to 5pm'),

    // Self-booking: jobs per half-day slot (blank = number of active technicians),
    // days that can't be booked (0 = Sunday), and how many days ahead the first slot is.
    'jobs_per_slot' => env('BUSINESS_JOBS_PER_SLOT'),
    'closed_days' => [0],
    'booking_lead_days' => (int) env('BUSINESS_BOOKING_LEAD_DAYS', 1),

    // Customers can reschedule or cancel online until this many hours before their slot.
    'change_cutoff_hours' => (int) env('BUSINESS_CHANGE_CUTOFF_HOURS', 24),

    'timezone' => env('BUSINESS_TIMEZONE', 'Asia/Manila'),

    // Cleaning reminders: months after a completed cleaning job (customers can have their own interval).
    'cleaning_reminder_months' => (int) env('BUSINESS_CLEANING_REMINDER_MONTHS', 4),

    // Online deposit asked when a customer self-books, as a percent of the quote. 0 turns deposits off.
    'deposit_percent' => (float) env('BUSINESS_DEPOSIT_PERCENT', 0),
];
