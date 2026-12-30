# LoopCasts platform

One web platform for LoopCasts BV, replacing the static site, the members PHP script and the Excel/Word admin. It has:
- a customer side (catalogue, checkout, video player, account)
- a staff back office at `/admin`
- automation with n8n
- an AI component behind a fake/real switch

Stack: Laravel 13, Filament 5, Livewire and Tailwind, Postgres 16, n8n, MinIO and Mailpit, all run by DDEV.

Everything runs locally and offline by default:
- all mail lands in Mailpit, none is sent out
- payments and AI use **fake** drivers
- no API keys are needed

## Documentation

- [Analysis](docs/analysis/README.md): the as-is process model (BPMN), the opportunity log, the scope and the expected gain for the chosen process chain (order-to-cash)
- [Design](docs/design/README.md): the to-be process models (BPMN), what changed since the analysis, and the requirements with how each one is checked
- [Evaluation](docs/evaluation.md): time saved, running cost, reliability, security and privacy, measured with `report:evaluation`
- [Data migration](docs/data-migration.md): how the old sheets, users table and bank export are imported, cleaned and checked
- [Invoicing and VAT](docs/invoicing.md): VAT rules, VIES, gapless numbering, credit notes, invoice PDFs, the revenue page and the quarterly accountant export, and old MD5 passwords
- [Customer side](docs/customer-side.md): catalogue, search, checkout and payment, who may watch what, the player, viewing progress, the account page
- [Staff panel access](docs/access.md): which role may see and change what in `/admin`, and the rules every role follows
- [Security and privacy](docs/security.md): the old security problems and what replaced them, GDPR export and erasure, the production checklist and known risks
- [GDPR register](docs/gdpr-register.md): every processing activity with its legal basis, retention and recipients; processors; what is still open before going live
- [Operations runbook](docs/operations.md): scheduled jobs, the automation overview page, uptime monitoring (workflow 7), simulated customers for a demo, backups and restore, data retention, staff two-factor login
- [Automation (n8n)](docs/automation.md): the outbox, the API and its tokens, workflows 1 to 9 (including the social post drafts and the weekly KPI report), and what happens when something fails
- [Bank statements and payment matching](docs/payments.md): workflow 5: upload the KBC export, automatic matching, completed orders, what a person still checks, before/after figures
- [Renewals and payment reminders](docs/billing.md): workflow 2: renewal and monthly invoices, reminders, grace for teams, expiry, finance's Friday list, before/after figures
- [Newsletter](docs/newsletter.md): workflow 6: the list and its consent basis, the old list, writing, testing and approving, sending in batches, one-click unsubscribe
- [Staff AI assistant (MCP)](docs/mcp.md): ask questions such as "did this customer pay?" from an AI client, or ask for an invoice copy, a password link or extra days that a person approves in the panel; the tools per role, tokens, privacy, how it fails
- [Ask LoopCasts](docs/ask-loopcasts.md): the help assistant on the website: course suggestions by AI, fixed answers for common questions, send to support; limits, privacy, how it fails
- [Lesson pages](docs/lesson-pages.md): the lesson writer drafts a lesson's summary, description, chapters and tools from the script; content staff check and save; how it fails
- [Support tickets](docs/support.md): workflow 3: support mail to tickets, the phishing and prompt-injection check, drafts, human approval, the AI component, before/after figures

## Prerequisites

