# GDPR register (records of processing, art. 30)

What personal data the platform processes, why, for how long, and who else gets it. It covers the platform: Laravel, Postgres, n8n, MinIO and the backups. The old Dropbox files are listed at the end, because they still hold personal data.

How the rights of the customer work in practice (download my data, delete my account) is in [security.md](security.md#privacy-gdpr). The retention job is in [operations.md](operations.md#data-retention-privacyprune).

## Controller

| | |
|---|---|
| Controller | LoopCasts BV, Fietsstraat 12 bus 2, 9000 Gent, BE 0712.345.678 |
| Contact for privacy questions | support@ (the shared support mailbox); erasure and access requests also from the account page |
| Responsible person | Marieke De Smet (founder) |
| Data protection officer | none |

**Decision:** no data protection officer. **Why:** art. 37 only requires one for public bodies, or when the core business is large-scale monitoring of people or special categories of data. LoopCasts sells video courses to about 1,400 customers and processes no special categories.

## Processing activities

### 1. Customer accounts and access

| | |
|---|---|
| Purpose | give paying customers and team-seat holders access to the courses |
| People | customers; team members named by a team owner |
| Data | name, e-mail, password (bcrypt hash), last login, viewing progress per video, sessions, team seats |
| Legal basis | contract (art. 6(1)(b)) |
| Source | the customer at checkout; the team owner for seats; the old users table (imported once) |
| Recipients | nobody outside LoopCasts; the server host as processor |
| Kept | while there is a plan, a lifetime course, an order or a login in the last 3 years; then a warning mail and anonymisation 30 days later |

### 2. Orders, invoices and VAT

| | |
|---|---|
| Purpose | sell, invoice, apply the right VAT, keep the accounts |
| People | customers, including contact persons of company customers |
| Data | name, company, address, country, VAT number, PO number, orders, discount codes, invoices (a snapshot of the billing details) |
| Legal basis | contract (art. 6(1)(b)); legal obligation for the invoices (art. 6(1)(c): Belgian accounting and VAT law) |
| Source | the customer at checkout and on the account page; the old orders and invoice sheets (imported once) |
| Recipients | the accountant (quarterly ZIP, see [invoicing.md](invoicing.md#revenue-and-the-accountant-export-opp-09)); the EU VIES service (only the VAT number, to check it) |
| Kept | invoices and the payments that settle them: 7 years after the end of their year, also after erasure (art. 17(3)(b)); the rest of the order with the customer (activity 1) |

### 3. Payments and bank matching

| | |
|---|---|
| Purpose | see which invoices are paid, so access starts and reminders stop |
| People | people and companies who paid (or were paid) through the KBC account |
| Data | payer name, IBAN, payment message, amount, date |
| Legal basis | contract (art. 6(1)(b)); legal obligation (accounting) |
| Source | the KBC export, uploaded by finance; with `PAYMENT_DRIVER=stripe` also Stripe's webhook (session id and amount) |
| Recipients | the accountant (payer name and amount only, no IBAN or message); Stripe, for online payments: e-mail address, product name, amount, order id (card details are typed on Stripe's page and never reach the platform) |
| Kept | payments: 7 years, with their invoice; the uploaded bank file: deleted right after the import, or after 30 days if never imported |

### 4. Renewal and payment reminder mails

| | |
|---|---|
| Purpose | tell customers that a plan ends or an invoice is unpaid |
| People | customers |
| Data | e-mail, name, the invoice and its amount; a log of which mail went out when |
| Legal basis | contract (art. 6(1)(b)) |
| Recipients | the mail provider (processor) |
| Kept | the mail log: 2 years |

### 5. Support

| | |
|---|---|
| Purpose | answer questions within one working day |
| People | anyone who mails support@: customers and non-customers |
| Data | sender name and e-mail, the mail text, staff notes and answers, the category |
| Legal basis | contract for customers (art. 6(1)(b)); legitimate interest for others (art. 6(1)(f): answering a question someone asked) |
| Source | the sender |
| Recipients | the mail provider; **Anthropic (AI), only when it is switched on**: for sorting (`SUPPORT_CLASSIFIER=ai`) the mail text with e-mail addresses, IBANs, VAT and phone numbers masked; for a draft (`SUPPORT_AI_DRAFTS`) the same masked text plus the fixed draft (invoice numbers and amounts, or lessons), never the name or e-mail address. Never a mail flagged as an attack. See [support.md](support.md#drafts-written-by-ai). |
| Kept | 2 years after the ticket is closed; at once on an erasure request; spam (flagged, never answered) when staff empty the spam folder |

**Decision:** the AI only sorts the mail into a category; a person reads and sends every answer. **Why:** art. 22 (no decision with an effect on a person by a machine alone), and data minimisation: a category needs no name or address.

### 6. Automation (n8n)

| | |
|---|---|
| Purpose | send the onboarding, team and billing mails, and import the bank files, without manual work |
| People | new customers |
| Data | an event id; when a workflow fetches details: first name, e-mail, product, amount, country, invoice number |
| Legal basis | contract (art. 6(1)(b)) |
| Recipients | none: n8n runs on the same server, self-hosted |
| Kept | n8n run data: 14 days; successful runs of the support and monitoring workflows are not saved; the platform's event and run reports (no personal data): 1 year |

### 7. Staff accounts and the audit log

| | |
|---|---|
| Purpose | give each staff member their own login and role, and know who changed what |
| People | staff and freelancers |
| Data | name, e-mail, role, password (bcrypt), two-factor secret and recovery codes (encrypted), last login; the audit log of every change they make |
| Legal basis | legitimate interest (art. 6(1)(f): security and accountability) |
| Kept | logins: until the person leaves (disabled by admin; never erased automatically); audit log: 2 years, entries about invoices and payments 7 years, about GDPR requests 5 years |

### 8. GDPR requests

| | |
|---|---|
| Purpose | prove that access and erasure requests were answered in time |
| People | customers who asked |
| Data | which login, the type of request, dates, what was done (counts only) |
| Legal basis | legal obligation (art. 6(1)(c), art. 5(2) accountability) |
| Kept | 5 years after it was handled |

### 9. Security and technical logs

| | |
|---|---|
| Purpose | find faults and attacks; limit login attempts |
| People | visitors, customers, staff |
| Data | IP address (rate limits, kept minutes in the cache), API calls (which token and route, never the content), errors |
| Legal basis | legitimate interest (art. 6(1)(f): keeping the platform safe) |
| Kept | application logs: 1 year |

Uptime monitoring (workflow 7) processes no personal data: it only checks counts and ages. The weekly KPI report (workflow 9) holds counts and amounts only, no names, addresses or invoice lines.

### 10. Backups

| | |
|---|---|
| Purpose | restore the platform after a fault or a lost server |
| People | everyone above |
| Data | everything above, encrypted (AES-256) |
| Legal basis | the same as the data itself; legitimate interest for keeping a copy |
| Recipients | the backup storage (processor, in production on another machine or provider) |
| Kept | newest of each day for 7 days, of each week for 4 weeks, of each month for 12 months |

**Decision:** an erased customer stays in older backups for up to 12 months. **Why:** a backup cannot be edited without breaking it, and it is encrypted. After a restore, `privacy:prune` runs and the erasures done since the backup date are done again (the GDPR requests list shows them).

### 11. Staff AI assistant

| | |
|---|---|
| Purpose | let staff answer business questions ("did this customer pay?") without opening several screens or pasting data into a private AI account |
| People | customers a staff member asks about |
| Data | name, company, masked e-mail, country, plans, invoice numbers, amounts and status, payments, the number of open tickets |
| Legal basis | legitimate interest (art. 6(1)(f): running the business; the same data staff already see in the panel) |
| Source | the platform |
| Recipients | the staff member's AI client and its provider (for Claude: Anthropic). See [mcp.md](mcp.md#privacy). |
| Kept | the platform stores no questions or answers; the audit log keeps who called which tool for which customer id (2 years); a request for an action (with the reason the AI wrote) 1 year, or until the customer is erased; the provider per its API terms |

**Decision:** the same rights as the panel, masked e-mail, no addresses, VAT numbers, IBANs or mail texts. **Why:** data minimisation (art. 5(1)(c)): an answer about a payment needs a status, not a postal address.

**Decision:** the three action tools (resend an invoice, send a password link, extra days) only make a request; a person approves it in the panel, and mail only goes to the address on file. **Why:** no decision about a customer is made by the AI alone (art. 22), and the AI cannot send personal data to an address it was given.

### 12. Newsletter

| | |
|---|---|
| Purpose | a weekly mail about new videos and offers |
| People | subscribers: customers, and others who signed up |
| Data | e-mail address, first name (optional), status, the basis and its date, the date on the old list; who got which newsletter; for an unsubscribed address only its hash and the date |
| Legal basis | consent (art. 6(1)(a)) for sign-ups, by double opt-in, and for confirmed addresses from the old list; for customers the soft opt-in of the Belgian Code of Economic Law (similar products, with an unsubscribe link in every mail) |
| Source | the person (sign-up form, account page); the old Excel list |
| Recipients | the mail provider (Mailpit locally). n8n only gets counts. No tracking. |
| Kept | while subscribed; an unconfirmed sign-up 7 days, an unconfirmed old-list address 30 days after its confirm mail; delivery records 1 year; the hash of an unsubscribed address as long as the list exists |

**Decision:** the old list's customers stay; the others get one mail asking to confirm, and are removed without a click. **Why:** the old list has no record of consent. Asking once is common practice, but the confirm mail itself can be seen as marketing; deleting them without asking would be the safest choice. See [newsletter.md](newsletter.md#the-old-list).

**Decision:** an unsubscribed address keeps its SHA-256 hash. **Why:** without it, a re-import or an old copy of the list would bring the address back. The hash is pseudonymous data (someone who knows the address can check it), kept only for this.

### 13. Ask LoopCasts (help assistant)

| | |
|---|---|
| Purpose | answer customers' questions on the website at once (which course explains something, common support questions), and send the rest to support |
| People | logged-in customers who use it |
| Data | the question, masked (no e-mail addresses, IBANs, phone or VAT numbers, links); the topic, the AI's answer, the courses shown, whether it helped, the ticket if one was made; the customer's login id |
| Legal basis | contract (art. 6(1)(b)): support for the service the customer pays for |
| Source | the customer |
| Recipients | **Anthropic (AI), when the Claude driver is on**: the masked question and the course catalogue; never the name, e-mail address or account data. A question sent on to support becomes a ticket (activity 5). |
| Kept | 1 year; deleted with the account; in the customer's data export |

**Decision:** the question is stored masked, and the page asks not to type passwords or bank details. **Why:** staff only need the question to improve the answers, not who asked or their account numbers. The unmasked text only goes into a ticket, when the customer presses "send to support" themselves.

See [ask-loopcasts.md](ask-loopcasts.md#privacy).

## Processors and other recipients

| Who | What for | Data | Where | Agreement |
|---|---|---|---|---|
| Server host | runs the platform | everything | to choose: an EU host | the host's standard processing agreement, accepted with the account |
| Mail provider | sends and receives mail (Mailpit locally) | e-mail addresses and mail content | to choose: an EU provider | the provider's standard processing agreement, accepted with the account |
| Backup storage | the off-site copy | everything, encrypted | to choose: another EU provider | the provider's standard processing agreement, accepted with the account |
| Anthropic | sorts support mail (AI), only when switched on; answers Ask LoopCasts questions when the Claude driver is on; the staff AI assistant, when a staff member uses Claude as their client | masked mail text; masked customer questions (activity 13); the assistant's tool results (activity 11) | United States | Anthropic's standard data processing agreement (with the standard contractual clauses for the transfer), part of its commercial terms for API use; staff use a business account, never a private one |
| Accountant | the accounts and the VAT return | invoices, payer names and amounts | Belgium | check whether the engagement letter covers processing; otherwise a processing agreement |
| EU VIES service | checks VAT numbers | the VAT number only | EU | none: a public service |
| KBC | the bank account | payments | Belgium | none: the bank is a controller itself |
| Stripe | online payments, only with `PAYMENT_DRIVER=stripe` (test mode in this project) | e-mail address, product name, amount, order id; the card details the buyer types on Stripe's page | Ireland (Stripe Payments Europe); Stripe may transfer data to the United States under its own data processing terms | Stripe's data processing agreement, accepted with the account |

## Transfers outside the EU

Only to Anthropic (United States), in three cases:

- Support sorting and drafts, only when the AI is switched on (`AI_DRIVER=claude`). With the fake driver nothing leaves the server. The mail is masked first, so it holds no e-mail address, IBAN, VAT or phone number. A name the sender typed in the mail text can still be in it. A draft request also holds the customer's invoice numbers and amounts, never their name or address.
- Ask LoopCasts (activity 13), only with the Claude driver: the customer's question, masked the same way, and the course catalogue. Never the name, e-mail address or account data.
- The staff AI assistant (activity 11), only when a staff member connects Claude to it. The tool results hold customer names and payment status, with masked e-mail.

The social post drafts (workflow 4) and the lesson writer also go to Anthropic, but they hold no personal data: only a lesson's title, course and summary, or the lesson script, written by staff.

Stripe (online payments, only with `PAYMENT_DRIVER=stripe`) contracts from Ireland, inside the EU. Stripe can pass payment data on to Stripe in the United States; its data processing terms cover that transfer.

## Security measures (art. 32)

In short; the details are in [security.md](security.md) and [operations.md](operations.md).

- one login per person, with a role; least privilege (content, marketing and the developer see no customer data)
- two-factor login required for admin and finance
- bcrypt passwords; no password is ever mailed
- an audit log of every staff change
- no secrets in git or in the n8n workflows; one API token per workflow, with only its own abilities
- nightly encrypted backups, with a weekly automatic restore check
- uptime monitoring, with a mail to the admin
- retention enforced every night by `privacy:prune`, not by memory

## Decided

**Decision:** processors are bound by their own standard processing agreement, accepted when the account is made (host, mail provider, backup storage, Anthropic, Stripe). **Why:** these providers offer one standard agreement to every customer; a small company does not negotiate its own.

**Decision:** invoices and the payments that settle them are kept 7 years, as the company's handbook says. **Why:** it is the company's rule and the accountant works with it. The period is one constant in `app/Services/Privacy/RetentionPruner.php`, so a longer legal period (Belgium moved some accounting and VAT documents to 10 years) is a one-line change.

## Open before going live

| What | Why |
|---|---|
| A privacy notice on the website (what is collected, why, how long, the rights, the contact) | art. 13: the site has none yet |
| The old Dropbox files (below): delete them once the import is checked | they hold the same personal data without any of the protection above |
| Stop using ChatGPT with customer data on private accounts | a transfer without an agreement; the support AI replaces it |
| Send the confirm mail to the old list (Marketing > Newsletters > "Confirm mail to the old list"), or decide to delete those addresses without asking | about 5,050 addresses of non-customers are imported as "pending": they wait, unused, until then. Customers and unsubscribes are already handled (activity 12) |

## Outside the platform: the old Dropbox

These files were the source of the import. They are not in the platform or in git, but they still exist:
- the order sheets (2025 and 2026, plus a conflicted copy), the invoice register and the Word invoices
- the KBC export with names and account numbers
- the old users table export (MD5 password hashes)
- the mail exports (orders, support, unsubscribe replies)
- the newsletter list (about 6,195 addresses)
- `paswoorden.xlsx` with plain-text passwords

The ex-intern and the freelancers still have Dropbox access. Removing that access comes first; deleting the files second.
