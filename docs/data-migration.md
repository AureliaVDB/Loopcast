# Data migration: from the old Dropbox to the platform

The old business ran on Excel sheets, a PHP members table and a bank export. Four artisan commands move that data into the platform's database. They clean it, link it together, and list everything a person should check.

How to run them: see [README → Importing the old data](../README.md#importing-the-old-data).

## Principles

| Principle | How |
|---|---|
| The source files are never changed | The Dropbox is mounted **read-only**. The `ADMIN` folder with the password sheet is not mounted at all. |
| Run it as often as you like | Every row has a stable key (`legacy_ref` such as `orders-2026:row-17`, the e-mail, the Vimeo id, or a hash of the bank line). A second run reports only "unchanged". |
| All or nothing | Each command runs in one database transaction. `--dry-run` runs everything and then rolls back. |
| Nothing disappears silently | Every change is reported as **fixed** (cleaned automatically), **skipped** (not imported, with the reason) or **review** (imported, but a person should check it). The full list goes to `storage/app/private/import-reports/*.csv`. That folder is git-ignored because it holds customer data. |
| Guess as little as possible | **Decision:** a missing value (a course level, the amount of a Black Friday discount) stays empty and goes on the review list. **Why:** a guess would look like real data. |
| Audit log | One audit entry per import run, with the counters. There is no entry per imported row. |
| The SQL dump is read as data | The `INSERT` lines of the old users table are parsed, never executed. |

The **snapshot date** (`LEGACY_SNAPSHOT_DATE`, default 2026-06-30) is the day the old exports were taken. Access status (active or expired) is computed as of that day. It also helps to read dates: `05/08/2026` in a June export can only mean 8 May.

## The four imports

### 1. `import:catalogue`: courses and videos

Sources: `Courses/course catalogue.xlsx` and `Courses/vimeo export 2026-06-30.csv`

- **Level synonyms:** easy → beginner, medium → intermediate, expert → advanced. An empty level stays empty, for review.
- **Status:** live → published, retired → archived.
- **Publish dates** in any format. A date without a year (`24 okt`) is replaced by the first Vimeo upload of that course.
- **Missing price:** the handbook price is used (€39, or €49 for advanced courses), for review.
- **Vimeo videos** are linked to their course by folder name. The lesson number comes from the title (`… — 05`).
- **The catalogue and Vimeo are compared:** different video counts, and total durations more than 10% apart, are listed. This is the "website and Excel disagree" problem.
- **Videos that are not private on Vimeo** are listed.

### 2. `import:customers`: customers, orders, logins, access

Sources: `ADMIN/orders 2025.xlsx`, `ADMIN (new)/orders 2026.xlsx`, `Website/users table export 2026-06-30.sql`

| Problem in the source | What the import does |
|---|---|
| Upper-case e-mails, trailing spaces | trimmed and lower-cased; the e-mail is the customer's identity |
| Typing slips (`name@example,com`, `@@`) | repaired, listed for review |
| Dates as `05/01/2026`, `5-1-26`, `6 jan`, Excel numbers, US order | read as day/month; month/day only when day/month is impossible or later than the export |
| `BE`, `Belgium`, `België`, `belgie`, `B`, `Holland`, … | ISO country codes |
| `€ 149`, `149,00`, `149.00` | cents (integers) |
| VAT numbers with dots and spaces | `BE0123456789`; implausible numbers listed for a VIES check |
| Red row = account created | order status **paid**; with an invoice number but not red: awaiting payment; otherwise pending |
| Same person, same product, within a week, one without an invoice number | the extra row is skipped as a duplicate |
| `course: webhooks` in the remark | linked to the catalogue course "Webhooks from zero" |
| `PO number 45-2291 must be on invoice` | stored as the customer's PO number |
| Black Friday / SUMMER26 mentioned, but the list price in the sheet | the code is stored; the amount is listed for review |
| The same login listed twice in the users table | merged into one login; each row still gives its own subscription |
| MD5 passwords | **Decision:** kept in `legacy_password_md5` only; no plain or bcrypt password is created. **Why:** the first login can then force a reset. |
| Login still active after its end date | **Decision:** marked **expired**. **Why:** the paid period is over; the login is listed so it can get a renewal offer. |
| Team seats | the "team" logins are linked to their company's licence by e-mail domain. **Decision:** shared mail domains (more than 20 people, e.g. example.com) are never used for this. **Why:** they do not belong to one company. |
| Seat names only in an Excel comment | listed for review (no e-mail addresses, so no access) |
| Lotte's conflicted copy | **Decision:** **not imported**. **Why:** it drifted away from the main sheet, and merging two versions automatically could overwrite the right value with the wrong one. A person decides. Rows that are only in the copy, and fields that differ, are listed for review. |

### 3. `import:invoices`: the invoice register

Source: `ADMIN (new)/Facturen 2026.xlsx` (sheets `2026` and `monthly`)

- **Linking:** each invoice is linked to the order that carried the same number. Monthly invoices are linked by e-mail to the monthly subscription.
- **Fill colour:** green → paid, orange → partially paid (wrong amount), no colour → open.
- **Duplicates:** numbers used twice are kept as they were issued (`is_legacy`) and listed for the accountant. The database refuses duplicates only for new invoices.
- **Gaps:** missing numbers are listed.
- **Number counters** continue after the highest legacy number, so the next invoice can never collide with an old one.
- **Totals that don't add up** (`180,92` for 149 + 31,29) are recomputed and listed.
- **Credit notes** are linked to the invoice they correct, which becomes "credited".
- **VAT rule:** derived from the amounts and the customer. 0% to a Belgian customer, or to an EU customer without a VAT number, is listed as a probable error.
- **Monthly paid-until:** the old site had no end date for monthly subscriptions. It is now one month after the last invoice before the first overdue one. Subscribers who stopped paying become expired and are listed.

### 4. `import:bank`: KBC export and payment matching

Source: `ADMIN (new)/bank/KBC export 2026-01-01 to 2026-06-30.csv` (`--file=` for another export). New statements are uploaded in the panel instead, see [payments.md](payments.md). Both read the file the same way (`App\Services\Payments\KbcStatement`)

- **Costs** (outgoing amounts) are not customer payments. They are skipped and totalled.
- **Matching rules**, strongest first:
  1. Belgian structured reference `+++123/4567/89012+++` with the right amount → **matched**, invoice paid
  2. invoice number in the message (`factuur 2026-0149`, `2026 0032`, `20260262`, `Inv. 0190`, `M26-03-017`) with the right amount → **matched**; with a different amount → **suggested**
  3. same amount and the same name as an invoice (case and accents ignored) → **suggested** only; the latest invoice before the payment date is picked
  4. the same, for an invoice the old register already marked paid (green) → **matched** (method `register_paid`): the register and the bank agree, and the invoice was paid anyway
- **Decision:** suggestions are confirmed by a person (human-in-the-loop). **Why:** a name and an amount are not proof. Rule 4 is the exception, because the register is a second source.
- **Suggestions are checked again** on every run, so a rule change also reaches old suggestions.
- **A person's decision wins:** a confirmed or ignored payment is never changed by a later run.
- **"Paid according to the bank, but not green in the register"** is listed. These are the colour mistakes.

## Result on the company data (snapshot 2026-06-30)

Counts only. The per-row lists stay in the git-ignored report files.

| | Imported | Notes |
|---|---|---|
| Courses | 60 | 4 without a level, 11 without a price, 11 with a duration that differs from Vimeo |
| Videos | 599 | 3 not private on Vimeo, 0 with captions |
| Orders | 997 | 1,007 rows: 10 duplicates skipped, 7 e-mail typos repaired |
| Customers | 910 + 852 | from orders, plus 852 known only from a login (older customers) |
| Logins | 1,940 | all with an MD5 password, so all need a reset; 20 listed twice and merged |
| Subscriptions | 1,459 + 95 team licences | 118 logins were active after their end date → expired (123 rows in the users table; 5 were older duplicates of a team login) |
| Team seats | 315 | 5 licences have more active seats than they paid for |
| Invoices | 282 + 1,272 monthly | gaps 0023, 0088, 0241; 0029 and 0071 used twice; 3 totals recomputed; 3 Belgian invoices without VAT |
| Monthly subscribers | 212 | 9 stopped paying unnoticed → expired |
| Bank lines | 1,450 payments + 36 costs | 1,330 matched automatically (309 by invoice number, 1,021 already paid in the register), 115 suggested for confirmation, 5 not linked |
| Conflicted copy | not imported | 2 orders only in the copy, 1 different invoice number, 10 different seat lists: listed for Lotte |

A full run takes about 4 minutes. A second run takes about 40 seconds and changes nothing.
