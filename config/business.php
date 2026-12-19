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
];