- **Windows 11 with WSL2 (Ubuntu)**, or Linux/macOS
- **Docker** running inside WSL2 (docker-ce), or Docker Desktop
- **DDEV v1.25 or newer**: see the [DDEV install guide](https://ddev.readthedocs.io/en/stable/users/install/)
- **git**

You do **not** need PHP, Composer or Node on your machine. DDEV runs them in containers.

On Windows, clone into the WSL filesystem (`~/projects/...`), **not** under `/mnt/c/...`. Projects under `/mnt/c` are very slow in DDEV.

## Setup from a clean clone

Run these inside WSL (Ubuntu), from the folder you want the project in:

```bash
git clone https://github.com/AureliaVDB/Loopcast.git loopcast
cd loopcast

cp .env.example .env              # local defaults, placeholders only
ddev start                        # web, Postgres, Mailpit, n8n, MinIO
ddev composer install
ddev artisan key:generate
sed -i "s|^BACKUP_PASSWORD=.*|BACKUP_PASSWORD=$(openssl rand -base64 24)|" .env   # encrypts the backups; keep a copy
ddev artisan migrate --seed       # tables + roles, products, discount codes, demo staff and demo customers
ddev npm ci                       # exact versions from package-lock.json
ddev npm run build
```

The seeder creates one demo staff account per role, **only in the `local` and `testing` environments**. They all use the password `password`. Admin and finance accounts must set up two-factor login (an authenticator app) at their first login; see [docs/operations.md](docs/operations.md#staff-two-factor-login).

| Login | Roles |
|---|---|
| `marieke@loopcasts.test` | admin, finance |
| `lotte@loopcasts.test` | support |
| `pieter@loopcasts.test` | content |
| `yasmine@loopcasts.test` | marketing |
| `tom@loopcasts.test` | developer |

It also creates two demo customers for the website (http://loopcast.ddev.site/login), with the same password:

| Login | What they have |
|---|---|
| `customer@loopcasts.test` | a yearly subscription, valid for one more year |
| `team@loopcasts.test` | a 5-seat team licence they manage themselves under "My account" |

The courses and videos come from the import (see "Importing the old data"). Imported videos show a placeholder until their file is uploaded: open a course in `/admin`, edit a video, and upload an MP4 (at most 100 MB).

Only users with a staff role can open `/admin`. Customers never can. What each role may see and change is in [docs/access.md](docs/access.md). "Forgot password" on the login page sends the reset mail to Mailpit.

`ddev start` also creates two things, and is safe to run again:
- the private `loopcast` bucket in MinIO
- the `testing` database the test suite uses

Check that everything works:

```bash
ddev composer ci                  # code style (Pint) + static analysis (Larastan) + dependency audit + tests (Pest)
```

All four must pass. The tests never reach an outside service and never use an API key. Then open the URLs below.

## URLs

| What | URL | Login |
|---|---|---|
| Website | http://loopcast.ddev.site | a demo customer (see above), or buy a plan with the demo payment |
| Staff back office | http://loopcast.ddev.site/admin | a demo staff account (see above) |
| Mailpit (all outgoing mail) | http://loopcast.ddev.site:8025 | none |
| n8n editor | http://loopcast.ddev.site:5678 | set up on first visit (see below) |
| MinIO console | http://loopcast.ddev.site:9090 | `loopcast` / `loopcast-local-only` |

The MinIO login is a local-only default, like DDEV's `db`/`db`. To use different values, set `MINIO_ROOT_USER` and `MINIO_ROOT_PASSWORD` in `.ddev/.env` (git-ignored) and change `AWS_ACCESS_KEY_ID` and `AWS_SECRET_ACCESS_KEY` in `.env` to match.

Use `http://` for now. `https://` works only after you trust DDEV's local certificate authority. On Windows: run `mkcert -install` in Windows, then `wsl --shutdown`, then `ddev start` again.

## First-time n8n setup

1. Open http://loopcast.ddev.site:5678 and create the owner account. It is stored in the `n8n-data` Docker volume, not in git.
2. Run `ddev n8n-setup`. It creates the API tokens and the webhook secret and puts them straight into n8n's encrypted credential store. Nothing is printed or written to git. It then imports the workflows from `n8n/workflows/` and publishes them. Run it again to replace the tokens.
3. Try it: buy a plan with the demo payment, then look in Mailpit and in `/admin` > Settings > Automation runs.
4. Try support: `ddev artisan support:send-test --from=you@example.org --body="password pls"`. Within a minute it is a ticket in `/admin` > Support > Tickets, and the receipt is in Mailpit. More in [docs/support.md](docs/support.md).
5. Try renewals: `ddev artisan billing:run` makes the renewal invoices and reminders that are due today. They are in `/admin` > Finance > Billing mails. Workflow 2 mails them every morning at 07:00. To run it now, press "Execute workflow" in the n8n editor. More in [docs/billing.md](docs/billing.md).
6. Try the bank import: `ddev artisan bank:demo-statement` writes a demo KBC export to `storage/app/demo/`. Upload it in `/admin` > Finance > Payments > "Upload bank statement". Within seconds the payments are matched, and the mail to finance is in Mailpit. More in [docs/payments.md](docs/payments.md).
7. Try the newsletter: log in to `/admin` as the marketing demo account, Marketing > Newsletters > "New newsletter". Press "Send me a test", then "Approve and schedule" with the current time. Workflow 6 sends 90 a minute to Mailpit; the summary for marketing arrives when it is done. More in [docs/newsletter.md](docs/newsletter.md).
8. Try the social post drafts: as the content demo account, open a course in `/admin` > Courses and add a lesson with a few lines under "What the lesson shows". As the marketing demo account, the four drafts are under Marketing > Social posts, and the mail is in Mailpit. More in [docs/automation.md](docs/automation.md#workflow-4-new-lesson--social-post-drafts). On the same lesson, press "Write page from script" and paste a few SHOW / SAY / DO lines: the next step shows the drafted summary, description, chapters and tools to check and save. More in [docs/lesson-pages.md](docs/lesson-pages.md).

9. Try Ask LoopCasts: log in on the website as the customer demo account and press "Ask" in the menu. Ask "which course explains webhooks?" or "my video stays black". With `AI_DRIVER=fake` the keyword rules and search answer; with the Claude driver the AI suggests courses. "Send this question to support" makes a ticket. More in [docs/ask-loopcasts.md](docs/ask-loopcasts.md).

10. See it all at once: `ddev artisan demo:simulate --minutes=10` lets simulated customers order, mail support, pay by transfer and ask questions, with a line per event in the terminal. Watch `/admin`, Mailpit and Settings > Automation overview. More in [docs/operations.md](docs/operations.md#simulated-customers-demo).

How it works, and how it fails: [docs/automation.md](docs/automation.md).

To send the same API calls by hand, open `bruno/` in [Bruno](https://www.usebruno.com) and make a token with `ddev artisan automation:try-token <workflow>`. See [Trying the API by hand](docs/automation.md#trying-the-api-by-hand-bruno).

After you change a workflow in the editor, run `ddev n8n-export`, review the diff in `n8n/workflows/`, and commit it.

How the containers reach each other:

| From | To | Address |
|---|---|---|
| Laravel | n8n | `http://n8n:5678` |
| n8n | Laravel | `http://web` |
| n8n | Mailpit SMTP | `web:1025` |
| Laravel | MinIO | `http://minio:9000` |

## Drivers (offline by default)

| Setting | Default | Other value |
|---|---|---|
| `AI_DRIVER` | `fake`: deterministic canned output | `claude`: the Anthropic API (needs `ANTHROPIC_API_KEY`; for support sorting also `SUPPORT_CLASSIFIER=ai`, see [docs/support.md](docs/support.md#the-ai-component)) |
| `PAYMENT_DRIVER` | `fake`: "Pay now" marks the order paid | `stripe`: Stripe Checkout in test mode (needs `STRIPE_SECRET` and `STRIPE_WEBHOOK_SECRET`, see [docs/customer-side.md](docs/customer-side.md#paying-with-stripe-test-mode)) |
| `VIES_DRIVER` | `fake`: VAT numbers ending in `000` are invalid, in `999` "VIES down", the rest valid (Dutch numbers: before the `B01`) | `vies`: the real EU VAT number check (no key) |

Tests and CI always use the fake drivers, with no keys (`phpunit.xml` forces this).

## Importing the old data

The `import:*` commands move the company's old Excel sheets, users table, Vimeo export and bank export into the database. They need the old Dropbox folder, which is **not** in git (it holds customer data). Mount it read-only, once:

```bash
cp .ddev/docker-compose.legacy-data.yaml.dist .ddev/docker-compose.legacy-data.yaml
echo 'LOOPCAST_DROPBOX_DIR=/path/to/loopcast_files/dropbox' >> .ddev/.env   # your own path
ddev restart
```

Only what the imports need is mounted. From the `ADMIN` folder that is just `orders 2025.xlsx`, so the password sheet in it is never visible to the app. Both files above are git-ignored.

```bash
ddev artisan import:all --dry-run   # everything, then roll back: shows what would happen
ddev artisan import:all             # catalogue, customers, invoices, bank, old support mail, newsletter list (about 5 minutes)
```

Or one at a time, in this order: `import:catalogue`, `import:customers`, `import:invoices`, `import:bank`, `import:support-mails`, `import:subscribers`. Every command:
- is **idempotent**: a second run changes nothing
- runs in one transaction: an error leaves the database as it was
- prints a report (counts, plus examples of what it fixed, skipped or wants a person to review) and writes the full list to `storage/app/private/import-reports/*.csv` (git-ignored)

What each import does, and the rules it follows, is in [docs/data-migration.md](docs/data-migration.md).

## Everyday commands

```bash
ddev start | ddev stop | ddev describe     # run, stop, show status and URLs
ddev artisan <command>                     # Laravel's artisan
ddev composer <command>
ddev npm run dev                           # Vite with hot reload
ddev psql                                  # Postgres shell (dev database "db")
ddev mailpit                               # open Mailpit
ddev n8n-export | ddev n8n-import          # workflows <-> n8n/workflows/*.json
ddev artisan invoices:render-pdfs          # make invoice PDFs that are missing
ddev artisan report:evaluation             # the measured figures for docs/evaluation.md (counts only)
ddev artisan report:weekly                 # the weekly KPI report that workflow 9 mails on Fridays
ddev artisan automation:try-token kpi      # a one-hour API token for Bruno (bruno/), with one workflow's rights
ddev artisan demo:simulate                 # simulated customers for 20 minutes: orders, support mail, payments (local, no AI)

ddev composer lint                         # Pint, check only (fix: ddev exec vendor/bin/pint)
ddev composer analyse                      # Larastan
ddev composer test                         # Pest
ddev composer ci                           # all four checks, same as GitHub Actions
```

## Secrets

- `.env` and `.ddev/.env` are git-ignored. `.env.example` holds only placeholders and local defaults.
- n8n credentials live in n8n's encrypted credential store, inside the `n8n-data` volume. Exported workflows contain only credential names.
- Never commit API keys. Never put customer data in workflow JSON.
- `.gitignore` blocks the company's data files (`*.xlsx`, `*.docx`, `*.sql`, `*.csv`, `*.eml`, `paswoorden*`). The import commands read them from outside the repo. CSV and `.eml` files are allowed only as **anonymised** test fixtures in `tests/fixtures/`.

## Troubleshooting

- **A port is already in use** (5678, 9090, 9100 or 8025): stop whatever uses it, or change `HTTP_EXPOSE` in `.ddev/docker-compose.*.yaml`, then `ddev restart`.
- **Containers are unhealthy or the router is down**: `ddev poweroff && ddev start`.
- **Start from zero** (this deletes all local data: database, n8n workflows and credentials, MinIO files): `ddev delete -Oy`, then follow the setup steps again.

## Project layout

```
app/, config/, database/, routes/, resources/   Laravel application
app/Demo/                  demo and test tools (simulated customers, demo bank file, test mail, Bruno tokens): local only
.ddev/                     DDEV config + extra services (docker-compose.n8n.yaml, docker-compose.minio.yaml)
n8n/workflows/             exported n8n workflows (no credentials)
bruno/                     Bruno collection: the API calls of the workflows and the staff assistant (no tokens)
docs/                      analysis, evaluation, runbook
tests/                     Pest tests (Postgres "testing" database)
.github/workflows/ci.yml   CI: Pint, Larastan, Pest on Postgres 16
```
