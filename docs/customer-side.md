# Customer side

The website customers use: http://loopcast.ddev.site. It replaces the static HTML site, the mailto order buttons and the members PHP script.

| What | Where |
|---|---|
| Pages | `routes/web.php`, `app/Http/Controllers/`, `resources/views/site/` |
| Checkout form | `app/Livewire/Checkout.php` |
| Order, payment, fulfilment | `app/Services/Checkout/`, `app/Services/Payments/`, `app/Services/Orders/FulfilOrder.php` |
| Who may watch what | `app/Services/Access/Access.php` |
| Video links | `app/Services/Access/VideoUrls.php` |
| Login and password reset | `app/Http/Controllers/AuthController.php` |
| Account page | `app/Http/Controllers/AccountController.php`, `app/Livewire/AccountProfile.php`, `app/Livewire/TeamSeats.php` |
| Viewing progress | `app/Http/Controllers/ProgressController.php`, the script in `resources/views/site/watch.blade.php` |
| GDPR export and erasure | `app/Http/Controllers/PrivacyController.php`, `app/Services/Privacy/` |

## Catalogue and search

- Every page is built from the one catalogue in the database. There are no copy-pasted course pages, so the site and the catalogue can no longer disagree.
- Only **published** courses are shown. Admin and content staff also see drafts, marked "only staff can see this page".
- A new course starts as a draft. Admin and content staff publish it with **Publish** on the course page in `/admin` (or Edit > Status), and take it back with **Back to draft**.
- Search uses Postgres full-text search: a `tsvector` column with a GIN index on courses (title, then description) and on videos (title), ranked with `ts_rank`.
- Search uses English word forms, so "retries" finds "Retrying".
- The input goes through `websearch_to_tsquery`, so any text a visitor types is safe and never causes an error.
- Video transcripts and chapters get their own search columns in Phase 2. Then "which video explains X" will also find what is *said* in a video.

## Checkout and payment

1. **The form** (`/checkout/yearly`, `/checkout/monthly`, `/checkout/team`, `/checkout/single?course=…`) asks for every field the free-text order mails forgot (one order in three): name, address and country. Company and VAT number are asked only for companies.
2. **The summary** shows the VAT before paying. The same `VatCalculator` as on the invoice decides it:
   - a VAT number is checked with VIES when the buyer leaves the field
   - the answer is cached for 10 minutes, so typing does not flood the service
3. **Discount codes** (Sales > Discount codes in `/admin`) are checked on product and dates. A refused code says why: expired, not valid yet, or not for this product.
4. **Placing the order** creates a pending order:
   - a new e-mail address: also a login without a password, with the role "customer"
   - an e-mail that already has a login: **refused**. **Decision:** the buyer must log in first. **Why:** nobody can order into someone else's account or change their invoice details.
5. **Payment**: with `PAYMENT_DRIVER=fake`, the buyer lands on a demo page with a "Pay now (demo)" button.
   - Every payment page is a **signed link** valid for one hour, so guessing an order number gives "403".
   - With `PAYMENT_DRIVER=stripe` the buyer pays on Stripe's own page instead (test mode, see [Paying with Stripe](#paying-with-stripe-test-mode)). Both drivers implement the same `PaymentGateway` interface; the rest of the flow is the same.
6. **Fulfilment** (`FulfilOrder::markPaid`), in one transaction:
   - the order becomes paid
   - access is granted:

     | Product | Access |
     |---|---|
     | yearly | 12 months |
     | monthly | 1 month |
     | team | 12 months, 5 seats, and the buyer becomes team owner |
     | single course | that course, for life |

   - a renewal of a running subscription continues from its current end date, so paying early never costs days

   After the commit:
   - the invoice is issued as paid (see [invoicing.md](invoicing.md))
   - the welcome mail goes out with the invoice PDF attached, plus a "choose your password" link for a new login
   - the `OrderPaid` event fires (the n8n onboarding workflow will listen to it)

   A failed PDF or mail never takes access away. Finance can issue the invoice from the order page.

   **Calling it twice changes nothing** (a retried webhook, a double click): no second invoice, no extra year.

