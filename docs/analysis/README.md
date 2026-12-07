# Analysis (milestone week 4)

Course *Automation Tools* (Thomas More), case company **LoopCasts BV**.

## Brief

LoopCasts (Ghent; 5 people, about 1,400 customers, 60 video courses) wants to grow to 3,000 customers without hiring more admin staff. Almost everything runs by hand: orders come in as free-text mail, the registers are Excel sheets where status is shown by cell colour, invoices are made in Word, payments are checked in the bank app, and accounts are created in phpMyAdmin.

**Decision:** I chose the order-to-cash chain, including renewal and expiry. It runs from order to invoice, payment and login, and then to renewal or switch-off. **Why:** it takes the most admin time, holds the costliest mistakes and makes customers wait the longest. The full reasons are in [scope.md](scope.md#1-the-process-chain-order-to-cash-including-renewal-and-expiry).

## Contents

| Document | What it answers |
|---|---|
| [as-is.md](as-is.md) | How does the chain work today, where does it hurt, and what do the company's own files show? |
| [as-is-order-to-cash.bpmn](as-is-order-to-cash.bpmn) / [img](img/as-is-order-to-cash.svg) | The as-is process model: order → invoice → payment → account |
| [as-is-renewals.bpmn](as-is-renewals.bpmn) / [img](img/as-is-renewals.svg) | The as-is model for renewals and expiry |
| [opportunity-log.md](opportunity-log.md) / [.csv](opportunity-log.csv) | Every automation candidate, scored, with a decision for each |
| [scope.md](scope.md) | What is automated and what is not, what I decided against, and the expected gain |

The to-be models and the requirements are in [docs/design](../design/README.md).

To edit a model: open the `.bpmn` file at [demo.bpmn.io](https://demo.bpmn.io) (drag and drop), change it, and download both the `.bpmn` and an SVG back into this folder.

## Key numbers

- **About 14 h a week** of manual work in this chain at the measured volume, about 23 h at the handbook's volume. **About 12.6 h a week saved** after automation.
- **123 accounts** were still active after their subscription ended: up to **€16,600 a year** of access not paid for.
- **Only 29%** of one-off bank payments mention the invoice number, and 0 use a structured reference.
- Invoice numbers **0029 and 0071 are used twice**; **0023, 0088 and 0241 are missing**.
- **All 1,961** stored passwords are unsalted MD5.

## Method and sources

- I checked the handbook chapters (the "as-is" as the team describes it) against the Dropbox export (Jan–Jun 2026): the orders sheet, the invoice register, the KBC bank export and the users table. Where the two disagree, the docs say so ([as-is.md §3](as-is.md#handbook-against-data)).
- The figures come from small one-off scripts that print only totals. No customer names, e-mail addresses or other personal data appear in these documents. None of the company's files are stored in this repository.
