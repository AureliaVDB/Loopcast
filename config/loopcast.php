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
    // claude: Anthropic API, needs ANTHROPIC_API_KEY
    'ai_driver' => env('AI_DRIVER', 'fake'),
    'ai' => [
        'models' => [
            'small' => env('AI_MODEL_SMALL', 'claude-haiku-5-5'),    // classification
            'large' => env('AI_MODEL_LARGE', 'claude-sonnet-5-5'),   // writing, the help agent
        ],
        // A support mail waits for the answer: keep it short. One retry, then the rules decide.
        'timeout' => (float) env('AI_TIMEOUT', 10),   // seconds per attempt
        // Writing (the larger model) takes longer and nobody waits for it: n8n calls it in the background.
        'timeout_large' => (float) env('AI_TIMEOUT_LARGE', 90),
        'retries' => (int) env('AI_RETRIES', 1),
        // At most this many AI calls a day, all steps together. Above it every step uses its
        // fallback (rules, fixed texts) until midnight: the API budget cannot run away.
        'daily_limit' => (int) env('AI_DAILY_LIMIT', 150),
    ],

    // "Ask LoopCasts", the help assistant on the website (docs/ask-loopcasts.md)
    'help' => [
        // small: the customer waits for the answer, so the fast model with the short timeout
        'model' => env('HELP_AI_MODEL', 'small'),
        // AI answers a day for all customers together; after that the keyword rules answer (cost ceiling)
        'daily_ai_limit' => (int) env('HELP_AI_DAILY_LIMIT', 200),
        'per_user_daily' => (int) env('HELP_PER_USER_DAILY', 20),
    ],

    // fake: "Pay now" marks the order paid and fires order.paid (offline demo)
    // stripe: Stripe Checkout in test mode; needs STRIPE_SECRET and STRIPE_WEBHOOK_SECRET (docs/customer-side.md)
    'payment_driver' => env('PAYMENT_DRIVER', 'fake'),

    // Where the browser reaches MinIO (through the DDEV router). Video links are signed for this
    // host; the app itself talks to MinIO at AWS_ENDPOINT (http://minio:9000).
    'video_public_endpoint' => env('AWS_PUBLIC_ENDPOINT', 'http://loopcast.ddev.site:9100'),

    // VAT number check against the EU VIES service (reverse charge for EU companies)
    // fake: offline and deterministic (default, tests, CI). A number ending in 000 is invalid,
    //       one ending in 999 behaves as "VIES unavailable"; every other well-formed number is valid.
    //       Dutch numbers: the B01 suffix is ignored (NL123456000B01 is invalid).
    // vies: the real EU service (REST API, no key needed)
    'vies_driver' => env('VIES_DRIVER', 'fake'),
    'vies' => [
        'url' => env('VIES_URL', 'https://ec.europa.eu/taxation_customs/vies/rest-api'),
        'timeout_seconds' => 10,
        'recheck_after_days' => 30,   // a valid number is re-checked when the last check is older than this
    ],

    // The seller, as printed on every invoice (handbook, "Invoicing rules")
    'company' => [
        'name' => 'LoopCasts BV',
        'street' => 'Fietsstraat 12 bus 2',
        'city' => '9000 Gent',
        'country' => 'Belgium',
        'vat_number' => 'BE 0712.345.678',
        'iban' => 'BE68 0000 0000 0000',
        'bank' => 'KBC',
        'payment_term_days' => 30,
    ],

    // The shared support mailbox: staff notices (e.g. a new GDPR erasure request) go here.
    // Locally every mail lands in Mailpit, whatever the address.
    'support_email' => env('LOOPCAST_SUPPORT_EMAIL', 'support@loopcasts.test'),

    // Support tickets (docs/support.md). n8n workflow 3 reads support@ and posts each mail to the API.
    'support' => [
        // rules: keyword rules (default). ai: Claude Haiku picks the category, the rules are the fallback.
        'classifier' => env('SUPPORT_CLASSIFIER', 'rules'),
        // Answer forgot-password, video-won't-play and paid-no-login mails at once with the fixed
        // text, instead of only a receipt (App\Services\Support\AutoAnswer). false: every answer waits for a person.
        'auto_answer' => (bool) env('SUPPORT_AUTO_ANSWER', true),
        // A ticket that waits for a person gets a draft Claude wrote in the customer's language
        // (App\Services\Support\AiDraftWriter); the fixed draft stays when that fails. Only with AI_DRIVER=claude.
        'ai_drafts' => (bool) env('SUPPORT_AI_DRAFTS', true),
        // extra domains that are really ours (besides the support, sender and app domains)
        'own_domains' => array_filter(explode(',', (string) env('SUPPORT_OWN_DOMAINS', ''))),
        'legacy_inbox' => 'Mail exports/support-inbox.json',   // under legacy.path (import:support-mails)
    ],

    // n8n (docs/automation.md). Laravel -> n8n: webhooks with a shared secret in the
    // X-Loopcast-Token header (only an event id is sent). n8n -> Laravel: Sanctum tokens per workflow.
    'n8n' => [
        'webhook_base_url' => env('N8N_WEBHOOK_BASE_URL', 'http://n8n:5678/webhook'),
        'editor_url' => env('N8N_EDITOR_URL', 'http://loopcast.ddev.site:5678'),
        'webhook_secret' => env('N8N_WEBHOOK_SECRET'),
        'webhooks' => [
            'order.paid' => 'order-paid',   // workflow 1
            'bank.uploaded' => 'bank-uploaded',   // workflow 5
            'video.uploaded' => 'video-uploaded',   // workflow 4
        ],
        // what n8n uses to send mail (Mailpit in DDEV, reached from the n8n container)
        'smtp_host' => env('N8N_SMTP_HOST', 'web'),
        'smtp_port' => env('N8N_SMTP_PORT', 1025),
        // Laravel checks that n8n is alive (monitor:n8n): n8n cannot report that it is down itself.
        'health_url' => env('N8N_HEALTH_URL', 'http://n8n:5678/healthz'),
    ],

    // Uptime monitoring (docs/operations.md). n8n workflow 7 asks GET /api/health every 5 minutes;
    // Laravel watches n8n in return. Alerts go to this address (Mailpit locally).
    'monitoring' => [
        'alert_to' => env('MONITOR_ALERT_TO', 'admin@loopcasts.test'),
        'backup_max_age_hours' => 26,        // the backup runs every night at 02:00
        'scheduler_max_age_minutes' => 5,    // the scheduler writes a heartbeat every minute
    ],

    // Newsletter (docs/newsletter.md). n8n workflow 6 asks for one batch a minute; Laravel builds and sends it.
    'newsletter' => [
        'from' => env('NEWSLETTER_FROM', 'newsletter@loopcasts.test'),
        // the old host allowed 100 recipients a mail and a few thousand mails an hour: 90 a minute stays under both
        'batch_size' => (int) env('NEWSLETTER_BATCH_SIZE', 90),
        'max_attempts' => 3,
        'signup_confirm_days' => 7,      // a sign-up that is not confirmed is deleted after this
        'reconfirm_days' => 30,          // the old list: no click on the confirm mail within this, and the address is deleted
        'legacy_list' => 'Marketing/newsletter list MASTER.xlsx',               // under legacy.path (import:subscribers)
        'legacy_replies' => 'Mail exports/yasmine-inbox (unsubscribe replies)',
    ],

    // Backups (backup:run, backup:verify). The password encrypts every backup (AES-256):
    // keep it in the password manager, not only on this server, or the backups cannot be opened.
    'backup' => [
        'password' => env('BACKUP_PASSWORD'),
        'verify_database' => env('BACKUP_VERIFY_DATABASE', 'backup_verify'),   // scratch database, dropped after each check
    ],

    // Legacy import (import:* commands)
    // path: where the old Dropbox is mounted read-only (see .ddev/docker-compose.legacy-data.yaml.dist)
    // snapshot_date: the day the old exports were taken. Dates later than this are typos
    // (used to tell 05/08 = 5 Aug from 05/08 = 8 May), and access status is computed as of this day.
    'legacy' => [
        'path' => env('LEGACY_DATA_PATH', '/var/www/legacy-data'),
        'snapshot_date' => env('LEGACY_SNAPSHOT_DATE', '2026-06-30'),
    ],

];
