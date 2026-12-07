# Opportunity log

All 26 automation candidates I found across LoopCasts, not only those in scope. The full table, with the problem, evidence and mechanism per row, is in [opportunity-log.csv](opportunity-log.csv). It opens in Excel or LibreOffice.

## How I scored

- **Hours per week**: volume × minutes. The volume is the measured one where it exists (see [as-is.md §3](as-is.md#3-what-the-data-says)). Minutes come from the handbook. Where the handbook gives none, the estimate is my own and marked **[A]**.
- **Impact (1–5)**: time saved, errors and compliance risk removed, and the effect on customers (waiting, security), judged together.
- **Effort (1–5)**: how much has to be built, and how many systems it touches.
- **AI needed?** Only where the input is unstructured free text, or where a draft is needed. **Decision:** everything with fixed rules (VAT, numbering, matching on a structured reference, dunning, which means chasing unpaid invoices) stays rule-based. **Why:** rules are cheaper, testable and explainable.
- **Decision**:
  - **Core**: in this project's process chain
  - **Core (platform)**: built in the Laravel app, no n8n needed
  - **Phase 2**: only after the core, the docs and the tests are done
  - **Recommendation**: organisational, not automation
  - **Do not automate**

## Summary

| ID | Opportunity | h/week now | Impact | Effort | AI? | Decision |
|---|---|---|---|---|---|---|
| OPP-01 | Checkout form instead of free-text order mails (+ VIES) | 1.6 (4.9*) | 5 | 3 | no | **Core** |
| OPP-03 | Invoice on `order.paid`: gapless number, VAT rules, PDF mailed | 1.5 (4.3*) | 5 | 3 | no | **Core** |
| OPP-05 | Bank CSV import + auto-match on a structured reference; a human confirms fuzzy matches | 1.9 | 5 | 3 | no | **Core** |
| OPP-06 | Account created on `order.paid`, set-password link (no MD5, no plaintext) | 1.6 | 5 | 2 | no | **Core** |
| OPP-11 | Automatic access expiry (123 expired accounts still active) | – | 5 | 1 | no | **Core** |
| OPP-04 | Monthly invoices by schedule | 2.4 | 4 | 2 | no | **Core** |
| OPP-10 | Renewal reminders at 30/14/0 days | 1.9 | 4 | 2 | no | **Core** |
| OPP-08 | Dunning at +14/+30 days | 0.7 | 4 | 2 | no | **Core** |
| OPP-12 | Detect monthly subscribers who stop paying | – | 4 | 2 | no | **Core** |
| OPP-02 | Order mails still arriving by mail: classify + extract a draft order, a human confirms | residual | 3 | 3 | **yes** | **Core (AI component)** |
| OPP-16 | Support inbox: tickets + classification + draft answer, approve-and-send | 5.8 | 4 | 3 | **yes** | **Core (AI component)** |
| OPP-07 | "Paid, where is my login?" mails disappear | 0.9 | 3 | 1 | no | Core (side effect) |
| OPP-09 | Revenue dashboard + quarterly export for the accountant | 0.3 | 3 | 2 | no | Core (platform) |
| OPP-13 | Team seats self-service | 0.3 | 3 | 2 | no | Core (platform) |
| OPP-14 | Invoice download, VAT/PO number self-service | 0.9 | 3 | 2 | no | Core (platform) |
| OPP-15 | "Forgot password" link with expiring token | 1.5 | 4 | 1 | no | Core (platform) |
| OPP-20 | Course/video pages generated from the catalogue | 0.7 | 3 | 2 | no | Core (platform) |
| OPP-17 | Search over transcripts + help agent | 0.6 | 3 | 4 | yes | Phase 2 |
| OPP-18 | Video upload pipeline (private by default, transcript, AI drafts) | 2.0 | 4 | 4 | yes | Phase 2 |
| OPP-19 | Subtitles with local faster-whisper (saves the €13,500 quote) | – | 4 | 3 | yes | Phase 2 |
| OPP-21 | Newsletter: batched send + one-click unsubscribe (GDPR) | 3.0 | 4 | 3 | no | Phase 2 |
| OPP-22 | Social post drafts in 4 tones | 3.0 | 3 | 2 | yes | Phase 2 |
| OPP-23 | Scheduled backups + uptime monitoring | 0.5 | 4 | 2 | no | Phase 2 |
| OPP-24 | Password manager, personal accounts, offboarding, rotate credentials | – | 5 | 2 | no | Recommendation |
| OPP-25 | Workshop quotes | 0.2 | 1 | 3 | no | **Do not automate** |
| OPP-26 | Cancel/refund decisions | – | 2 | 1 | no | **Keep human** (route only) |

\* at the handbook's volume of 35 orders a week; the measured volume is about 12.

## Reading the log

- **The money chain dominates.** The order-to-cash rows (OPP-01 to OPP-14) add up to about **14 h a week today**, or about 23 h at the handbook's volume. They also carry the compliance problems (duplicate and missing invoice numbers, wrong VAT) and the revenue leaks (expired accounts that still work, stopped payments nobody notices, unchased invoices).
- **Most of it needs no AI.** Numbering, VAT, matching and expiry are fixed rules. AI only fits where the input is free text written by customers: incoming mails (OPP-02, OPP-16).
- **Two things stay human on purpose.** **Decision:** workshop quotes and refunds are not automated. **Why:** workshop quotes are rare, every one is different, and Marieke likes doing them. Refunds are judgement calls. Automating either would save little and cost goodwill.
- **Security and GDPR (OPP-24, OPP-21) score high on impact**, but they are mostly organisational. They are listed as recommendations rather than built.
