<?php

return [
    'markup_percent' => (int) env('PIXELFORGE_MARKUP_PERCENT', 25),
    'welcome_credit_usd' => env('PIXELFORGE_WELCOME_CREDIT_USD', '1.00'),
    'submit_timeout_minutes' => (int) env('PIXELFORGE_SUBMIT_TIMEOUT_MINUTES', 15),
];
