# Operations runbook

How the platform looks after itself, and what to do when something goes wrong. For the security measures behind it, see [security.md](security.md).

## Scheduled jobs

The last and next run of each job are in `/admin` > Settings > [Automation overview](#automation-overview).

Laravel's scheduler runs them (`routes/console.php`). In DDEV it runs as a daemon in the web container (`.ddev/config.scheduler.yaml`). In production one cron line does the same: `* * * * * php artisan schedule:run`.

| When (UTC) | Command | What |
|---|---|---|
| daily 02:00 | `backup:run` | database + files into one encrypted zip, then old backups thinned out |
| Sunday 04:00 | `backup:verify` | restores the newest backup into a scratch database and compares it |
| daily 03:00 | `privacy:prune` | deletes or anonymises data past its retention period |
| daily 00:00 | `auth:clear-resets` | removes expired password-reset links |
| every minute | `automation:deliver` | sends events n8n has not received yet (retries, see [automation.md](automation.md)) |
| daily 00:00 | `sanctum:prune-expired --hours=24` | removes expired API tokens |
| every minute | heartbeat | proves the scheduler runs (see [Uptime monitoring](#uptime-monitoring)) |
| every 5 minutes | `monitor:n8n` | checks that n8n answers; mails the admin when it is down and when it is back |
| 1 Jan, Apr, Jul, Oct 06:00 | `accountant:export` | last quarter's ZIP for the accountant (see [invoicing.md](invoicing.md#revenue-and-the-accountant-export-opp-09)) |

The billing round (renewals, reminders, expiry) is not in this list. n8n workflow 2 starts it every morning at 07:00 through the API. If n8n is down, run `ddev artisan billing:run` by hand. It is safe to run twice. See [billing.md](billing.md).

The bank import is not in the list either: it starts when finance uploads a statement (workflow 5). If n8n is down, `ddev artisan bank:import` imports every statement that waits or failed. See [payments.md](payments.md).

To see the list and the next run times: `ddev artisan schedule:list`. A failed job writes an error to the log (`storage/logs/`). The n8n error workflow (8) will turn that into an alert.

## Automation overview

`/admin` > Settings > Automation overview shows everything that runs by itself on one page, for admin and the developer. It refreshes every 30 seconds, and only reads what is already recorded.

- **n8n workflows:** read from `n8n/workflows/*.json`, so the list always matches the workflows that are imported. Per workflow:
  - **Runs:** its trigger.
  - **Last seen:** the last call with its own API token, or its last run report.
  - **Last report:** from Settings > Automation runs.
  - **Today:** what it produced today (orders onboarded, mails sent, tickets made, …), as counts only.
- **Scheduled jobs:** Laravel's own schedule, with the next run. The last run and its result come from `App\Listeners\RecordScheduledTask`, which writes one cache entry per job when the job finishes or fails.

| Badge | Meaning |
|---|---|
| ok | ran within its normal gap |
| late | no call for three times its normal gap (a daily workflow: 26 hours). Usually n8n or the scheduler was not running: `ddev describe` |
| failed | the last report is an error, less than a day old: open Settings > Automation runs for the step and the message |
| waiting | runs only on an event (an order, an upload, a failure), or has not been recorded yet |

**Decision:** "late" is only shown for workflows whose first step after the timer calls the platform. **Why:** the support workflow (3) asks the mailbox every minute and only calls the platform when there is mail, so a quiet hour is not a missed run.

**Decision:** "last seen" also counts the last run report. **Why:** `ddev n8n-setup` issues new tokens, and a new token starts unused.

## Uptime monitoring

Before, nobody noticed when the site was down until a customer mailed. Now two watchers check each other:

```
 n8n workflow 7 ── every 5 min ──► GET /api/health  (token "monitoring", ability health:read)
       │                              database · storage · video storage · scheduler · backup · events to n8n
       └─ state changed? ──► one mail to the admin

 Laravel scheduler ── every 5 min ──► GET http://n8n:5678/healthz  (monitor:n8n)
       └─ down twice in a row / back up ──► one mail to the admin
```

| Check | Fails when |
|---|---|
| database | Postgres does not answer (a warning above 1 second) |
| storage | a file cannot be written and read back where the invoice PDFs live |
| video storage | MinIO (S3) cannot be reached |
| scheduler | no heartbeat for 5 minutes: nightly backups and clean-ups would not run |
| backup | the newest backup is older than 26 hours, or there is none |
| events to n8n | a warning when an event failed after every retry, or waits for more than an hour |

The answer is `ok`, `degraded` (it works, but something needs a look) or `down` (HTTP 503). If the platform does not answer at all, n8n counts that as down too.

The same checks:
- in the terminal: `ddev artisan monitor:check` (exit code 1 when something is down)
- on the dashboard in `/admin`: the "System health" block, for admin and the developer

**Decision:** one mail when the state changes (down, needs a look, back to normal), never one every 5 minutes. A part only counts as down after two failed checks in a row. **Why:** an alert that arrives every 5 minutes gets filtered away, and one slow answer is not an outage. Ten minutes is short enough for a site where nobody watches at night.

**Decision:** the detailed health answer needs a token; the public `GET /up` only says whether the web server answers. **Why:** the details tell how the platform is built (which storage, how old the backups are). That is useful for an attacker and nobody else.

**Decision:** Laravel watches n8n, and n8n watches Laravel. **Why:** n8n cannot send a mail about itself being down. The two run in separate containers, so one is still there to report the other.

**What it does not catch:** the whole server going down. Here both watchers run on the same machine. In production, add one outside check on `https://<site>/up`, for example a free uptime service that mails the admin, or run n8n on another machine.

**When an alert comes:**

| Mail | What to do |
|---|---|
| "LoopCasts platform is DOWN" | the mail lists which check failed. `ddev describe` shows which container stopped; `ddev restart` starts them all. A missing backup: `ddev artisan backup:run`. The scheduler: `ddev restart`. |
| "something needs a look" | usually events that could not reach n8n: Settings > Automation events, then "Send again" |
| "n8n is down" | `ddev restart`. Events wait in the outbox and go out by themselves afterwards. If the 07:00 billing round was missed: `ddev artisan billing:run`. |

**Try it:** stop MinIO with `docker stop ddev-loopcast-minio`. Within about 10 minutes the "DOWN" mail is in Mailpit. Start it again with `docker start ddev-loopcast-minio`, and the "back to normal" mail follows within 5 minutes.

The workflow remembers the last state in its own static data. That only works when the workflow is published, not in a manual test run in the editor.

## Simulated customers (demo)

To see the platform work without clicking everything yourself, `demo:simulate` acts like the customers for a while:

```bash
ddev artisan demo:simulate                         # 20 minutes, an event about every 45 seconds
ddev artisan demo:simulate --minutes=10 --every=30
ddev artisan demo:simulate --events=10 --every=0   # a quick burst of 10 events
ddev artisan demo:simulate --only=support          # one kind: order, support, ask, newsletter, bank or seat
ddev artisan demo:simulate --minutes=30 --real-ai  # with the real Claude API (AI_DRIVER=claude in .env)
```

Each event picks a random imported customer (or a new one) and goes through the normal code, so the automations run as for a real customer:

| Event | Share | What runs by itself | What waits for a person |
|---|---|---|---|
| order (new or returning customer, demo payment) | 30% | invoice, access, welcome mail (workflow 1) | nothing |
| support mail, in the handbook's mix, English and Dutch; 4% an attack | 35% | ticket, category, draft, receipt (workflow 3); an attack is flagged | approving each draft; refunds for Marieke |
| question to Ask LoopCasts | 12% | answer by the keyword rules | a thumbs down shows in the staff list |
| newsletter sign-up, half confirm | 8% | confirm mail | nothing |
| bank transfer for 1 to 3 open invoices, a file uploaded as finance would | 8% | matching (workflow 5) | confirming the payments without a reference |
| team owner adds or frees a seat | 7% | invite mail, access | nothing |

The terminal shows one line per event. Meanwhile the work appears in `/admin`, the mails in Mailpit, and the runs on the automation overview. An event with nothing to work on (no open invoice, no team licence) becomes a support mail.

**Decision:** a command that runs in the terminal and stops, not a background job. **Why:** nothing should place orders or send mail by surprise; the person giving the demo starts it and sees every event.

**Decision:** it refuses outside a local copy, and uses the AI only with `--real-ai`. **Why:** it places orders and sends mail in customers' names, and with the AI on every simulated mail and question costs money: that must be a choice, never an accident.

**With `--real-ai`** (needs `AI_DRIVER=claude` in `.env`):
- the platform's AI steps run for real: Claude sorts the support mail, writes the drafts, and answers Ask LoopCasts;
- Claude (Haiku) also writes each simulated customer's mail and question, in English, Dutch or French, so every run tests new text instead of the fixed list (the fixed list stays as the fallback);
- the daily AI limit (`AI_DAILY_LIMIT`, 150 calls) caps the spending; the terminal shows the calls used. A 30-minute run makes about 50 calls, a few cents.
- Switch back to `AI_DRIVER=fake` afterwards.

**Decision:** simulated orders get the source "simulation", simulated support mail a Message-ID on `simulator.loopcasts.internal`. **Why:** `report:evaluation` counts them on their own lines, so a demo does not change the before and after figures. Other effects (renewal invoices it pays, seats, sign-ups) are not tagged; for clean figures, measure on a fresh import, or use `report:evaluation --since=` with a date after the last simulation.

Simulated orders use the normal gapless invoice numbers of the local database.

## Backups

**What is in a backup:** one zip in `storage/backups/` (or `BACKUP_PATH`), encrypted with AES-256 and `BACKUP_PASSWORD`. It contains:
- `database.dump`: the whole Postgres database, for `pg_restore`
- `files/s3/…`: the video files from MinIO
- `files/local/…`: the invoice PDFs
- `manifest.json`: the date, the number of rows per table and the number of files

The row counts and the dump come from the same database snapshot, so they always agree, even when orders come in during the backup.

**Which backups are kept:** the newest of each day for 7 days, of each week for 4 weeks, and of each month for 12 months.

**The password:** `BACKUP_PASSWORD` in `.env`, at least 16 characters. Generate one with `openssl rand -base64 24`.
- Keep a copy in the password manager. A backup without its password cannot be opened, and a lost server takes its `.env` with it.
- Without a password, `backup:run` refuses to run instead of writing an unencrypted backup.

**In production:** point `BACKUP_PATH` at another machine, or replace the `backups` disk in `config/filesystems.php` with an S3 disk at another provider. A backup on the same server is lost together with the server.

Commands:

```bash
ddev artisan backup:run       # make one now
ddev artisan backup:verify    # prove the newest one restores (scratch database "backup_verify", dropped afterwards)
```

`backup:verify` prints every table with its row count in the backup and after the restore. It fails on any difference, a wrong password or a damaged file.

## Restore (disaster recovery)

Everything written since the backup is lost. Restore onto a fresh copy when you can, so the broken system stays available for investigation.

1. Get the code: `git clone` and `ddev start`, or use the existing site.
2. Put the backup zip in `storage/backups/` and set the right `BACKUP_PASSWORD` in `.env`.
3. Check it first: `ddev artisan backup:verify loopcast-backup-YYYY-MM-DD-HHMMSS.zip`
4. Restore: `ddev artisan backup:restore loopcast-backup-YYYY-MM-DD-HHMMSS.zip`. It shows the backup's date and size and asks for confirmation. Then:
   - it puts the site in maintenance mode
   - it restores the database in **one transaction**: if anything goes wrong, the database is unchanged
   - it writes the files back to MinIO and the local disk
   - it takes the site out of maintenance mode
5. If the code is newer than the backup: `ddev artisan migrate`.
6. Check: log in to `/admin`, open an invoice PDF, play a video.

**Tested** on the local site. A backup of 12,522 rows was restored, and a row added after the backup was gone. Users, invoices and migrations matched, and the site worked right afterwards. Repeat this drill before the defence, and in production every quarter.

## Data retention (`privacy:prune`)

See what it would do without changing anything: `ddev artisan privacy:prune --dry-run`.

| Data | Kept | Then |
|---|---|---|
| Invoices and the payments that settle them | 7 years after the end of their year | deleted, with their PDFs |
| Customers with no plan, no lifetime course, no order and no login for 3 years | — | a warning mail, then anonymised 30 days later (unless they come back) |
| Audit log | 2 years; about invoices and payments 7 years; about GDPR requests 5 years | deleted |
| Handled GDPR requests | 5 years | deleted |
| Application logs | 1 year (`LOG_STACK=daily`, `LOG_DAILY_DAYS=365`) | deleted by Laravel |
| n8n execution data | 14 days (`EXECUTIONS_DATA_MAX_AGE`) | deleted by n8n |
| Password-reset links | 60 minutes | `auth:clear-resets` |
| Automation events and n8n run reports | 1 year (they hold no personal data) | deleted |
| Support tickets and their mails | 2 years after closing | deleted (also at once on a GDPR erasure) |
| Billing mails log (which renewal or reminder went out when) | 2 years | deleted (pending ones never); with the invoice at the latest |
| Uploaded bank files (names, account numbers) | until the import; 30 days if never imported | deleted |
| List of bank uploads (counts only) | 1 year | deleted; the payments stay 7 years |
| Newsletter sign-up not confirmed | 7 days after the confirm mail | address and name deleted; the hash stays ([newsletter.md](newsletter.md)) |
| Old-list address not confirmed | 30 days after the confirm mail | address and name deleted; the hash stays |
| Which newsletter went to whom | 1 year | deleted; the counts stay on the newsletter |

Notes:
- Imported customers count from the day of the import, so the first automatic warnings come 3 years after go-live, not on the first night.
- Staff logins are never erased automatically.
- A single-course buyer has lifetime access and is kept.

## Staff two-factor login

- **Admin and finance** must set it up. At their first login after it was switched on, `/admin` sends them to the set-up page. They scan the QR code with an authenticator app (Google Authenticator, Microsoft Authenticator, 1Password, …) and store the recovery codes in the password manager.
- **Other staff** can turn it on under their profile (top right > Profile).
- **Lost phone:** log in with a recovery code; each code works once. Then set up the new phone in the profile.
- **No recovery codes left:** an admin clears the two-factor setting with `ddev artisan tinker`. Only do this after checking who is asking, in person or by phone:

  ```php
  App\Models\User::where('email', '…')->first()->saveAppAuthenticationSecret(null);
  ```

  The audit log records "two-factor login turned off".
- The secret and the recovery codes are encrypted with `APP_KEY` in the database, and never written to the audit log.
