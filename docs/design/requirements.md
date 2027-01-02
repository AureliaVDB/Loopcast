# Requirements

Requirements for the to-be process in [README.md](README.md). Each one says where it comes from (an opportunity in the [opportunity log](../analysis/opportunity-log.md), or a rule from the handbook or the course) and how it is checked.

- **Priority (MoSCoW):** **M**ust, **S**hould, **C**ould, **W**on't (this time).
- **Checked by:** a Pest test in `tests/Feature/` (run with `ddev composer ci`), or "live" for a run through n8n that is described in the linked doc.
- **Status:** ✅ built and checked, ⏳ built, waiting for something outside the project, ❌ not built.

## Functional requirements

### Order and invoice

| ID | Requirement | Prio | Source | Checked by | Status |
|---|---|---|---|---|---|
| FR-01 | The checkout asks for every field an invoice needs (name, address, country; company and VAT number for companies) and refuses an order without them. | M | OPP-01 | `Site/CheckoutTest` | ✅ |
| FR-02 | A company VAT number is checked with VIES. Only a confirmed number gets the reverse charge; a rejected number, or no answer, means 21%. The customer sees the VAT before paying. | M | OPP-01, VAT rules | `Site/CheckoutTest`, `Money/InvoiceIssuerTest`, `Money/VatTest` | ✅ |
| FR-03 | VAT follows the rules: Belgium 21%, EU private 21%, EU company with a valid VAT number 0% with "VAT reverse charged", outside the EU 0%. | M | OPP-03, VAT rules | `Money/VatTest` | ✅ |
| FR-04 | Invoice numbers are `YYYY-NNNN`, consecutive, unique and without gaps, also when two orders are paid at the same moment. | M | OPP-03, the accountant | `DataModel/InvoiceNumberTest`, `Money/InvoiceNumberConcurrencyTest` | ✅ |
| FR-05 | Every invoice has a PDF with the current company details, and an open invoice has a structured payment reference. | M | OPP-03, OPP-05 | `Money/InvoiceIssuerTest` | ✅ |
| FR-06 | An issued invoice never changes and is never deleted; a correction is a credit note with its own number. | M | the accountant | `Money/InvoiceIssuerTest`, `Panel/MoneyActionsTest`, `Panel/AccessMatrixTest` | ✅ |
| FR-07 | Discount codes are applied by rule, with their end date; the discount comes off before VAT. | S | handbook (SUMMER26) | `Money/DiscountCodeTest`, `Money/InvoiceIssuerTest` | ✅ |
| FR-08 | One invoice per order, even when the request comes twice (an n8n retry, a double click). | M | reliability | `Money/InvoiceIssuerTest` | ✅ |

### Payment and access

| ID | Requirement | Prio | Source | Checked by | Status |
|---|---|---|---|---|---|
| FR-10 | A new order is paid online. Offline, a demo driver stands in; Stripe (test mode) uses the same interface. | M | OPP-01 | `Site/CheckoutTest`, `OfflineDefaultsTest` | ✅ |
| FR-11 | Finance can upload a KBC export in the panel. A file with the wrong columns, another account or one uploaded before is refused, and nothing is stored. | M | OPP-05 | `Payments/BankStatementTest` | ✅ |
| FR-12 | A payment with the structured reference or the invoice number and the right amount is matched without a person. | M | OPP-05 | `Payments/PaymentMatcherTest`, `Payments/BankStatementTest` | ✅ |
| FR-13 | A match on amount + name is only a suggestion; a person confirms it, links it to another invoice or ignores it. A payment for an invoice that is already paid (paid twice) is never linked without a person and cannot be confirmed. | M | OPP-05, human-in-the-loop | `Panel/PaymentReviewTest`, `Payments/PaymentMatcherTest` | ✅ |
| FR-14 | When an order is paid, access, the invoice and the confirmation mail happen together, and the event `order.paid` is recorded in the same transaction. | M | OPP-06, OPP-07 | `Site/CheckoutTest`, `Automation/OutboxTest` | ✅ |
| FR-15 | A new customer chooses their own password through a link that works for 60 minutes. No password is ever mailed. | M | OPP-06, security | `Site/CustomerLoginTest` | ✅ |
| FR-16 | On `order.paid`, n8n mails the team and sends the customer a getting-started mail (workflow 1). A renewal is not treated as a new customer. | S | OPP-06 | live, see [automation.md](../automation.md); `Billing/BillingApiTest` | ✅ |
| FR-17 | A customer can reset a forgotten password with an expiring link. The answer is the same whether the address exists or not. | S | OPP-15 | `Site/CustomerLoginTest` | ✅ |
| FR-18 | A customer can download invoices and change the details for the next invoices (VAT number, PO number, address). | S | OPP-14 | `Site/AccountTest` | ✅ |
| FR-19 | A team owner manages the seats of a team licence; a removed seat loses access. | S | OPP-13 | `Site/AccountTest`, `Panel/SeatsTest`, `Site/WatchAccessTest` | ✅ |

