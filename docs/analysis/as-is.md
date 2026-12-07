# As-is: order-to-cash at LoopCasts

How an order becomes a paid invoice and a working login today, and how that login is (supposed to be) renewed or switched off.

**Sources:**
- **[H3]** and **[H6]**: handbook chapters 3 (orders, invoices, payments) and 6 (support, renewals)
- **[D]**: measured in the company's own files (Dropbox export, Jan–Jun 2026)
- **[A]**: my own assumption, stated wherever it is used

Only totals and percentages appear here, never customer details.

## 1. The process

![As-is order-to-cash](img/as-is-order-to-cash.svg)

BPMN source: [as-is-order-to-cash.bpmn](as-is-order-to-cash.bpmn) (open it in [bpmn.io](https://demo.bpmn.io)).

| # | Step | Who | Tool | Time per occurrence |
|---|---|---|---|---|
| 1 | Customer clicks **Order**, which opens a mail; they type the order as free text | customer | mailto link | |
| 2 | Read the order and check name, e-mail, product, VAT number, address | Lotte | Outlook | 5 min; 15 min if she has to mail back **[H3]** |
| 3 | About 1 in 3 orders is incomplete: mail the customer and wait. Some never answer | Lotte | Outlook | included above |
| 4 | Ask the office whether anyone has the sheet open, then add a row to `orders 2026.xlsx` | Lotte | Excel on Dropbox | included above |
| 5 | Move the mail to the folder "Orders – to invoice" | Lotte | Outlook | |
| 6 | **Friday:** look up the last invoice number in `Facturen 2026.xlsx` | Marieke | Excel | |
| 7 | Type the invoice in the Word template and work out the VAT on a phone calculator | Marieke | Word, phone | |
| 8 | Save as .docx and PDF, add a row to the invoice register | Marieke | Word, Excel | |
| 9 | Mail the PDF from her own mailbox (copying a draft text) | Marieke | Outlook | steps 6–10: about 8 min **[H3]** |
| 10 | Type the invoice number next to the order | Marieke | Excel | |
| 11 | **Friday afternoon:** compare the KBC app with the register; colour rows green (paid) or orange (wrong amount) | Marieke | KBC app, Excel | not stated |
| 12 | Unpaid after 30 days: a reminder written by hand, "monthly, if there is time" | Marieke | Outlook | not stated |
| 13 | Tell Lotte, or Lotte spots the green row | Marieke | the office | |
| 14 | Insert the user in phpMyAdmin: MD5 dropdown, password = first name + number | Lotte | phpMyAdmin | 5 min per account, ×5 for a team licence **[H3]** |
| 15 | Mail the login **and the password in plain text** | Lotte | Outlook | included above |
| 16 | Colour the order row **red** ("account created") | Lotte | Excel | |

On top of this:
- **Monthly subscribers** (about 210) get an invoice every month. Marieke copies last month's Word files on the first Friday of the month, "a very long day" **[H3]**.
- **Workshops** (4–6 a year) are quoted by hand in Word. Marieke enjoys this **[H3]**.

### Renewals and expiry

![As-is renewals](img/as-is-renewals.svg)

BPMN source: [as-is-renewals.bpmn](as-is-renewals.bpmn).

Yearly subscriptions and team licences last one year. They never renew automatically, because payments aren't automatic **[H6]**. Around the 1st of the month:
1. Lotte filters last year's `orders 2025.xlsx` on the month.
2. She writes 80–100 renewal mails by hand, which takes most of a day.
3. She sends a second mail two weeks later, but only about half the time.
4. She should then switch off the accounts that didn't renew. This is the step that slips.

**Monthly subscribers have no end date.** When one stops paying, nobody notices, because nobody compares payments with accounts **[H6]**.

## 2. Pain points

| Kind | Pain point | Source |
|---|---|---|
| Time | About 8 min per order and 8 min per invoice; the 210 monthly invoices take a long day; renewals take a day a month | [H3] [H6] |
| Waiting | A customer who pays on Monday gets their login on Friday evening or Monday. "Paid, where is my login?" makes up 15% of all support mail | [H3] [H6] |
| Errors | The same invoice number given out twice (two people looked up the "last number" at the same moment); 21% VAT on reverse-charge invoices and the other way round, each needing a credit note; a PDF sent to the wrong customer | [H3] |
| Compliance | Invoice numbers must be gapless (the accountant is strict), yet **0029 and 0071 are used twice and 0023, 0088 and 0241 are missing**. VAT numbers are never checked | [D] [H3] |
| Revenue leak | **123 accounts were still active after their subscription ended**: 63 yearly and 60 team seats. Unpaid invoices are chased only "if there is time" (an estimated €4,000 outstanding). Stopped monthly payments go unnoticed | [D] [H3] [H6] |
| Reporting | Revenue is summed by selecting green rows by hand; two people got two different totals for the same month | [H3] |
| Security | Every one of the **1,961 stored passwords is an unsalted MD5 hash**; passwords follow the pattern "first name + number" and are mailed in plain text; staff log in to phpMyAdmin with the login from an unprotected passwords file | [D] [H3] |
| Single points of failure | Status lives in cell colours (green, orange and red mean different things in different sheets) and in people's memory; when two people edit the sheet at once, Dropbox makes conflicted copies | [H3] |

## 3. What the data says

Measured in the Dropbox export covering 1 January to 30 June 2026 **[D]**:

| Measure | Value |
|---|---|
| Orders in `orders 2026.xlsx` | 300 rows over about 25 weeks: **about 12 a week** |
| Invoice numbers in `Facturen 2026` | 0001–0283 over 26 weeks: about 11 a week |
| Incoming bank payments | 1,450 (about 56 a week): 1,183 monthly payments of €18.15 and 267 one-off payments |
| One-off payments that mention an invoice number | **29%** (the handbook says "about half") |
| One-off payments with an empty message or just "loopcasts" | 20% |
| Monthly payments that mention their `M26-…` number | 17% |
| Payments using a structured reference (`+++…+++`) | 0 |
| One-off payments of exactly €180.29 | 45%, so the amount alone rarely identifies the invoice |
| Accounts in the users table | 1,961; 1,238 active; **123 active after their end date** |
| Monthly and single-course accounts without an end date | 341 monthly, 166 single course |
| Spellings of the country in a 30-order sample | 14 spellings for 9 countries (`BE`, `Belgium`, `België`, `belgie`, …) |
| Date formats in the orders sheet | at least 8: `05/01/2026`, `5-1-26`, `2026-01-06`, `6 jan`, US `01/15/2026`, `20.01.2026`, Excel serial numbers, … |
| Ways of writing "paid" in the 30-row register sample | 6 (`green`, `JA`, `yes`, `x`, `betaald 20/1`, `orange`), plus 16 blanks |
| Errors in the same sample | a credit note for wrong VAT, an underpayment (€590 instead of €599), a mistyped total (€180.92 instead of €180.29) |

### Handbook against data

- **Volume.** The handbook says "around 35 orders a week" and "30 to 35 invoices on a Friday". Three separate files (orders, invoice register, bank) each point to **10–12 a week**. The expected-gain figures use the measured volume and show the handbook figure as an upper bound. Still to check with Lotte and Marieke: do renewals, phone orders or team-seat changes add work that the sheet doesn't show?
- **Invoice number in the payment message.** The handbook says "about half do". The bank export shows 29% for one-off payments and 17% for monthly ones. Matching is harder than the team thinks.
- **"About 120 accounts that had ended months before and still worked."** Confirmed: the users export shows 123.

## 4. Where customer data lives today

| Where | What is there | Risk |
|---|---|---|
| Free-text order mails, shared Outlook mailboxes | name, e-mail, company, VAT number, address | no access control per person; held indefinitely |
| `orders 2026.xlsx` on Dropbox (plus conflicted copies) | everything above, plus team-seat names in cell comments | multiple diverging copies; the ex-intern still has Dropbox access |
| Word and PDF invoices in Dropbox | invoice data (must be kept 7 years) | inconsistent file names; invoices 0023, 0088, 0108 and 0137 have no PDF |
| The `users` table (MyISAM, latin1) | e-mail plus an MD5 password | crackable hashes; the login page has an SQL injection; database credentials are hard-coded |
| The KBC app on a phone | payer names and IBANs | no audit trail of matching decisions |
| Private ChatGPT accounts | customer data pasted into prompts | no processing agreement, no GDPR register |
