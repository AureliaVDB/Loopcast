# Security and privacy

What was unsafe in the old setup, what the platform does about it, and what is still open. Each measure is covered by a test (`tests/Feature/Site/SecurityTest.php`, `PrivacyTest.php`, `CustomerLoginTest.php`, `WatchAccessTest.php`, `tests/Feature/Panel/AccessMatrixTest.php`, `tests/Feature/Operations/`). How to run backups, restores and the retention job is in [operations.md](operations.md).

## Old problem → measure

| Old setup (handbook) | Now |
|---|---|
| `members/login.php`: SQL injection, hard-coded database password | No hand-written SQL with user input: Eloquent and bound parameters. Credentials only in `.env`, never in git (`.env.example` has placeholders). |
| Passwords stored as MD5 | bcrypt. An old MD5 hash is checked once and replaced at the first login or password reset. |
| Passwords mailed in plain text; staff reset them without an identity check | Nobody but the customer sees a password. "Forgot password" mails a one-time link (60 minutes) to the address on file. Minimum 10 characters. |
| Unlimited login attempts | 5 per e-mail address and IP address per minute. "Forgot password", data export and erasure requests are rate-limited too (a cap on attempts per time window), and so is the checkout (10 orders per IP per 10 minutes). |
| A wrong address, a wrong password and a disabled login gave different answers | All three get the same answer, so the login form does not reveal who is a customer. |
| Expired accounts kept working (~120, some for over a year) | The end date is checked on every request (`Access::canWatch`). The daily billing round marks them expired (441 in the imported data), and only a paid renewal brings them back. |
| Shared logins; the ex-intern and freelancers still had access | One login per person with a role (least privilege: each person gets only what their job needs, see [access.md](access.md)). A disabled login is logged out at its next click, not only at its next login. |
| A stolen password was enough to see all customer and money data | Two-factor login (authenticator app) is required for admin and finance, and optional for other staff. The secret is encrypted in the database. |
| Backups to a USB drive about 2 Fridays in 3, the database export often skipped, a restore never tested | Nightly encrypted backup of the database and files, thinned out to 7 daily, 4 weekly and 12 monthly. Every week a restore into a scratch database is checked automatically. A full restore was tested by hand. |
| Passwords never rotated, not even after the 2023 laptop theft | A password reset ends every other session of that login. |
| No record of who changed what | Audit log on every staff change. |
| Automation would need the passwords sheet or shared logins | n8n gets one API token per workflow with only the abilities it needs, through a technical login without roles or password. Webhooks carry ids only. No secret is in the workflow JSON (a test checks it). See [automation.md](automation.md). |
| Customer data pasted into ChatGPT on private accounts | The staff AI assistant ([mcp.md](mcp.md)): tools that read, or ask for an action a person approves in the panel (never with an e-mail address the AI chooses), only those the role allows, a personal token (90 days, revocable) that opens nothing else, masked e-mail, every tool call in the audit log. A browser session or an n8n token cannot use it. |
| Video links could be shared forever (public Vimeo videos) | Private bucket, signed links valid for 15 minutes. |
| Payment details sent by hand in free-text mails | **Decision:** billing mails come from one tested template, with the bank details and the structured reference, and **no payment link**; paying online starts from the account page after login. **Why:** mailed payment links are what phishing looks like. |
| `paswoorden.xlsx` | Not used, not imported, not in git. Credentials belong in a password manager and in `.env` / the n8n credential store. |

## Browser protections

`App\Http\Middleware\SecurityHeaders` runs on the website and on the staff panel:

- `X-Frame-Options` and CSP `frame-ancestors`: no other site can show the platform's pages in a frame (clickjacking on "Pay" or "Delete my account")
- CSP `form-action 'self'`, `object-src 'none'`, `base-uri 'self'`
- `X-Content-Type-Options: nosniff`, `Referrer-Policy: strict-origin-when-cross-origin` (links with tokens are not passed on to other sites), a `Permissions-Policy` that switches off camera, microphone and location
- HSTS once the site runs on HTTPS

**Decision:** the CSP is deliberately light. **Why:** a strict script policy would break Livewire and Filament, which use inline scripts.

