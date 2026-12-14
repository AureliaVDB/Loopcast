# Scope and expected gain

> This is the scope as analysed before the build. Five things changed in the design: the AI component classifies support mail instead of order mails, the renewal timings, the bank import by upload, new orders are paid online (bank transfer is for renewal and monthly invoices), and which mails Laravel and n8n send. See [Changed since the analysis](../design/README.md#changed-since-the-analysis).

## 1. The process chain: order-to-cash, including renewal and expiry

**From the moment a customer orders, through the invoice and the payment, to a working login, and on to the renewal, the reminder or the switch-off at the end of the subscription.**

**Decision:** I chose this chain over the others. **Why:**

1. **It's where the admin time goes.** It takes about 14 h a week of manual work today (about 23 h at the handbook's volume), spread over Lotte and Marieke. The work grows with the number of customers. So it is exactly what blocks the goal of reaching 3,000 customers "without hiring more admin staff".
2. **It's where the costly mistakes are.** Duplicate and missing invoice numbers (the accountant's red line), wrong VAT, a PDF sent to the wrong customer, 123 expired accounts that still work, stopped monthly payments nobody notices.
3. **Customers feel it.** A customer who pays waits up to a week for a login. "Paid, where is my login?" is 15% of all support mail.
4. **It can be measured.** Every step leaves a trace (order, invoice, payment, account), so before and after can be compared with numbers rather than impressions.
5. **It has every ingredient the project asks for**: a time trigger, an event trigger, several integrations, human approval and a natural place for one AI step.

## 2. In scope

| Part | What changes | Where it runs |
|---|---|---|
| Order intake | A checkout form with required fields and a live VIES check replaces the free-text mailto link | Laravel |
| Orders that still arrive by mail | Classified and turned into a draft order; a person confirms | n8n + **AI (Claude Haiku)**, human approval |
| Invoicing | Generated when paid: gapless `YYYY-NNNN` number inside a database transaction, VAT rules with reverse charge, PDF; monthly invoices by schedule | Laravel (correctness) + n8n (schedule, mail) |
| Payments | Online payment (fake driver / Stripe test mode) **or** bank transfer with a structured reference; the KBC CSV is imported and matched; uncertain matches go to a review queue | Laravel (matching) + n8n (import trigger) |
| Onboarding | `order.paid` webhook: account (bcrypt), set-password link, welcome mail and invoice mail | Laravel event → n8n workflow |
| Renewal and dunning | A daily schedule: reminders at 30/14/0 days, invoice reminders at +14/+30 days, automatic expiry | n8n cron → Laravel API |
| Error handling | Every failed workflow alerts and is logged in the platform | n8n error workflow |

The platform around it (catalogue, video player, staff back office, self-service account pages) is the stage this chain runs on. It is built in Laravel, but the graded process chain is the one above.

## 3. Out of scope, and what I decided against

| Decided against | Why |
|---|---|
| **Automating workshop quotes** | 4–6 a year, each one different, and Marieke enjoys writing them. Almost nothing to gain, and goodwill to lose. |
| **Automating refund and cancellation decisions** | These are judgement calls ("we are generous, but it depends"). They are only routed to Marieke as a ticket. |
| **AI for VAT, invoice numbers, payment matching or expiry** | These are fixed rules. Rules are cheaper, testable and explainable. An LLM there would only add cost and uncertainty. |
| **Letting AI send anything to a customer on its own** | Mail content is untrusted input (the inboxes contain phishing and manipulation attempts). The AI only drafts and classifies; a person approves. |
| **Keeping Excel or Google Sheets as the register** | The current pain *is* a shared spreadsheet: conflicted copies, colour codes, no locking. A database with transactions is the fix. |
| **A bank API (PSD2) connection to KBC** | Access and approval take longer than the project. A daily CSV upload plus structured references gets most of the benefit. |
| **Forcing customers to pay online** | Companies often pay by bank transfer. Both stay possible; transfers become matchable through the structured reference. |
| **Automatic recurring payments (direct debit)** | It would remove the monthly invoicing work entirely, but it needs a payment provider contract and mandates. This is a "two more weeks" item. |
| **Building accounting into the platform** | The accountant keeps her own system. She gets a quarterly export (PDFs + CSV) instead of a ZIP she has to retype. |
| Video pipeline, newsletter, social posts, monitoring | Real opportunities (see the [opportunity log](opportunity-log.md)), but separate chains. They are Phase 2, only after the core is done. |
| Password manager, offboarding the ex-intern, rotating credentials | Urgent, but organisational rather than automation. Listed as recommendations. |

