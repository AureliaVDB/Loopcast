# Renewals and payment reminders (n8n workflow 2)

Before (handbook):
- 80 to 100 renewal mails a month, typed by hand: about one working day.
- The second reminder went out about half the time.
- Plans that were not renewed kept working: about 120 were found still active, some for over a year. Monthly subscribers who stopped paying went unnoticed.
- About €4,000 outstanding (a guess: nobody could list it).
- 210 monthly invoices made by hand on the first Friday of the month.

Now Laravel decides every morning what is due, and n8n sends it. Nobody types a renewal mail. Every reminder goes out on its day, access ends on the date it should, and finance gets a list every Friday.

```
 n8n workflow 2, every morning 07:00
   ──► POST /api/billing/run           (token "billing")   Laravel: App\Services\Billing\BillingRun
   ──► GET  /api/billing/notices       the mails that are due, ready to send
   ──► SMTP (Mailpit locally)          one mail per notice, From billing@, Reply-To support@
   ──► POST /api/billing/notices/{id}/sent    only after the mail went out
   ──► POST /api/automation-runs       the round's counts ("renewal_invoices: 36, expired: 441, ...")

 n8n workflow 2, every Friday 08:00
   ──► GET  /api/billing/overdue       invoices unpaid for 30+ days (numbers and amounts only)
   ──► mail to finance@

 any failure ──► workflow 8 (alert mail + "Automation runs" in the panel)
```

## What happens when

**Yearly and team plans**

| Day | What |
|---|---|
| end − 30 | renewal invoice (new number, VAT as today, structured payment reference), due on the end date; mail "Your plan renews on …" |
| end − 14 | still unpaid: reminder "14 days left" |
| end | still unpaid: reminder "ends today"; access stops after this day |
| end + 1 | the plan is marked expired. **A team** keeps access 14 more days (`grace_until`), so five people are not locked out over a late bank transfer |
| due + 7 / due + 21 | friendly reminder, then a firm one |
| due + 30 | on finance's Friday list: a person calls, agrees a payment plan or credits the invoice |

Those 14 extra days for a team are a grace period: time to pay before access stops.

Paying extends the plan to the invoiced period. The customer can pay by bank transfer with the reference, or with "Pay online" on the account page. Paying early costs no days, and paying late gains none, because the period does not move. An expired plan comes back at once.

**Monthly plans**: on the 1st, every running monthly plan gets one invoice for the month. A plan bought on the 10th keeps its own rhythm. The customer can keep watching while that invoice is within its 30-day term. If it is still unpaid after that, access stops. Reminders come at 7 and 21 days overdue, as above.

**Stopping**: the customer presses "Stop renewal" on the account page, or staff switch off "Renews automatically" on the subscription. Access continues until the paid end date. An open renewal invoice gets a credit note in the next round, so the books stay right and the number sequence stays gapless.

## Why it is built like this

- **Decision:** Laravel decides, n8n delivers. **Why:** invoices (gapless numbers, VAT) and access must be exact and atomic, so the rules are in tested PHP. n8n is the time trigger, the mail sender and the alarm. A rerun or retry of the round changes nothing: each step checks what was already done, and a database lock stops two rounds from making two invoices.
- **Decision:** no AI here, on purpose. **Why:** dates and amounts follow fixed rules, and a language model would only add risk. The AI component is in support triage ([support.md](support.md)).
- **Decision:** no payment link in the mails. **Why:** mailed payment links are what phishing looks like. The mail has the bank details and the structured reference, which the bank import matches automatically. It also links to the account page, where "Pay online" is.
- **Decision:** the old register is left out of the reminders. **Why:** the old bank data is incomplete, so a reminder could go to a customer who already paid. Those 221 invoices go to finance's list instead, marked "old register: check the bank first".
- **Decision:** one reminder at a time. If a mail was not sent before the next one was due, only the newest goes out, and no reminder comes on top of an invoice mailed in the past 7 days. **Why:** two mails about the same invoice in a few days look careless and confuse the customer.
- **Decision:** two reminders, then a person. After 21 days nothing more is automatic; the Friday list is the human-in-the-loop step. **Why:** a third automatic mail rarely helps. A phone call, a payment plan or a credit note does, and those need a person.

## Where you see it

- `/admin` > Finance > **Billing mails**: every mail the round decided on, sent or not, and why not. Finance, admin and support can see it.
- `/admin` > Subscriptions: "Renews automatically", and the grace date when there is one.
- The customer's account page: the renewal date, "Stop renewal" / "Keep renewing", and "Pay online" next to an open invoice.
- `/admin` > Settings > Automation runs: one line per round with the counts. A morning without a line means the round did not run.

## What breaks first, and what happens then

| Failure | What happens | Who notices |
|---|---|---|
| n8n is down for a day | no round: invoices and reminders come a day late, but nothing is skipped (the next round catches up). Access still ends on time: it is checked against the dates, not set by the round | no line in "Automation runs"; the failure alert if n8n is running but failing |
| the mail server is down | "Send the mail" retries 3 times, then workflow 8. The notices stay pending and go out with the next round | alert mail, and pending lines in Billing mails |
| the mail went out but "Mark as sent" failed | the customer may get the same mail again the next morning (a double reminder is better than none) | the alert mail |
| one customer's data breaks the invoice (e.g. VAT) | that customer is skipped and the error is logged; the round goes on | the log; the plan gets no renewal invoice |
| a bank payment has no reference | it is matched on amount and name as a suggestion; a person confirms it in `/admin` > Payments, which extends the plan | Payments review list |
| a customer pays twice | both payments are kept on the invoice; finance refunds by hand | Payments |

**Tested live** on the imported data:
- 36 renewal invoices made, mailed through n8n and marked as sent.
- 441 plans that were still active after their end date were marked expired. The handbook guessed 120 still working; the old users table shows far more.
- The Friday list held 221 old-register invoices.

## Data and privacy

- The mails hold the customer's first name, invoice number, amount and the account link. No address or VAT number.
- The Friday list has invoice numbers, amounts and days overdue only. No names or addresses.
- An erased customer gets no mail (the notice is marked "customer erased").
- n8n keeps no data of successful runs (`saveDataSuccessExecution: none`). It keeps failed runs for 14 days.
- The billing mail log is kept 2 years. Pending mails are never deleted (`privacy:prune`, see [operations.md](operations.md#data-retention-privacyprune)).

## Try it

```bash
ddev artisan billing:run                    # the round for today (what n8n calls), prints the counts
ddev artisan billing:run --date=2027-01-01  # as if it were that day (test data only: it really makes invoices)
```

Then open `/admin` > Finance > Billing mails. To send the mails, run workflow 2 in the n8n editor ("Execute workflow" on "Every morning 07:00"), and look in Mailpit.

Tests: `tests/Feature/Billing/` (the round day by day, payment and access, the API and its tokens, the mail texts, the account page).