Also built in: CSRF tokens on every form and on the player's progress calls, signed payment links, "404" for IDs that are not the customer's own, and Blade escapes all output.

## Privacy (GDPR)

| Right | How |
|---|---|
| Access and portability (art. 15, 20) | "Download my data" on the account page: a JSON file with everything about the customer, without password hashes. Each download is recorded as a GDPR request. |
| Erasure (art. 17) | "Delete my account" (password needed) creates a request. Support gets a mail with only a link, no personal data. Admin carries it out in `/admin` > Customers > GDPR requests ("Anonymise now"); support can reject it with a reason. The customer gets a mail either way. |
| Accountability | The GDPR requests list, with the date received, the "days open" (the legal limit is one month) and what was done. |
| Storage limitation (art. 5(1)(e)) | `privacy:prune` runs every night: old invoices after 7 years; inactive customers after 3 years (with a warning mail 30 days ahead); audit log after 2 years; support tickets 2 years after closing; logs after 1 year; n8n run data after 14 days. The full table is in [operations.md](operations.md#data-retention-privacyprune). |

What "Anonymise now" does (`App\Services\Privacy\Anonymiser`, one transaction):

- erased: login, name, e-mail, address, company, VAT and PO number, team seats, viewing progress, sessions, reset links, staff remarks on orders, support tickets
- old values of those records in the audit log are replaced by `{"erased": true}`
- active plans are cancelled, and the login is disabled with no role
- **kept**: invoices (with their billing details) and the payments that settle them, for 7 years (Belgian accounting law, art. 17(3)(b))
- logged: who erased it, with counts only

Minimal data elsewhere:

- the export and the account page show only the customer's own data
- the staff mail about an erasure request contains no personal data
- AI steps go through one interface (`App\Services\Ai\AiClient`): text in, text out, no tools. Customer text is masked first (`PiiMasker`), and mail flagged as an attack never goes there. See [support.md](support.md#the-ai-component).
- Support mail is stored as plain text only and shown escaped. Customer HTML is never rendered in the panel.
- The support inbox is checked for phishing, account-takeover and prompt-injection attempts before anyone reads it ([support.md](support.md#the-risk-check-riskscanner)).

## Production checklist

Not needed on the local DDEV site, but required before going live:

- `APP_ENV=production` and `APP_DEBUG=false`: otherwise an error page shows code and settings
- an HTTPS `APP_URL`, plus `SESSION_SECURE_COOKIE=true` and `SESSION_ENCRYPT=true`
- a real mail server instead of Mailpit, with SPF and DKIM
- rotate every credential from `paswoorden.xlsx`, the FTP password and the database password; then delete that file
- remove the ex-intern's and freelancers' FTP and Dropbox access; switch off the old site and `members/login.php`
- `BACKUP_PASSWORD` set and stored in the password manager; `BACKUP_PATH` (or an S3 disk) on another machine; a restore drill every quarter
- the scheduler's cron line (`php artisan schedule:run` every minute)
- `LOG_STACK=daily` with `LOG_DAILY_DAYS=365`

## Known risks and trade-offs

- **The checkout tells you an address already has an account** ("log in first"). That lets someone test whether an e-mail address is a customer. **Decision:** accepted. **Why:** otherwise a stranger could order into someone else's account, and the checkout rate limit keeps the risk small.
- **A login that never set a password** (bought, never clicked the welcome link) cannot request erasure itself. It must first set a password through "Forgot password", or mail support.
- **Rate limits are per IP address.** Many attackers on many addresses get through slowly. **Decision:** acceptable for now. **Why:** the risk is small at this size; a captcha or a WAF would be the next step.
- **The light CSP** does not block injected scripts. Blade escaping is the main protection against XSS.
- **Backups contain personal data** for up to 12 months, also of customers who were erased since. **Decision:** accepted, and recorded in the [GDPR register](gdpr-register.md#10-backups). **Why:** the backups are encrypted, and a restore must be followed by `privacy:prune` and re-running the erasures done after the backup date (the GDPR requests list shows them).
- **Supply chain:** `composer audit` and `npm audit` run in `composer ci` and fail on known vulnerabilities. They only know about published problems.
- **Invoices keep a name and address for 7 years**, also after erasure. This is required by law and stated in the export and in the erasure mail.