This removes "paid, where is my login?" (15% of all support mail). Access works the moment the payment is confirmed, not after the Friday payment check.

## Paying with Stripe (test mode)

`PAYMENT_DRIVER=stripe` sends the buyer to Stripe Checkout, Stripe's own payment page (card, Bancontact). In test mode no real money moves; Stripe's test card `4242 4242 4242 4242` (any future date, any CVC) pays.

How it works:

1. `StripePaymentGateway` creates a Checkout Session for the amount **with VAT**. `OrderAmount` calculates it the same way as the invoice, so the charge always equals the invoice total.
2. The buyer pays on Stripe's page and comes back to the "Thank you" page. **Coming back is not proof of payment:** while the order is not paid yet, the page says "we are confirming your payment" and refreshes itself.
3. Stripe posts `checkout.session.completed` to `POST /stripe/webhook`. Laravel checks the signature with `STRIPE_WEBHOOK_SECRET`, checks that the amount and currency match the order, and calls `FulfilOrder::markPaid` with the session id (`cs_...`) as payment reference. From there everything is the same as with the fake driver: access, invoice, welcome mail, `order.paid` for n8n.
4. A Stripe retry or a double webhook changes nothing: `markPaid` is idempotent.

"Pay now" on an open invoice in the account page goes to Stripe the same way, for the invoice total.

**Decision:** Stripe only takes the money. Stripe's own invoices, tax calculation and subscriptions are not used.
**Why:** Laravel is the source of truth for invoice numbers (gapless, one series for the accountant), VAT (VIES, reverse charge) and renewals. A second system would number and calculate the same things again, and the two could disagree.

**Decision:** test keys only outside production. `StripeSdkCheckout` refuses a key that does not start with `sk_test_` unless `APP_ENV=production`.
**Why:** a live key on a laptop would take real money for a test order.

What goes to Stripe: the customer's e-mail address (for Stripe's receipt), the product name, the amount and the order id. Card details are typed on Stripe's page and never reach our server. See [GDPR register](gdpr-register.md), activity 3.

What breaks first, and what happens then:

| Failure | Result |
|---|---|
| Stripe's webhook does not arrive (internet down, `STRIPE_WEBHOOK_SECRET` missing) | the order stays pending; Stripe retries for up to 3 days, and a missing secret answers 503 so Stripe keeps trying |
| Wrong signature (someone posts a fake "paid") | 400, nothing changes |
| Paid amount differs from the order, or the order was cancelled | not fulfilled; the error is logged for finance, who refunds in the Stripe dashboard or fixes the order |
| Stripe is down when the buyer clicks "pay" | the buyer sees an error; nothing is created yet, so they can try again |

### Running it locally

Stripe cannot reach `loopcast.ddev.site`. The Stripe CLI runs as a DDEV service (`.ddev/docker-compose.stripe.yaml`): it keeps an outgoing connection to Stripe and forwards the two events to the web container. No public URL is needed.

1. Make a Stripe account and stay in test mode. Skip "Send invoices" and "Collect tax" in the onboarding (see the decision above).
2. Copy the test secret key (Developers > API keys) into `.env`: `STRIPE_SECRET=sk_test_...`
3. `ddev restart`. The Stripe service reads only `STRIPE_SECRET` from `.env`; without a test key it stays idle.
4. `ddev logs -s stripe` shows "Your webhook signing secret is whsec_...". Put it in `.env` as `STRIPE_WEBHOOK_SECRET=whsec_...`
5. Set `PAYMENT_DRIVER=stripe` in `.env`, then `ddev artisan config:clear`.
6. Buy a plan on the site and pay with `4242 4242 4242 4242`. In Stripe's dashboard (Payments) the payment shows up; in Mailpit the welcome mail with the invoice.

Back to the offline demo: `PAYMENT_DRIVER=fake`.

## Who may watch what

`Access::canWatch()` decides at the moment of asking:

