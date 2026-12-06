<?php

/*
|--------------------------------------------------------------------------
| LoopCasts platform switches
|--------------------------------------------------------------------------
|
| Drivers default to "fake" so a fresh clone, the test suite and CI run
| offline with no API keys. Real drivers are an explicit opt-in in .env.
|
*/

return [

    // fake: deterministic canned output (default, tests, CI)
    // claude: Anthropic API, needs ANTHROPIC_API_KEY (from 2026-12-13)
    'ai_driver' => env('AI_DRIVER', 'fake'),

    // fake: "Pay now" marks the order paid and fires order.paid (offline demo)
    // mollie: Mollie test mode, needs MOLLIE_KEY and a public URL (`ddev share`)
    'payment_driver' => env('PAYMENT_DRIVER', 'fake'),

    // Legacy import (import:* commands)
    // path: where the old Dropbox is mounted read-only (see .ddev/docker-compose.legacy-data.yaml.dist)
    // snapshot_date: the day the old exports were taken. Dates later than this are typos
    // (used to tell 05/08 = 5 Aug from 05/08 = 8 May), and access status is computed as of this day.
    'legacy' => [
        'path' => env('LEGACY_DATA_PATH', '/var/www/legacy-data'),
        'snapshot_date' => env('LEGACY_SNAPSHOT_DATE', '2026-06-30'),
    ],

];
