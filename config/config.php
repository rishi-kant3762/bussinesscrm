<?php

/** Application configuration. Edit these values for your server. */
return [
    'env'      => 'local',            // 'local' or 'production'
    'app_url'  => '',                 // e.g. https://crm.example.com (required in production, used in reset emails)
    'timezone' => 'Asia/Kolkata',
    'db' => [
        'host' => '127.0.0.1',
        'port' => 3307,
        'name' => 'business_crm',
        'user' => 'root',             // XAMPP default; use a dedicated user in production
        'pass' => '',
    ],
    'session_idle_minutes' => 30,
    'mail_from'            => 'no-reply@example.com',
];