### Renewal and expiry

| ID | Requirement | Prio | Source | Checked by | Status |
|---|---|---|---|---|---|
| FR-20 | A yearly or team plan gets its renewal invoice 30 days before the end date. | M | OPP-10 | `Billing/BillingRunTest` | ✅ |
| FR-21 | A running monthly plan gets one invoice each month. | M | OPP-04 | `Billing/BillingRunTest` | ✅ |
| FR-22 | Reminders go out 14 days before and on the end date, and 7 and 21 days after the due date; one at a time, never on top of a recent invoice mail. | M | OPP-08, OPP-10 | `Billing/BillingRunTest` | ✅ |
| FR-23 | Access stops the day after the end date, even if nobody changed the status. A team gets 14 days of grace. | M | OPP-11 | `Site/WatchAccessTest`, `Billing/BillingRunTest` | ✅ |
| FR-24 | A monthly plan whose invoice is unpaid after its 30-day term loses access. | M | OPP-12 | `Billing/BillingRunTest` | ✅ |
| FR-25 | Every Friday finance gets the list of invoices 30 or more days overdue. | S | OPP-08 | `Billing/BillingApiTest`; live, see [billing.md](../billing.md) | ✅ |
| FR-26 | A customer can stop and resume their own renewal; an open renewal invoice of a stopped plan gets a credit note. | S | OPP-10 | `Billing/BillingApiTest`, `Billing/BillingRunTest` | ✅ |
| FR-27 | A rerun of the daily round changes nothing that was already done. | M | reliability | `Billing/BillingRunTest` | ✅ |

### Support mail (with the AI component)

