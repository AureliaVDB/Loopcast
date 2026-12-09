# Design (to-be)

The to-be process for the chain chosen in the [analysis](../analysis/README.md): order-to-cash, including renewal and expiry, plus the support mail that holds the AI component.

## Contents

| Document | What it answers |
|---|---|
| [to-be-order-to-cash.bpmn](to-be-order-to-cash.bpmn) / [img](img/to-be-order-to-cash.svg) | Order → online payment → access and onboarding; renewal and monthly invoices paid by bank transfer and matched from the bank export |
| [to-be-renewals.bpmn](to-be-renewals.bpmn) / [img](img/to-be-renewals.svg) | The daily renewal round, reminders, expiry, and finance's Friday list |
| [to-be-support.bpmn](to-be-support.bpmn) / [img](img/to-be-support.svg) | Support mail → ticket, with the risk check, the AI classification and human approval |
| [../evaluation.md](../evaluation.md) | How the to-be scores on time, cost, reliability, security and privacy |
| [requirements.md](requirements.md) | Functional and non-functional requirements, their priority, where they come from and how each one is checked |

The models use the same layout as the as-is models, so the two can be put side by side. To edit one, open the `.bpmn` file at [demo.bpmn.io](https://demo.bpmn.io), change it, and download both the `.bpmn` and an SVG back into this folder.

## Who does what

The as-is lanes were people (Lotte, Marieke). In the to-be the lanes say who or what does the work:

| Lane | Role in the to-be |
|---|---|
| **Platform (Laravel)** | Decides and stores everything that must be correct: invoice numbers, VAT, payments, access, expiry. One source of truth instead of Excel colours. |
| **n8n** | Starts things and does the side work: schedules, webhooks, mails, alerts. It only talks to the platform through its API, with one token per workflow. |
| **Finance (Marieke)** | Uploads the bank export, confirms the uncertain matches, follows up the invoices that stay unpaid. |
| **Support (Lotte)** | Reads the tickets, checks the drafts and presses Send. Handles the flagged mails by hand. |

The people keep the judgement calls. Everything that is a fixed rule moved to the platform.

## Order-to-cash

![To-be order-to-cash](img/to-be-order-to-cash.svg)

| As-is step (Lotte / Marieke) | To-be |
|---|---|
| Read a free-text order mail, mail back for missing data (1 in 3) | The checkout asks for every field; a VAT number is checked with VIES while the customer types |
| Type the order into `orders 2026.xlsx` | The order is a database row; no copy to keep in sync |
| Word template + calculator, next number by hand | The invoice is made by the platform: the number is taken inside a database lock (no gaps, no duplicates), VAT by rule, a structured payment reference on every open invoice |
| KBC app next to Excel, colour the paid rows | A new order is paid online in the checkout. Renewal and monthly invoices can be paid by bank transfer: finance uploads the KBC export, a reference or invoice number with the right amount is matched without a person, and amount + name becomes a suggestion that a person confirms |
| phpMyAdmin insert, password = first name + number, MD5 | Access starts when the order is paid; the confirmation mail has a set-password link (60 minutes). No password is ever mailed |
| The customer waits up to a week | A new customer: at once, the order is paid online. A renewal paid by transfer: as soon as finance uploads the export |

Any failed n8n step goes to workflow 8: an alert mail to the admin and a line in "Automation runs". Nothing fails silently.

## Renewals and expiry

![To-be renewals](img/to-be-renewals.svg)

| As-is | To-be |
|---|---|
| 80–100 renewal mails a month, written by hand | A renewal invoice 30 days before the end date, mailed by workflow 2 |
| The second reminder goes out about half the time | Reminders 14 days before and on the end date, then 7 and 21 days after the due date, each on its day |
| 123 ended accounts still worked | Access is checked against the end date; a team gets 14 days of grace |
| Stopped monthly payments go unnoticed | A monthly invoice on the 1st; unpaid after its 30-day term, access stops |
| Reminders once a month, from memory | Every Friday finance gets the list of invoices 30+ days overdue: two reminders, then a person |
| Stopping means a mail to the shared mailbox | "Stop renewal" on the account page; access runs to the paid end date, and an open renewal invoice gets a credit note in the next round |

## Support mail (the AI component)

![To-be support](img/to-be-support.svg)

Every mail to support@ becomes a ticket with a team, a deadline (1 working day) and a draft built from the customer's own data. The rules check for attacks first. A flagged mail gets no receipt, no draft and never goes to the AI. A person reads every draft and presses Send.

**Why AI fits here:** customers describe the same problem in many ways and in two languages ("grey box at work", "player stays black", "video laadt niet"). Keyword rules miss the unusual ones. Claude Haiku only picks one of 9 categories, from text where e-mail addresses, IBANs, VAT and phone numbers are masked. It has no tools, and if it fails the rules decide. Details in [support.md](../support.md#the-ai-component).

## Changed since the analysis

The analysis ([scope.md](../analysis/scope.md)) was written before the build. Five things changed.

**Decision:** the AI component classifies support mail (OPP-16), not order mails (OPP-02). **Why:**
- With the checkout, orders by mail become rare (about 10% in the estimate). There is little left to extract.
- Support mail is 60–80 mails a week, about 5.8 h of work. Sorting it well saves more than extracting a few orders.
- Creating orders from mail text means turning untrusted input into money data. The inboxes hold phishing and manipulation attempts. A category that only routes a ticket is a much smaller risk.
- An order that still arrives by mail becomes a ticket in "Other"; a person answers with the checkout link.

**Decision:** renewal timings changed from "reminders at 30/14/0 days, invoice reminders at +14/+30" to "renewal invoice at 30 days before, reminders at 14 and 0 days before, then 7 and 21 days after the due date, and the Friday list at 30". **Why:** the renewal invoice itself is the first mail, so it needs no separate reminder. Two reminders after the due date, then a person, is clearer than more automatic mails. Details in [billing.md](../billing.md).

**Decision:** finance uploads the bank export in the panel; no folder is watched and there is no daily import. **Why:** the bank has no API for a small business, so a person downloads the file anyway. An upload leaves no files with bank data lying around. The login wait after a bank transfer now depends on how often finance uploads; the upload takes a minute, so daily is possible. Details in [payments.md](../payments.md).

**Decision:** a new order is paid online; bank transfer is only for the invoices the platform makes itself (renewal and monthly). The analysis had "forcing customers to pay online" under *decided against*. **Why:**
- With an online payment, access starts at once. A new customer never waits for the next bank upload.
- A first order by transfer needs an invoice before the money is there. Invoice numbers may have no gaps, so an order that is never paid would still need a credit note.
- Companies that pay by transfer mostly do so for the yearly renewal and the team licence. Those invoices have a structured reference and are matched from the bank export.
- The checkout uses a demo payment driver offline. A real payment provider (Mollie, for Bancontact and cards) plugs into the same `PaymentGateway` interface; it is not connected yet.

**Decision:** the platform creates the account, the invoice and the confirmation mail when an order is paid; n8n only sends the team notice and the getting-started mail. **Why:** access and the invoice must happen together or not at all, so they belong in one database transaction. The mails that may come a minute later are n8n's work.

## Not built

- **The live AI run.** The Claude driver is built and tested against a fake API; it runs for real once the API key is available. Everything else in the chain works without it.
- The video file pipeline: upload, transcripts, subtitles and chapters (OPP-18, OPP-19). The demo lessons have no real video files. The social post drafts (OPP-22, workflow 4) are built without it, from the lesson's title and summary. After the core was done, the scope widened from the order chain to the rest of the company's routine work: uptime monitoring (workflow 7), the staff AI assistant ([mcp.md](../mcp.md)), the newsletter (workflow 6, [newsletter.md](../newsletter.md)) and the weekly KPI report (workflow 9, [automation.md](../automation.md#workflow-9-weekly-kpi-report)) are built.