## 4. How the chain meets the project requirements

| Requirement | In this chain |
|---|---|
| Trigger | **Event**: the Laravel webhook `order.paid` → onboarding workflow. **Time**: a daily cron → renewals and dunning |
| At least two integrations | Laravel API (Sanctum token), SMTP (Mailpit locally), payment provider (fake driver / Stripe test mode), bank CSV import, Claude API |
| Error handling | A global n8n error workflow (alert + logged in the platform); retries on HTTP nodes; nothing fails silently |
| No secrets in the workflow | Credentials live in the n8n credential store and `.env`; exported workflow JSON holds only credential names |
| One AI component, and why AI | **Classifying incoming customer mail and extracting order data from free text.** The mails are unstructured, in Dutch and English, and phrased in endless ways. Keyword rules break on them; a language model handles them well. The output is a *suggestion* with a category and extracted fields, and a person approves it. Until the API key is available, a rule-based fake driver stands in, so the rest of the chain never depends on it |
| Human-in-the-loop | Approval of AI drafts; confirmation of fuzzy payment matches |

## 5. Expected gain

### Time (hours per week)

| Part | Now (measured volume) | After | Basis |
|---|---|---|---|
| Order intake (OPP-01/02) | 1.6 | 0.1 | ~10% still arrive by mail and need a confirm click **[A]** |
| One-off invoices (OPP-03) | 1.5 | 0.25 | weekly check of the generated invoices **[A]** |
| Monthly invoices (OPP-04) | 2.4 | 0 | generated by schedule (the check is included above) |
| Payment matching (OPP-05) | 1.9 | 0.3 | ~15% of payments need a confirm in the review queue **[A]** |
| Account creation (OPP-06) | 1.6 | 0 | automatic |
| "Paid, where is my login?" mails (OPP-07) | 0.9 | 0.2 | most disappear once logins are immediate **[A]** |
| Invoice reminders (OPP-08) | 0.7 | 0.1 | disputes only |
| Revenue and accountant (OPP-09) | 0.3 | 0 | dashboard and export |
| Renewal mails (OPP-10) | 1.9 | 0.1 | exceptions only |
| Team seats, invoice copies, VAT/PO (OPP-13/14) | 1.2 | 0.35 | self-service; PO number and credit-note cases remain **[A]** |
| **Total** | **≈ 14 h** | **≈ 1.4 h** | **≈ 12.6 h a week saved** |

- At the handbook's volume (35 orders a week) the same calculation gives **≈ 23 h now against ≈ 1.5 h after**.
- Over 46 working weeks that is about **580 hours a year** at the measured volume, or about 1,000 at the handbook's.
- **At 3,000 customers** (×2.1) the manual chain would take about **30 h a week**, nearly a full-time job, against about 3 h with the automation. That is the company's growth goal in one line.

### Money

- **Unpaid access stops.** 123 accounts were active after their end date: 63 yearly subscriptions (€149) and 60 team seats (= 12 team licences at €599). That is up to **€16,600 a year** of access not paid for. It's an upper bound, since not all of these customers would have renewed.
- **Outstanding invoices get chased**: an estimated €4,000 open today, and stopped monthly payments get noticed.
- **Fewer corrections**: no more credit notes for wrong VAT, no duplicate numbers to explain to the accountant.

### Quality and customer experience

- **Login waiting time**: from up to 7 days to minutes after an online payment, and at most one working day after a bank transfer (daily import).
- **Invoice numbers**: gapless and unique by construction (database transaction), checked by an automated test.
- **Security**: no MD5, no passwords by mail, no phpMyAdmin for day-to-day work.

### Assumptions to check, and how I will measure

- **[A]** marks my own estimates where the handbook gives no minutes. I will check them with Lotte and Marieke, or flag them as assumptions in the defence.
- **Volume**: the handbook says 35 a week, the files say 10–12. Both are reported.
- The evaluation will re-measure from the platform itself: orders per week, time from payment to login, share of payments auto-matched, number of manual confirmations, workflow failures caught by the error workflow, and AI cost per month.
