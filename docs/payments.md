# Bank statements and payment matching (n8n workflow 5)

Before (handbook):
- Every Friday, Marieke put the KBC app next to the Excel sheet and looked for each payment by hand.
- Half of the transfers had no invoice number. Paid rows were coloured by hand, and two people got different totals.
- A customer who paid by bank transfer waited up to a week for their login.
- About 1.9 hours a week (OPP-05), plus the "paid, where is my login?" mails (OPP-07).

In the old export, only 309 of the 1,450 payments could be matched automatically, because the old invoices had no structured reference. Every new invoice has one (`+++000/0001/59543+++`), so a normal payment is now matched without anyone looking at it.

Now finance uploads the KBC export in the panel. A few seconds later the payments are in, matched, the paid orders are completed, and finance gets a mail with what is left to check.

```
 finance: /admin > Finance > Payments > "Upload bank statement" (KBC CSV)
      │
 Laravel: check the file (KBC columns, the business account, not uploaded before)
          store it privately + outbox event "bank.uploaded"      (one transaction)
      │
      └─► POST http://n8n:5678/webhook/bank-uploaded   {event, type}  + X-Loopcast-Token
                │
           n8n workflow 5 ──► POST /api/bank/imports {event}   (token "bank", ability bank:import)
                │               Laravel (App\Services\Payments\BankStatementImport):
                │               1. every incoming line → a payment (a line seen before is skipped)
                │               2. outgoing lines → costs, counted, not stored
                │               3. match: structured reference or invoice number + right amount → paid
                │                         amount + name only → a suggestion for a person
                │                         (amount + name of an old invoice already paid in the register → linked)
                │               4. a fully paid order is completed: access + confirmation mail
                │               5. the file is deleted; the counts are kept
                │
                          ──► mail to finance@  (counts and amounts only)
                          ──► POST /api/automation-runs   status: success
                │
           any failure ──► n8n workflow 8 (alert mail + "Automation runs")
```

| Course concept | Where |
|---|---|
| event trigger (webhook) | the upload sends `bank.uploaded`; workflow 5 starts on it |
| integrations | the Laravel API (HTTP + token), and SMTP (Mailpit locally) |
| error handling | the outbox retries delivery; the import step retries 3 times (30 s apart); workflow 8 alerts; a failed statement can be started again from the panel |
| human-in-the-loop | suggestions (amount + name) are confirmed in `/admin` > Payments; the mail says how many |
| no secrets in workflows | the JSON only names the credentials |

## Decisions

- **Decision:** finance uploads the file; no folder is watched. **Why:** a person starts it on Friday anyway (the bank has no API for a small business). A watched folder would leave files with customer bank data lying around, and is harder to secure.
- **Decision:** Laravel reads and matches, n8n starts it and reports. **Why:** matching changes invoices and access, so it must be exact and tested. n8n is the trigger, the mail and the alarm.
- **Decision:** no AI for matching. **Why:** a reference or an invoice number is a fixed rule. A model could guess a match, but a wrong guess marks the wrong invoice paid. The rules are cheaper, testable and explainable.
- **Decision:** amount + name is only a suggestion. **Why:** two people can pay the same amount, and names are written in many ways. A person confirms.
- **Decision:** one exception: amount + name of an old invoice that the old register already marked paid (green) is linked automatically. **Why:** two separate sources agree (the register and the bank), and the invoice is paid either way, so nothing changes for the customer. Without it, finance would have to click through about a thousand old payments. Open invoices still wait for a person.
- **Decision:** amount + name picks the latest invoice before the payment date. **Why:** a monthly customer pays the same amount every month; oldest-first linked the February transfer to January's invoice and shifted every month by one.
- **Decision:** a payment for an invoice that is already paid is never linked without a person, and "Confirm" is not offered for it. **Why:** customers sometimes pay twice (two transfers, or a transfer after paying online). Linking it would hide that the customer is owed a refund. The list shows "already paid: paid twice?"; finance refunds it and presses Ignore, or links it to another invoice. When an invoice gets paid, the other suggestions for it are checked again, so a stale one moves on to another open invoice or is left unlinked. Old invoices from the register keep the import's rules, so the history figures stay the same.
- **Decision:** the dashboard's "Overdue invoices" counts only the invoices the platform chases; the old open invoices from the Excel register are shown apart ("not chased"). **Why:** the reminders skip old invoices, so mixing them in made the tile look like work nobody is doing. Old invoices are never deleted: the numbers must stay complete for the accountant, and invoices are kept 7 years. The Revenue page still shows the full total.
- **Decision:** the file is checked before anything is kept. **Why:** another account's export, or a personal one, should never sit on the server.
- **Decision:** the file is deleted after the import. **Why:** the payments hold what is needed (date, amount, name, account, message). The file adds nothing but risk.
- **Decision:** the mail to finance has counts only. **Why:** mail is easy to forward; names and account numbers stay in the panel, behind a login.

## Where you see it

- `/admin` > Finance > **Payments**: the "Upload bank statement" button. The list shows the suggestions and the unlinked payments first, with "Confirm", "Link to invoice" and "Ignore".
- `/admin` > Finance > **Bank statements**: every upload, its status and its counts. A failed one has "Import again".
- `/admin` > Settings > **Automation runs**: one line per import ("statement #2: 5 new, 2 matched, 3 to check").
- Who: finance and admin can upload and confirm (`payments.manage`). Support cannot see payments.

## What breaks first, and what happens then

| Failure | What happens | Who notices |
|---|---|---|
| the wrong file (another account, an Excel file, the same file again) | refused at the upload, with the reason; nothing is stored | finance, at once |
| n8n is down | the statement waits ("waiting for n8n"); the outbox retries for about 5 hours. Or run `ddev artisan bank:import` | the status in Bank statements |
| the import fails halfway | the statement is marked failed with the error; the lines already imported stay. "Import again" skips them | the alert mail (workflow 8), and the status |
| the next export overlaps the last one | the lines already imported are counted as "already known", not added twice | the mail ("Already known: …") |
| a payment without reference, or with a typo | a suggestion, or not linked; a person decides | the mail ("To check: …") |
| a customer pays an invoice that is already paid | never linked on its own; no "Confirm", and "Link to invoice" refuses it | the warning in Payments ("already paid: paid twice?") |
| the mail server is down | the import is done; only the mail fails, after 3 tries → workflow 8 | the alert, and the counts in the panel |

**Tested live**, with a demo export from `bank:demo-statement`: upload → n8n → import in about 18 seconds. 2 orders were completed (access and confirmation mail), 2 suggestions and 1 unknown payment waited for a person, 1 cost was skipped, the file was deleted, and finance got the mail.

## Data and privacy

- The uploaded file holds customer names and account numbers. It is stored on the private disk, and deleted after the import. A file that was never imported is deleted after 30 days (`privacy:prune`).
- The payments are kept 7 years, with the invoices they settle (accounting rules).
- The list of uploads (counts only) is kept 1 year.
- n8n never sees bank data: it gets an event id, and the counts for the mail. Its successful runs are not saved.

## Try it

```bash
ddev artisan bank:demo-statement     # writes storage/app/demo/kbc-demo-….csv, paying some open invoices
```

Then upload that file in `/admin` > Finance > Payments > "Upload bank statement". Look in Mailpit for the mail to finance, and in Payments for what is left to confirm.

There need to be open invoices first: run `ddev artisan billing:run` for renewal and monthly invoices. A new order in the checkout is paid online, so it has no open invoice.

Tests: `tests/Feature/Payments/BankStatementTest.php` (upload checks, matching and completed orders, running twice, overlapping exports, failure and retry, the API token, the panel, retention).
