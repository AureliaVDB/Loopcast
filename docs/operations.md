# Operations runbook

How the platform looks after itself, and what to do when something goes wrong. For the security measures behind it, see [security.md](security.md).

## Scheduled jobs

Laravel's scheduler runs them (`routes/console.php`). In DDEV it runs as a daemon in the web container (`.ddev/config.scheduler.yaml`). In production one cron line does the same: `* * * * * php artisan schedule:run`.

| When (UTC) | Command | What |
|---|---|---|
| daily 02:00 | `backup:run` | database + files into one encrypted zip, then old backups thinned out |
| Sunday 04:00 | `backup:verify` | restores the newest backup into a scratch database and compares it |
| daily 03:00 | `privacy:prune` | deletes or anonymises data past its retention period |
| daily 00:00 | `auth:clear-resets` | removes expired password-reset links |
| every minute | `automation:deliver` | sends events n8n has not received yet (retries, see [automation.md](automation.md)) |
| daily 00:00 | `sanctum:prune-expired --hours=24` | removes expired API tokens |
| 1 Jan, Apr, Jul, Oct 06:00 | `accountant:export` | last quarter's ZIP for the accountant (see [invoicing.md](invoicing.md#revenue-and-the-accountant-export-opp-09)) |

The billing round (renewals, reminders, expiry) is not in this list. n8n workflow 2 starts it every morning at 07:00 through the API. If n8n is down, run `ddev artisan billing:run` by hand. It is safe to run twice. See [billing.md](billing.md).

The bank import is not in the list either: it starts when finance uploads a statement (workflow 5). If n8n is down, `ddev artisan bank:import` imports every statement that waits or failed. See [payments.md](payments.md).

To see the list and the next run times: `ddev artisan schedule:list`. A failed job writes an error to the log (`storage/logs/`). The n8n error workflow (8) will turn that into an alert.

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