| ID | Requirement | Prio | Source | Checked by | Status |
|---|---|---|---|---|---|
| FR-30 | Every mail to support@ becomes a ticket with a team, a deadline of one working day and a fixed receipt; a reply lands in its own ticket. | M | OPP-16 | `Support/TriageTest`, `Support/SupportApiTest` | ✅ |
| FR-31 | A mail that looks like an attack is flagged: no receipt, no draft, never sent to the AI. | M | the inboxes hold phishing | `Support/TriageTest` | ✅ |
| FR-32 | A draft answer is built from the customer's own data (open invoice, lessons); a weak match gives no suggestion. | S | OPP-07, OPP-16 | `Support/TriageTest` | ✅ |
| FR-33 | Nothing reaches a customer until a staff member presses "Send answer", except the fixed automatic answers of FR-62. | M | human-in-the-loop | `Support/TicketPanelTest` | ✅ |
| FR-62 | Forgot password, video won't play, and "paid, no login" with a real recent payment get their fixed answer at once instead of the receipt. Never for flagged mail, replies, or when only the AI sees the category; one per ticket; can be switched off. See [support.md](../support.md#automatic-answers). | S | OPP-15, OPP-07 | `Support/AutoAnswerTest`; on the old mailbox: 31–44% of mail | ✅ |
| FR-61 | Flagged tickets are together under "Spam"; support empties it with one button, after a confirmation. Answered ones are kept, and the audit log records who deleted how many. See [support.md](../support.md#the-spam-folder). | S | the inboxes hold phishing | `Support/SpamFolderTest` | ✅ |
| FR-63 | With the Claude driver, a ticket that waits for a person gets a draft written by Claude in the customer's language, from the masked mail and our own facts only; a foreign link, an error or the daily limit keeps the fixed draft; never for flagged mail, imported mail or automatic answers. See [support.md](../support.md#drafts-written-by-ai). | S | OPP-15, the AI component | `Support/AiDraftTest`; live: a French mail got a French draft from Sonnet with the right price and only our links, 0 errors, see [support.md](../support.md#drafts-written-by-ai) | ✅ |
| FR-34 | Claude Haiku picks the category: one of 9, from masked text, without tools; on any error the rules decide. | M | the AI component | `Support/TriageTest`, `Ai/ClaudeAiClientTest` (fake API), live: `support:compare-ai` on 494 old mails (0 errors, 96% the same as the rules), see [support.md](../support.md#the-ai-component) | ✅ |

### Newsletter (workflow 6)

| ID | Requirement | Prio | Source | Checked by | Status |
|---|---|---|---|---|---|
| FR-47 | Marketing writes a newsletter, sends a test to themselves, and approves it with a send time; it cannot be approved without a test of the current text. | S | OPP-21 | `Newsletter/NewsletterTest` | ✅ |
| FR-48 | The newsletter goes out one mail per person, in batches of at most 90 a minute, through n8n; marketing gets the counts when it is done. | S | OPP-21 | `Newsletter/NewsletterTest`, live, see [newsletter.md](../newsletter.md) | ✅ |
| FR-49 | Every newsletter has a personal one-click unsubscribe link and the `List-Unsubscribe` headers. | M | OPP-21, GDPR | `Newsletter/NewsletterTest` | ✅ |
| FR-50 | Visitors sign up with double opt-in; customers switch the newsletter on and off on the account page. | S | OPP-21, GDPR | `Newsletter/NewsletterTest` | ✅ |
| FR-51 | The old list is imported: customers stay, the others get one confirm mail, and "unsubscribe" replies are taken off. | S | data migration | `Newsletter/NewsletterTest` | ✅ |

### Social post drafts (workflow 4)

| ID | Requirement | Prio | Source | Checked by | Status |
|---|---|---|---|---|---|
| FR-53 | A lesson added in the panel gives marketing one draft post per platform (LinkedIn, X, Instagram, YouTube) with the course link, and a mail that they are ready. | S | OPP-22 | `Social/SocialDraftsTest`, live, see [automation.md](../automation.md#workflow-4-new-lesson--social-post-drafts) | ✅ |
| FR-54 | Claude writes the drafts from the lesson's title, course and summary only, without tools; a missing, too long or link-holding post gets the standard text. | S | OPP-22 | `Social/SocialDraftsTest` (fake driver), live: one lesson, 4 of 4 drafts by Claude, see [automation.md](../automation.md#workflow-4-new-lesson--social-post-drafts) | ✅ |
| FR-55 | Nothing is posted by the platform: marketing edits, copies and marks each post as posted; edited and posted posts are never replaced. | M | human in the loop | `Social/SocialDraftsTest` | ✅ |

### Lesson pages (lesson writer)

| ID | Requirement | Prio | Source | Checked by | Status |
|---|---|---|---|---|---|
| FR-64 | Content staff upload or paste a lesson script and get a draft summary, description, chapters and tools shown, written by Claude from the script only (no customer data, no tools, never a guessed version); nothing is saved until they check it and press Save. Without usable AI output the draft is filled from the script's SAY and DO lines. See [lesson-pages.md](../lesson-pages.md). | C | OPP-18 (video checklist), no record of tool versions | `Content/LessonWriterTest`; live: the real lesson 4 script (.docx) gave a full page from Sonnet in 4 s, 8 chapters in script order, no links, no guessed version, see [lesson-pages.md](../lesson-pages.md#tested-live) | ✅ |
| FR-65 | The lesson page shows the description, the chapters and the tools shown; the website search also finds lessons by their summary and description. | C | "which video explains X" (10% of support mail) | `Content/LessonWriterTest` | ✅ |

### Ask LoopCasts (help assistant)

| ID | Requirement | Prio | Source | Checked by | Status |
|---|---|---|---|---|---|
| FR-56 | A logged-in customer asks a question on the website and gets course links and the fixed answer for the common support questions at once. See [ask-loopcasts.md](../ask-loopcasts.md). | S | OPP-16, support mix | `Site/AskLoopcastsTest` | ✅ |
| FR-57 | Claude picks the topic and up to 3 courses from the published catalogue and writes a short answer, from the masked question, without tools; a bad reply, an error or the daily limit gives the keyword rules and full-text search. | S | the AI component | `Site/AskLoopcastsTest` (fake driver), live: 6 questions, 6 of 6 answered by Claude, 0 errors, about 1 s each, see [ask-loopcasts.md](../ask-loopcasts.md#measured-with-claude) | ✅ |
| FR-58 | Facts and links come from our own texts; questions about money, access, refunds or cancelling always offer "send to support". | M | human-in-the-loop | `Site/AskLoopcastsTest` | ✅ |
| FR-59 | "Send to support" makes a normal ticket (attack check, receipt, approved answer) with the customer's own text, once. | S | OPP-16 | `Site/AskLoopcastsTest` | ✅ |

### Other

| ID | Requirement | Prio | Source | Checked by | Status |
|---|---|---|---|---|---|
| FR-60 | A local-only command simulates customers (orders, support mail, bank payments, seat changes, sign-ups, questions) through the normal code, without AI unless asked for (`--real-ai`: real AI steps and AI-written customer mail, capped by the daily AI limit), kept apart in the evaluation figures. See [operations.md](../operations.md#simulated-customers-demo). | C | demo, course | `Operations/CustomerSimulatorTest`, live: 8 events, 2 mails became tickets with drafts through n8n, the order ran workflow 1 | ✅ |
| FR-40 | The old orders, invoices, users and bank export can be imported; every import can run twice and prints what it skipped or fixed. | S | data migration | `Imports/LegacyImportTest` | ✅ |
| FR-41 | A revenue overview and a quarterly export for the accountant. | C | OPP-09 | `Reports/AccountantExportTest` | ✅ |
| FR-52 | Every Friday the admin gets the week's figures (money, orders, subscriptions, support, newsletter, automation) by mail, compared with the week before, without customer data. | C | OPP-09 | `Reports/WeeklyReportTest`, live, see [automation.md](../automation.md#workflow-9-weekly-kpi-report) | ✅ |
| FR-42 | Automatic recurring payments (direct debit). | W | scope | – | ❌ needs a payment provider contract |
| FR-44 | A real payment provider (Stripe in test mode) behind the same interface as the demo driver; only a signed webhook with the right amount marks an order paid. See [customer-side.md](../customer-side.md#paying-with-stripe-test-mode). | C | OPP-01 | `Site/StripePaymentTest`, live: a monthly plan paid with the test card; the webhook arrived in 2 s, gave invoice M26-12-002 and the welcome mail, and n8n ran workflow 1 | ✅ |
| FR-43 | Workshop quotes and refund decisions stay with a person; a refund request is only routed to the admin. | W (automation) | OPP-25, OPP-26 | `Support/TriageTest` | ✅ |
| FR-45 | Staff can ask questions about customers, payments, invoices, revenue, tickets and lessons in their own AI client, through an MCP server. See [mcp.md](../mcp.md). | S | course | `Mcp/StaffAssistantTest` | ✅ |
| FR-46 | Each staff member makes and revokes their own assistant token (90 days, shown once). | S | course | `Mcp/StaffAssistantTest` | ✅ |
| FR-66 | From the same AI client, staff can ask for three small actions: resend an invoice, send a password link, 1 to 14 extra days of access. The assistant only writes a request; nothing happens until a staff member approves it in the panel, which checks everything again and does it once. See [mcp.md](../mcp.md#actions-with-approval). | C | invoice copies (15%) and forgot password (25%) of the support mix, course | `Mcp/AssistantActionsTest`; live over HTTP: a support token got the 3 action tools, `resend_invoice` made a request and sent nothing, approving sent one mail with the PDF, a second approve did nothing | ✅ |
| FR-67 | Assistant requests have fixed limits: mail only to the address on file, customer logins only, extra days at most once a month per plan, 20 requests per person a day, valid for 24 hours. | C | prompt injection, phishing ("send it to this other address") | `Mcp/AssistantActionsTest` | ✅ |

## Non-functional requirements

### Reliability

| ID | Requirement | Prio | Checked by | Status |
|---|---|---|---|---|
| NFR-01 | An event from Laravel reaches n8n even if n8n is down for a while: it is stored first (outbox) and retried. | M | `Automation/OutboxTest` | ✅ |
| NFR-02 | Nothing fails silently: every HTTP and mail step in n8n retries 3 times, then workflow 8 alerts the admin and logs the run. | M | live, see [automation.md](../automation.md) | ✅ |
| NFR-03 | A mail is marked as read only after Laravel accepted it; the same mail twice never makes two tickets. | M | `Support/SupportApiTest`, `Support/TriageTest` | ✅ |
| NFR-04 | The same bank line or export uploaded twice is counted once. | M | `Payments/BankStatementTest` | ✅ |
| NFR-05 | A nightly encrypted backup of the database and the files, and a check that proves it restores. | M | `Operations/BackupTest` | ✅ |
| NFR-06 | Every 5 minutes the platform's parts are checked (database, storage, video storage, scheduler, backup age, events to n8n), and Laravel checks n8n. The admin gets one mail when something is down for two checks in a row, and one when it is back. | S | `Operations/MonitoringTest`, live (MinIO stopped and started) | ✅ |
| NFR-07 | A newsletter send can stop at any point and carry on without sending anyone a mail twice; a failed mail is tried 3 times; a mail server that refuses pauses the send. | M | `Newsletter/NewsletterTest` | ✅ |

### Security

| ID | Requirement | Prio | Checked by | Status |
|---|---|---|---|---|
| NFR-10 | No secrets in the workflow JSON or in git: workflows only name credentials from n8n's credential store; `.env.example` holds placeholders. | M | `Automation/CredentialsTest` | ✅ |
| NFR-11 | One API token per workflow, with only the abilities that workflow needs, at most 120 calls a minute. A replaced token stops at once. | M | `Automation/ApiTest` | ✅ |
| NFR-12 | Passwords are stored with bcrypt. An old MD5 password works once and is then replaced. | M | `Auth/LegacyPasswordTest`, `Site/CustomerLoginTest` | ✅ |
| NFR-13 | Logins pause after five wrong passwords; the answer never tells whether an address exists. | M | `Site/CustomerLoginTest` | ✅ |
| NFR-14 | Staff roles decide what each person may see and change; nobody can delete invoices, payments, orders or customers. Admin and finance must use two-factor login. | M | `Panel/AccessMatrixTest`, `DataModel/PanelAccessTest`, `Site/SecurityTest` | ✅ |
| NFR-15 | Every staff change is in the audit log. | M | `DataModel/AuditLogTest`, `Panel/UsersAndAuditTest` | ✅ |
| NFR-16 | Customer-written text never drives an action: the AI gets no tools and only returns a label. | M | `Support/TriageTest` | ✅ |
| NFR-17 | Video links are signed and short-lived; drafts are closed to customers. | S | `Site/WatchAccessTest` | ✅ |
| NFR-18 | The staff AI assistant changes nothing by itself (action tools only make a request a person approves in the panel), shows each person only the tools their role allows, accepts only a personal assistant token of active staff, and logs every tool call. | M | `Mcp/StaffAssistantTest`, `Mcp/AssistantActionsTest` | ✅ |

### Privacy (GDPR)

| ID | Requirement | Prio | Checked by | Status |
|---|---|---|---|---|
| NFR-20 | The AI gets as little personal data as possible: e-mail addresses, links, IBANs, VAT and phone numbers are masked first. | M | `Support/TriageTest` | ✅ |
| NFR-21 | n8n gets an event id and only the fields a workflow needs; the outbox keeps no event data; mails to finance hold counts and amounts only; successful n8n runs are not saved. | M | `Automation/ApiTest`, `Payments/BankStatementTest`; workflow settings | ✅ |
| NFR-22 | Data is deleted on a schedule: tickets 2 years after closing, the audit log 2 years, inactive customers after 3 years (with a warning first), invoices and payments after 7 years. | M | `Operations/RetentionTest`, `Support/TicketPanelTest` | ✅ |
| NFR-23 | A customer can download their data and ask for erasure; invoices stay for the accountant. | M | `Site/PrivacyTest` | ✅ |
| NFR-24 | An uploaded bank file is deleted after the import (30 days if it is never imported). | M | `Payments/BankStatementTest` | ✅ |
| NFR-25 | The staff AI assistant returns masked e-mail addresses, no addresses, VAT numbers, IBANs or mail texts, and short lists only. | M | `Mcp/StaffAssistantTest` | ✅ |
| NFR-26 | Every newsletter address has a recorded basis; an unconfirmed one is removed (7 days for a sign-up, 30 days for the old list); an unsubscribed one keeps only its hash. No open or click tracking. | M | `Newsletter/NewsletterTest` | ✅ |

### Operability

| ID | Requirement | Prio | Checked by | Status |
|---|---|---|---|---|
| NFR-30 | The whole environment starts from the repository (DDEV, with n8n, MinIO and Mailpit as services); nothing is installed by hand. | M | the [README](../../README.md) setup | ✅ |
| NFR-31 | The demo runs offline: fake payment, VIES and AI drivers, and all mail to Mailpit. Tests never reach an outside service. | M | `OfflineDefaultsTest` | ✅ |
| NFR-32 | Code quality is checked on every change: tests (Pest), style (Pint) and static analysis (Larastan) in `ddev composer ci`. | S | `ddev composer ci` | ✅ |
| NFR-33 | A support mail is a ticket within a minute; a bank export is imported within a minute of the upload. | S | live, see [support.md](../support.md) and [payments.md](../payments.md) | ✅ |
| NFR-34 | Staff can see the state of the automation in the panel: automation runs, bank statements, billing mails. | S | `Panel/PagesRenderTest` | ✅ |
| NFR-36 | The AI spending is capped: at most `AI_DAILY_LIMIT` calls a day for all AI steps together; above it every step uses its fallback, nothing stops. | S | `Support/AiDraftTest` | ✅ |
| NFR-35 | One read-only page shows every n8n workflow (trigger, last seen, last report, today's counts, late or failed) and every scheduled job (last and next run). | S | `Operations/AutomationOverviewTest` | ✅ |
