# Evaluation

How the to-be process ([design](design/README.md)) scores on time, cost, reliability, security and privacy, compared with the as-is ([analysis](analysis/README.md)).

- **Measured** figures come from `ddev artisan report:evaluation` (see [Re-measuring](#re-measuring)), run on the imported company data plus the live test runs. The report prints counts and durations only.
- **[A]** marks an estimate. The handbook gives no minutes for these steps, so they need checking with the team after a few weeks of real use.
- Time is given in hours. Turning hours into money depends on who does the work, so that is left to the reader.

## Summary

| | Before | After |
|---|---|---|
| Manual work in the order-to-cash chain | ≈ 14 h a week (≈ 23 h at the handbook's volume) | ≈ 1.4 h a week **[A]** |
| Invoice numbers used twice / missing | 2 / 3 in the old register | 0 / 0 (36 platform invoices; also tested with parallel requests) |
| Bank payments that could be matched without a person | 21% (309 of 1,450 in the old export) | every new invoice carries a structured reference; a payment that uses it is matched by itself |
| Waiting for a login after paying | up to a week | a new order: at once (paid online); a renewal paid by transfer: the day finance uploads the bank export (median 0 days in the test runs) |
| Plans still giving access after their end date | 123 in the old users table | 0: access is checked against the end date; 441 plans were marked expired by the first run |
| Renewal mails typed by hand | 80–100 a month | 0 (36 renewal invoices made and mailed by the first run) |
| Support mail never answered | 65 of 497 (13%) | each mail is a ticket with an owner, a deadline and an "overdue" filter |
| Attack mails read by whoever opened them | 3 in the old mailbox | flagged before anyone reads them, never sent to the AI (3 of 3) |
| Failed automation steps nobody notices | – (no automation) | 0 silent failures: every failure is retried, then reported by workflow 8 |
| A part of the platform down | noticed when a customer mails | one mail to the admin within 10 minutes (workflow 7), and one when it is back |
| Revenue for a quarter | summed by hand from the green rows; two people got different totals | one page, the same figure every time; the accountant's ZIP is ready on the first day of the quarter |
| Running cost of the AI component | – | measured: about 1.3 cents for the 497 old support mails, so about 1 cent a month at 60–80 mails a week; social drafts about half a cent per lesson |

Of the 59 functional requirements, 58 are met and 1 is not built (direct debit, which was a "won't"). All 30 non-functional requirements are met. See [requirements.md](design/requirements.md).

## Time saved

The "before" hours come from the analysis ([scope.md §5](analysis/scope.md#5-expected-gain)), at the volume in the company's files (10–12 orders a week).

| Part | Before (h/week) | After (h/week) | How the "after" is known |
|---|---|---|---|
| Order intake (OPP-01/02) | 1.6 | 0.1 | the checkout refuses incomplete orders; a few orders still arrive by mail and get the checkout link **[A]** |
| One-off invoices (OPP-03) | 1.5 | 0.25 | made by the platform; a weekly look at the list **[A]** |
| Monthly invoices (OPP-04) | 2.4 | 0 | made by the daily round on the 1st |
| Payment matching (OPP-05) | 1.9 | 0.3 | upload, then confirm the suggestions **[A]**; see the note below |
| Account creation (OPP-06) | 1.6 | 0 | access starts when the order is paid |
| "Paid, where is my login?" (OPP-07) | 0.9 | 0.2 | logins are immediate; a draft with the payment reference for the rest **[A]** |
| Invoice reminders (OPP-08) | 0.7 | 0.1 | two automatic reminders; the Friday list for the rest |
| Revenue and accountant (OPP-09) | 0.3 | 0 | the revenue page; the ZIP is made on the first day of each quarter, and sending it takes a few minutes a quarter |
| Renewal mails (OPP-10) | 1.9 | 0.1 | made and mailed by the daily round; exceptions only |
| Team seats, invoice copies, VAT/PO (OPP-13/14) | 1.2 | 0.35 | self-service on the account page **[A]** |
| **Total** | **≈ 14** | **≈ 1.4** | **≈ 12.6 h a week saved** |

- The total matches what the analysis expected (12.6 h).
- Over 46 working weeks this is about **580 hours a year**. At the handbook's volume (35 orders a week) the same steps take ≈ 23 h now and ≈ 1.5 h after.
- At 3,000 customers the manual chain would take about 30 h a week. With the platform it stays at about 3–4 h, without hiring more admin staff. That was the company's goal.

**Payment matching, measured.** In the old export only 21% of the payments could be matched by rule, because the old invoices had no structured reference and most transfers said only "loopcasts". The demo bank export in the test run was built to include hard cases: 5 of 11 payments were matched by themselves, 4 became suggestions and 2 stayed unlinked. The real share depends on how many customers copy the reference from the invoice. That is the first figure to re-measure after a month (**[A]**: about 85%).

**Newsletter** (OPP-21, workflow 6) is outside the chain's total too. Before: about 3 h every Thursday for 69 BCC batches, plus unsubscribe replies by hand. After: writing stays the same; the test, the approval and reading the summary take about 10 minutes, and unsubscribes handle themselves. That is about **2.8 h a week** saved **[A]**. See [newsletter.md](newsletter.md).

**Weekly KPI report** (workflow 9) saves no hours the analysis counted: nobody made a weekly report before. What it adds is the same figures every Friday, from the same queries as the panel, instead of a total summed by hand once in a while. See [automation.md](automation.md#workflow-9-weekly-kpi-report).

**Social posts** (OPP-22, workflow 4) are outside the chain's total too. Before: about 1.5 h per lesson to write the same news four times, two lessons a week. After: reading, editing and copying four drafts, about 15 minutes per lesson. That is about **2.5 h a week** saved **[A]**. In the live run Claude wrote all four drafts for a lesson in one call. See [automation.md](automation.md#workflow-4-new-lesson--social-post-drafts).

**Lesson pages** (part of the video checklist, OPP-18) are outside the chain's total too. Before: about 20–25 minutes per new lesson for the description and the chapters, twice a week. After: checking the writer's draft, about 5 minutes. That is about **0.7 h a week** saved **[A]**, and each lesson now records the tool versions it shows. See [lesson-pages.md](lesson-pages.md).

**Assistant requests** (resend an invoice, send a password link, a few extra days) save no hours that were counted: invoice copies are already self-service on the account page, and most password mails get the automatic answer. They save the switch between screens for the cases that are left: the staff member asks in the chat, then approves with one click. See [mcp.md](mcp.md#actions-with-approval).

**Ask LoopCasts** answers on the website what half of the support mail asks (password, playback, which video, team seats, part of invoices), with links. No time saving is counted yet: it depends on how many customers use it instead of mailing. The staff list shows it (questions, thumbs up or down, how many went on to support), so after a month the drop in support mail can be measured. See [ask-loopcasts.md](ask-loopcasts.md).

**Support mail** (OPP-16) is outside the chain's total, but it holds the AI component. Before: about 5.8 h a week for sorting, finding the customer and typing the answer. After: sorting, finding the customer and the first draft are done; reading, checking and sending remain for the mails that are not answered automatically. Forgot password, video won't play and "paid, access works" (31% to 44% of the old mailbox) are answered within a minute without a person, which brings the remaining work to about 1.6 h a week **[A]**. On the old mailbox, the Claude classifier gave a category to 18 mails the rules had left in "Other" (15 "which video explains X", 3 playback), so fewer mails wait for a person to sort them.

## Cost

Running costs per month:

| Item | Cost | Note |
|---|---|---|
| Ask LoopCasts (Claude Haiku) | < €0.05 a day | measured: about 1,950 input and 125 output tokens per answer ($0.00026), at most 200 AI answers a day (`HELP_AI_DAILY_LIMIT`); after that the free keyword rules answer |
| AI classification (Claude Haiku) | < €0.10 | about 300 mails a month × about 1,000 input and 300 output tokens, at $0.10 / $0.50 per million tokens. Even ten times more mail stays under €1 |
| Support drafts (Claude Sonnet) | < €1 | about $0.004 a ticket, only for tickets that wait for a person: about 200 a month once the automatic answers are taken out |
| Lesson pages and social drafts (Claude Sonnet) | < €0.10 | about half a cent each per lesson, two lessons a week |
| Staff AI assistant | €0 on the platform | the staff member's own AI client does the reasoning; the platform only runs the tools |
| n8n | €0 | self-hosted, on the same server |
| Server for Laravel, Postgres, n8n and MinIO | about €10–25 **[A]** | one small VPS; today's static host costs €10.89 |
| Mail sending | €0–10 **[A]** | an SMTP service; today's mail host limits batches to 100 recipients |
| Online payments | per transaction | the payment provider's fee; bank transfers cost nothing |
| Maintenance | about 1 h a month **[A]** | updates, the yearly token rotation (`ddev n8n-setup`), a look at "Automation runs" |

**Decision:** Haiku, not a larger model, for the classification. **Why:** it only picks one of 9 labels from a short mail. A larger model costs more and adds nothing there; if Haiku is unsure, the rules decide anyway.

What it saves, apart from hours:
- **Access not paid for stops.** 123 plans gave access after their end date; up to €16,600 a year (an upper bound: not all of them would have renewed).
- **Open invoices get chased.** The Friday list held 221 old-register invoices more than 30 days overdue. Before, the open amount was a guess (about €4,000).

## Reliability

**What makes it reliable:**
- Everything that must be exact runs in Laravel, inside database transactions: invoice numbers, VAT, payments, access.
- More than 550 automated tests run on every change (`ddev composer ci`). They include parallel invoice numbering, running every import and round twice, and the failure paths.
- Every step can run twice without harm: an invoice per order, a ticket per mail (Message-ID), a bank line once, a reminder once.
- Events to n8n are stored first and retried for about 5 hours (the outbox). Each n8n step retries 3 times, then workflow 8 alerts the admin and logs the run in the panel.

**What happened in the live tests:**
- 8 workflow runs, all successful; 7 events delivered, 0 lost.
- During the bank import test n8n was restarting. The first delivery got an error, and the outbox delivered it on the next try. The customer would not have noticed.
- After `ddev n8n-setup` replaced the tokens and the webhook secret, the scheduler kept the settings it had started with, so the events waited instead of going out. Now `ddev n8n-setup` restarts the scheduler and PHP as well.

**What breaks first:**

| Failure | Effect | Who notices |
|---|---|---|
| n8n is down | mails and onboarding come later; nothing is lost, access and invoices are not affected | no line in "Automation runs"; failed events in red |
| the mail server is down | billing mails stay pending; receipts are skipped and logged | the alert mail (workflow 8) |
| nobody checks the suggestions | bank payments without a reference wait; those customers wait for access | the count in finance's import mail |
| the API tokens expire (after a year) | every workflow fails with "Authorization failed" | an alert mail every run |
| a part of the platform is down (database, storage, MinIO, the scheduler) or the newest backup is too old | depends on the part; customers notice first when the site is down | the "DOWN" mail from workflow 7 within 10 minutes |
| the whole server is down | everything stops, both watchers included | **nobody, yet**: needs one outside check on `/up` |

The last row is the main gap left. Workflow 7 and `monitor:n8n` run on the same machine as the platform, so they cannot report its loss. A free outside uptime service that checks `/up` would close it.

## Security

The old setup's main problems, and what replaced them. Details in [security.md](security.md).

| Old | Now |
|---|---|
| `login.php`: SQL injection, hard-coded database password | no hand-written SQL with user input; credentials only in `.env` |
| passwords stored as MD5, mailed in plain text | bcrypt; a set-password link (60 minutes); no password is ever mailed |
| shared logins; the ex-intern still had access | one login per person with a role; disabled logins are logged out at once; two-factor login for admin and finance |
| passwords in `paswoorden.xlsx` | not used, not imported, not in git; secrets in `.env` and n8n's credential store |
| backups to a USB drive about 2 Fridays in 3, never restored | nightly encrypted backups; a weekly automatic restore check |
| phishing read and pasted into ChatGPT | attack mails flagged before anyone reads them; the AI only sees masked text and has no tools |
| no record of who changed what | audit log on every staff change |
| customer data pasted into ChatGPT on private accounts to answer questions | the staff AI assistant: per-role tools, own token, masked e-mail, every call logged; it changes nothing by itself, actions wait for a person's approval in the panel ([mcp.md](mcp.md)) |

What is still open:
- No outside uptime check yet: the monitoring runs on the same server (see above).
- Rate limits are per IP address; a captcha or a firewall would be the next step.
- The passwords sheet, the old FTP password and the ex-intern's Dropbox access are organisational. They are listed as recommendations (OPP-24), not automated.

## Privacy (GDPR)

Where the customer's data goes:

| Place | What it gets | How long |
|---|---|---|
| Laravel and Postgres | everything, behind a login and roles | invoices and payments 7 years; tickets 2 years after closing; inactive customers erased after 3 years |
| n8n | an event id, and only the fields a workflow needs; successful runs are not saved | failed runs 14 days |
| mails to finance | counts and amounts only, no names | – |
| the AI (Anthropic) | the mail text with e-mail addresses, IBANs, VAT and phone numbers masked; nothing about the customer; never a flagged mail | per Anthropic's API terms |
| the AI for social drafts (Anthropic) | a lesson's title, course and summary, written by staff; no personal data | per Anthropic's API terms |
| the AI for lesson pages (Anthropic) | the lesson script, written by staff; no personal data | per Anthropic's API terms |
| the staff AI assistant (the staff member's AI client) | what one answer needs: names, masked e-mail, invoice and payment status, counts; never addresses, VAT numbers, IBANs or mail texts | per the AI provider's terms; each tool call is in the audit log |
| newsletter list | e-mail, first name, the basis for each address; one mail per person, no tracking | while subscribed; unconfirmed 7 or 30 days; unsubscribed: only a hash |
| bank files | names and account numbers | deleted after the import |
| backups | everything, encrypted | up to 12 months |

- Customers can download their data and ask for erasure from the account page. Invoices stay for the accountant, as the law requires, and the erasure mail says so.
- The [GDPR register](gdpr-register.md) lists every processing activity, its legal basis, how long the data is kept and who else gets it. Processors are covered by their standard processing agreements, accepted with each account. Before going live, the website still needs a privacy notice.

## What I would do with two more weeks

1. Check the AI's labels against the corrections staff make in the panel after a month, starting with the 18 old mails where it disagreed with the rules.
2. Add an outside uptime check on `/up`, and move n8n to another machine, so a lost server is noticed too.
3. Take Stripe out of test mode: a live key, a webhook endpoint in the Stripe dashboard on the public URL, and the processing agreement (the code is the same).
4. Ask the accountant to check one quarterly ZIP, and adjust the columns to what her software imports.
5. Re-measure after a month of real use: the share of payments matched by themselves, the hours with Lotte and Marieke, and the time from payment to access.

## Re-measuring

```bash
ddev artisan report:evaluation                     # everything in the database
ddev artisan report:evaluation --since=YYYY-MM-DD  # only what happened from that date on
```

It prints, per section: orders by source, invoice numbers used twice or missing, payments per source and how many were matched without a person, days from bank booking to access, renewal mails and expiry, support tickets (answered, in time, flagged, sorted by rules or AI), and n8n runs and events. The old register and the platform's own records are counted apart, so the before and after come from the same database.

It is read-only and prints counts and durations only: no names, e-mail addresses or account numbers (`tests/Feature/Reports/EvaluationReportTest.php` checks this).
