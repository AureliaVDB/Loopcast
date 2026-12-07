# Security and privacy

What was unsafe in the old setup, what the platform does about it, and what is still open. Each measure is covered by a test (`tests/Feature/Site/SecurityTest.php`, `PrivacyTest.php`, `CustomerLoginTest.php`, `WatchAccessTest.php`, `tests/Feature/Panel/AccessMatrixTest.php`).

## Old problem → measure

| Old setup (handbook) | Now |
|---|---|
| `members/login.php`: SQL injection, hard-coded database password | No hand-written SQL with user input: Eloquent and bound parameters. Credentials only in `.env`, never in git (`.env.example` has placeholders). |
| Passwords stored as MD5 | bcrypt. An old MD5 hash is checked once and replaced at the first login or password reset. |
| Passwords mailed in plain text; staff reset them without an identity check | Nobody but the customer sees a password: "Forgot password" mails a one-time link (60 minutes) to the address on file. Minimum 10 characters. |
| Unlimited login attempts | 5 per e-mail address and IP address per minute. "Forgot password", data export and erasure requests are rate-limited too, and so is the checkout (10 orders per IP per 10 minutes). |
| A wrong address, a wrong password and a disabled login gave different answers | All three get the same answer, so the login form does not reveal who is a customer. |
| Expired accounts kept working (~120, some for over a year) | The end date is checked on every request (`Access::canWatch`). |
| Shared logins; the ex-intern and freelancers still had access | One login per person with a role (least privilege, see [access.md](access.md)). A disabled login is logged out at its next click, not only at its next login. |
| Passwords never rotated, not even after the 2023 laptop theft | A password reset ends every other session of that login. |
| No record of who changed what | Audit log on every staff change. |
| Video links could be shared forever (public Vimeo videos) | Private bucket, signed links valid for 15 minutes. |
| `paswoorden.xlsx` | Not used, not imported, not in git. Credentials belong in a password manager and in `.env` / the n8n credential store. |

## Browser protections

`App\Http\Middleware\SecurityHeaders` runs on the website and on the staff panel:

- `X-Frame-Options` and CSP `frame-ancestors`: no other site can show our pages in a frame (clickjacking on "Pay" or "Delete my account")
- CSP `form-action 'self'`, `object-src 'none'`, `base-uri 'self'`
- `X-Content-Type-Options: nosniff`, `Referrer-Policy: strict-origin-when-cross-origin` (links with tokens are not passed on to other sites), a `Permissions-Policy` that switches off camera, microphone and location
- HSTS once the site runs on HTTPS

The CSP is deliberately light: a strict script policy would break Livewire and Filament, which use inline scripts.

Also built in: CSRF tokens on every form and on the player's progress calls, signed payment links, IDs that are not the customer's own answer "404", and Blade escapes all output.

## Privacy (GDPR)

| Right | How |
|---|---|
| Access and portability (art. 15, 20) | "Download my data" on the account page: a JSON file with everything about the customer, without password hashes. Each download is recorded as a GDPR request. |
| Erasure (art. 17) | "Delete my account" (password needed) creates a request. Support gets a mail with only a link, no personal data. Admin carries it out in `/admin` > Customers > GDPR requests ("Anonymise now"); support can reject it with a reason. The customer gets a mail either way. |
| Accountability | The GDPR requests list, with the date received, the "days open" (the legal limit is one month) and what was done. |

What "Anonymise now" does (`App\Services\Privacy\Anonymiser`, one transaction):

- erased: login, name, e-mail, address, company, VAT and PO number, team seats, viewing progress, sessions, reset links, staff remarks on orders
- old values of those records in the audit log are replaced by `{"erased": true}`
- active plans are cancelled, and the login is disabled with no role
- **kept**: invoices (with their billing details) and the payments that settle them, for 7 years (Belgian accounting law, art. 17(3)(b))
- logged: who erased it, with counts only

Minimal data elsewhere:

- the export and the account page show only the customer's own data
- the staff mail about an erasure request contains no personal data
- AI steps (later) get as little personal data as possible and never act on customer-written text

## Production checklist

Not needed on the local DDEV site, but required before going live:

- `APP_ENV=production` and `APP_DEBUG=false`: otherwise an error page shows code and settings
- an HTTPS `APP_URL`, plus `SESSION_SECURE_COOKIE=true` and `SESSION_ENCRYPT=true`
- a real mail server instead of Mailpit, with SPF and DKIM
- rotate every credential from `paswoorden.xlsx`, the FTP password and the database password; then delete that file
- remove the ex-intern's and freelancers' FTP and Dropbox access; switch off the old site and `members/login.php`
- backups of the database and MinIO, and a restore test

## Known risks and trade-offs

- **The checkout tells you an address already has an account** ("log in first"). That lets someone test whether an e-mail address is a customer. It is accepted, because otherwise a stranger could order into someone else's account; the checkout rate limit keeps the risk small.
- **A login that never set a password** (bought, never clicked the welcome link) cannot request erasure itself: it must first set a password through "Forgot password", or mail support.
- **Rate limits are per IP address.** Many attackers on many addresses get through slowly. That is acceptable at this size; a captcha or a WAF would be the next step.
- **The light CSP** does not block injected scripts. Blade escaping is the main protection against XSS.
- **Invoices keep a name and address for 7 years**, also after erasure. This is required by law and stated in the export and in the erasure mail.