| Who | Can watch |
|---|---|
| a subscriber (monthly, yearly, or a team licence owner) | every published course, **up to and including the end date**, or the grace date: a team with an unpaid renewal 14 days more, a monthly plan while its new invoice is within its term |
| a person with an active seat on a valid team licence | the same; a removed seat stops working right away |
| a buyer of a single course | that course, for life |
| staff | published courses (support checks "video won't play"); admin and content also drafts |
| a disabled login | nothing |

The end date is checked on every request, not only by a nightly job. A subscription that ended yesterday stops working today, even while its status still says "active". On the old site about 120 expired logins kept working, some for more than a year.

## The player

- The video files are in a **private** MinIO bucket. The player gets a signed link that is valid for **15 minutes**, so a copied link stops working.
- The app talks to MinIO at `http://minio:9000` (inside Docker). The browser reaches it through the DDEV router at `http://loopcast.ddev.site:9100`. A signed link only works for the host it was signed for, so links are signed for `AWS_PUBLIC_ENDPOINT`.
- Making a link sends nothing to MinIO.
- Imported videos have no file yet (they were on Vimeo) and show a placeholder.
- Staff upload an MP4 (at most 100 MB, the PHP limit in DDEV) when they edit a video in `/admin`. Bigger originals go through the video pipeline in Phase 2.
- Under the player is a hint for the most common playback problem (10% of support mail): a company firewall or an ad blocker.

## Viewing progress

- While a video plays, the player reports the position every 15 seconds, on pause and at the end (`POST /watch/progress`, with the CSRF token).
- Reopening a video continues where the viewer stopped. A finished video starts from the beginning.
- A video counts as watched at the end or from 90%. It stays watched when it is watched again.
- The course page shows ✓ and "x of y watched". The account page shows "Continue watching" (the last three unfinished videos).
- Only videos the viewer may watch are saved. For any other video the answer is "404". The position is capped to the video's length.

## Login and password

- Customers log in at `/login`, staff at `/admin`. Both use the same logins table and the same MD5-to-bcrypt upgrade (see [invoicing.md](invoicing.md)).
- Someone already logged in who opens `/login` sees who they are logged in as, with a "log out" button. The header and the checkout show the name too. **Why:** staff and customers can share one browser; before, `/login` sent a logged-in staff member on without a word, and a test purchase ended up on the staff account.
- E-mail addresses are compared in lower case. The old data had upper-case addresses, and Postgres compares text case-sensitively.
- Five wrong passwords per e-mail address and IP address cause a one-minute pause. A wrong password, an unknown address and a disabled login all get the same answer.
- "Forgot password" answers the same whether the address exists or not. It mails a reset link (valid for 60 minutes, once) to the address on file. New passwords need at least 10 characters.
- The old site mailed passwords in plain text, and staff reset them without any identity check. Now nobody but the customer ever sees a password.

## My account

- **What I can watch until when**, including seats from a team, and earlier plans.
- **Renewal**: the date a plan renews, and "Stop renewal" / "Keep renewing". Stopping keeps access until the paid end date. An open renewal invoice is credited the next morning. See [billing.md](billing.md).
- **Invoices** with their PDF, and the payment reference for open ones. An open invoice from the platform has a "Pay online" button.
  - Only the customer's own invoices can be downloaded. Any other invoice gives "404".
  - Old invoices were made in Word and have no PDF here ("copy via support").
- **Invoice details** (company, VAT number, PO number, address) apply to the next invoices. Issued invoices keep their snapshot. A changed VAT number is checked with VIES again before the next invoice.
- **Team seats** (team owners): add and remove the named seats of their own licence, with the same rules as the staff panel (`SeatManager`). This replaces "mail the names to Lotte", which kept the names in Excel cell comments.
- The e-mail address is the login. It is changed through support.
- **My data**: "Download my data" gives a JSON file with everything LoopCasts keeps about the customer. "Delete my account" (password needed) sends a request to staff. See [security.md](security.md#privacy-gdpr).

## Ask LoopCasts

Logged-in customers ask questions at `/ask` and get course links and fixed answers for the common support questions, or send the question to support as a ticket. See [ask-loopcasts.md](ask-loopcasts.md).
