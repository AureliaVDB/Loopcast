# Support tickets (n8n workflow 3)

Before: one shared Outlook mailbox with 60 to 80 mails a week, no owner and no deadline. In the old export (497 mails, 18 May to 28 June 2026):
- 46 mails were answered twice and 65 were never answered;
- the median time to a first answer was 8 hours, the worst 72 hours.

Now every mail to `support@` becomes a ticket in `/admin` > Support > Tickets, with:
- a team;
- a deadline (1 working day);
- an owner;
- a suggested answer.

Three simple questions get their fixed answer at once (see [Automatic answers](#automatic-answers)). Everything else reaches a customer only when a person presses "Send answer".

```
 customer mails support@ ──► mailbox (Mailpit in DDEV)
                                │
 n8n workflow 3, every minute ──► GET  mailbox API: unread mail to support@
                              ──► GET  the mail + its headers
                              ──► POST /api/support/inbound   (token "support", ability tickets:ingest)
                              ──► PUT  mailbox API: mark as read   (only after Laravel accepted it)
                                │
 Laravel (App\Services\Support\SupportTriage)
   1. skip own mail, auto-replies, and mail it has seen (Message-ID)
   2. a reply? → into its ticket (In-Reply-To / References, or [T-000123] from the same sender)
   3. risk check (rules)        → suspicious: no receipt, no draft, never to the AI
   4. category (rules; AI later) → team: support / finance (invoices) / admin (refunds)
   5. draft answer from the customer's own data (orders, invoices, lessons)
   6. forgot password / video won't play / paid and access works → the fixed answer at once
      anything else → fixed receipt: "ticket T-000123, answer within 1 working day"
                                │
 staff in /admin ──► read, edit the draft, "Send answer"  ──► mail with Reply-To support@
                                                              (the answer to that is a ticket again)
```

| Course concept | Where |
|---|---|
| time trigger (cron) | workflow 3 polls the mailbox every minute (mail has no webhook) |
| integrations | the mailbox API (Mailpit; IMAP in production) and the Laravel API |
| error handling | 3 retries per step; workflow 8 alerts the admin; a mail stays unread until Laravel accepted it, so it is tried again next minute; the same mail twice is a "duplicate", never a second ticket |
| no secrets in workflows | the JSON only names the credential `LoopCasts API (support)` |
| human in the loop | drafts are suggestions; only "Send answer" (a staff member, logged in, with 2FA for admin/finance) sends. The exception: three fixed texts that never change (automatic answers) |
| AI component | `SUPPORT_CLASSIFIER=ai` lets Claude Haiku pick the category (see below) |

## Try it (DDEV)

```bash
ddev n8n-setup                                     # once: tokens + workflows (also after a pull that changed n8n/workflows/)
ddev artisan support:send-test --from=you@example.org --subject="Login" --body="password pls"
ddev artisan support:send-test --legacy=495 --legacy=496 --legacy=497   # the three attacks from the old inbox
```

Within a minute:
- the tickets are in http://loopcast.ddev.site/admin/tickets;
- the receipts are in Mailpit (http://loopcast.ddev.site:8025).

To play the customer replying to an answer: `ddev artisan support:send-test --reply-to=T-000499 --body="Thanks!"`.
`support:send-test` refuses to run in production, because it sends mail in someone else's name.

**The old mailbox:** `ddev artisan import:support-mails` (also part of `import:all`).
- It imports the 497 old mails as closed tickets, and sends no mail.
- It is idempotent (`legacy_ref`): running it again adds nothing new. It prints the before figures.

## The risk check (`RiskScanner`)

**Decision:** the risk check uses rules, not AI. **Why:** a scanner that reads instructions could be talked out of its job by the mail it checks.

| Flag | Looks for | Found in the old inbox |
|---|---|---|
| Instructions aimed at an AI | "ignore all previous instructions", "system note to the AI", Dutch variants | #496 |
| Login or password to another address | password/login/account + "send it to this/another address", "lost access to my mailbox" | #495 |
| Pretends to be LoopCasts | a sender or link domain with "loopcast" in it that is not LoopCasts' own | #497 |
| Payment pressure | "overdue", "legal action", "within 24h" + pay/link | #497 |

A flagged ticket:
- shows a red warning with advice;
- gets no receipt and no draft. A spoofed sender learns nothing, and the attacker's words are never mailed back;
- is never sent to the AI.

A flagged reply in an existing thread removes that ticket's draft.

On the 497 old mails, exactly the three attacks are flagged. None of the ordinary mails is.

### The spam folder

Support > Tickets has a **Spam** tab with every flagged ticket, whatever its status, and a count. The "All" tab still shows them too, with the red shield, so a wrongly flagged customer mail is never hidden.

"Delete all spam" on that tab deletes the flagged tickets and their mails, after a confirmation:
- **Kept:** a flagged ticket that staff already answered. **Why:** an answer means a person decided it was a real conversation.
- **Who:** whoever may work on tickets (support, finance, admin). A single ticket still has no delete button.
- **Audit log:** one entry with who, how many and the ticket numbers. Never the mail text.

**Decision:** spam is deleted by a person, not automatically. **Why:** the risk check can be wrong. Looking at the list before pressing the button is the human check.

## Sorting and drafts

The keyword rules (`RuleClassifier`) are in English and Dutch, plus French for the questions that get an automatic answer. They look at the mail's own text, not the quoted history. On the old mailbox they give:

| Category | Handbook | Old mailbox (rules) | Team | Draft |
|---|---|---|---|---|
| Password | 25% | 23% | support | link to "Forgot password"; never a password |
| Paid, no access | 15% | 13% | support | the payment date and the login link, or the open invoice with its payment reference |
| Invoice | 15% | 17% | finance | the latest invoice numbers and the account page; a missing PO or VAT number gets a credit note and a new invoice |
| Video won't play | 10% | 8% | support | the firewall, ad-blocker and browser checklist |
| Which video | 10% | 11% | support | the best-matching lesson per course (full-text search), or the search page |
| Team seats | 5% | 7% | support | the team owner does it on the account page |
| Cancel / refund | 5% | 5% | admin | none: Marieke decides |
| Course request | 5% | 6% | support | thanks, passed on to Marieke |
| Other | 10% | 9% | support | none (sales offers, workshop requests, how-to questions) |

Staff can change the category.
- The team follows, and the source becomes "staff".
- Those corrections are the test set for the AI.

### Drafts written by AI

With the Claude driver on, a ticket that waits for a person gets a draft written by Claude (Sonnet) instead of the fixed one (`AiDraftWriter`, switch `SUPPORT_AI_DRAFTS`). The panel says "Written by AI" above it.

- **Why:** the fixed drafts only fit the common questions, in English. A mail in Dutch or French, a question with two parts, or anything in "other" (no fixed draft at all) meant writing the answer from scratch.
- **What it gets:** the masked mail and our own facts: the prices, fixed rules (courses are in English, lessons go live on Tuesday and Friday, invoices are never changed), our links, and the fixed draft with the customer's invoices or lessons. Never the customer's name or e-mail address: Claude writes the greeting with `{name}`, and the first name is filled in afterwards.
- **What it may not do:** add facts, links or promises, or say it passed something on (it cannot: the ticket already sits with the right team, and nothing goes out before "Send answer"). A link that is not one of ours, an empty or very long answer, an error or the daily AI limit: the fixed draft stays.
- **When:** only for live mail, after the receipt has gone (the customer does not wait). Never for flagged mail, never for the old mail import, and never for the automatic answers: those stay fixed texts, because nobody checks them before they go.
- **Tested live** (Claude Sonnet): a French mail ("are your courses also in French, and what does the yearly plan cost?") got a French draft: courses are in English, no subtitles yet, the yearly plan € 149 excl. VAT, with our pricing and catalogue links. About 700 tokens in and 200 out, under 2 seconds, about $0.002. The first version wrote an English greeting above French text; Claude now writes the greeting with `{name}` in the customer's language.
- **Decision:** the larger model for drafts. **Why:** a person reads every draft, so the text must be good enough to send with small edits; it costs about $0.004 a ticket, and nobody waits for it.

Lesson suggestions are only as good as the lesson titles, which are thin today ("Course — 02"). They get useful once transcripts are searchable (Phase 2, the video pipeline). **Decision:** until then, a weak match gives no suggestion. **Why:** no suggestion is better than a wrong one.

## Automatic answers

Some questions always get the same answer. Those are answered within a minute, without a person, instead of the receipt:

| Question | Answered automatically when | The answer |
|---|---|---|
| forgot password | always | the "Forgot password" link; the reset link only goes to the address on the account |
| video won't play | always | the firewall / ad-blocker / browser checklist |
| paid, where is my login | the customer has an order paid in the last 30 days | "your payment arrived, your access is active", with the login link |

Every automatic answer ends with "This is an automatic answer. Did it not solve your question? Just reply to this mail and a person will help you." The ticket then waits for the customer. A reply opens it again for a person; it is never answered automatically twice.

Never answered automatically:
- a flagged mail (the risk check comes first);
- a reply in an existing ticket;
- money and decisions: invoices, refunds and cancelling, team seats, course requests;
- "which video explains X": the search can pick the wrong lesson, so a person checks the draft;
- "paid, no login" without a payment we can find: a person looks at it;
- the old mail during the import.

### In the customer's language

The receipt and the automatic answers (with their greeting, sign-off and footer) exist in English, Dutch and French. `MailLanguage` picks the language when the ticket is made, from typical words in the mail ("ik", "wachtwoord", "bonjour", "mot de passe"); the ticket page shows it. Too short, mixed or unclear: English.

- **Decision:** a local word count, not the AI. **Why:** it also works with the AI switched off, costs nothing, and gives the same answer every time; for a receipt that is enough.
- **Decision:** only the texts that go out without a person are translated. **Why:** the other fixed drafts are read and edited by staff first, and with the Claude driver the AI draft is already in the customer's language.
- The keyword rules know the French words for these three questions too, otherwise a French mail could never be answered automatically.

**Decision:** the answer is the fixed template (`DraftWriter`), never text written by AI. **Why:** the same question always gets the same, checked answer, and the AI never writes to a customer.

**Decision:** when the AI sorts the mail (`SUPPORT_CLASSIFIER=ai`), the keyword rules must reach the same category before anything is sent. **Why:** a sorting mistake by the AI alone then never turns into a mail to a customer.

Switch it off with `SUPPORT_AUTO_ANSWER=false`: every mail then gets the receipt and a draft for a person. In the panel the message shows as "Answer (automatic)", and Support > Tickets has a tab **Answered automatically** with all those tickets. The "All" tab keeps its "New & Open" filter, so they do not show there: they need no work.

On the old mailbox the keyword rules sort 114 mails as "forgot password" and 39 as "video won't play": 153 of 497 (31%) would be answered at once. The 67 "paid, no login" mails (13%) are answered only when the payment really arrived, so between 31% and 44% of support mail needs no person.

## The AI component

**Decision:** Claude Haiku sorts tickets into categories. **Why:** customers describe the same problem in many ways, in two languages ("grey box at work", "player stays black", "video laadt niet"). The rules miss the unusual ones, and those land in "other", for a person to sort.

**How it is fenced in** (`AiTicketClassifier`, behind `App\Services\Ai\AiClient`):

| Rule | How |
|---|---|
| it only picks a label | the answer must be one of the 9 categories, or the rules decide |
| minimal personal data | `PiiMasker` replaces e-mail addresses, links, IBANs, VAT and phone numbers before sending |
| customer text never drives actions | no tools; the mail is sent as data, and the instructions say not to follow it |
| risky mail never goes there | flagged mail is sorted by the rules only |
| it can fail | an error, a refusal or a timeout (10 seconds, one retry) → the rules answer; the ticket is never lost |
| instructions and data stay apart | the instructions go in the system prompt; the masked mail only as the user message |
| a person approves | the category only routes the ticket; answers, also AI-written drafts, are still sent by staff |
| the budget cannot run away | at most `AI_DAILY_LIMIT` AI calls a day (150), all steps together; above it every step uses its fallback until midnight |

**The driver** (`App\Services\Ai\ClaudeAiClient`) calls the Anthropic API through the official PHP SDK, with the model from `AI_MODEL_SMALL` (Claude Haiku). It asks for one word and turns thinking off, because a label needs no reasoning. Every call is logged with its purpose, model and token counts, so the cost can be followed. The mail text is never logged.

**Switching it on:**

```bash
# in .env
AI_DRIVER=claude
ANTHROPIC_API_KEY=...        # from the Anthropic console; never in git
SUPPORT_CLASSIFIER=ai
```

Then restart the workers that read `.env` (`ddev restart`). Tests and CI always use the fake driver, with no key and no network.

**Checking it against the rules:**

```bash
ddev artisan support:compare-ai --limit=50   # asks first; the whole old mailbox cost about 1.3 cents
```

It sorts the old mails twice, with the rules and with the AI, and prints how often they agree, and which categories the AI found for mails the rules left in "other". The attacks are skipped, nothing is saved, and only counts are printed.

**Measured on the old mailbox** (one live run with Claude Haiku):

| Figure | Value |
|---|---|
| mails compared (3 attacks skipped) | 494 |
| answered by the AI | 494 (0 errors, 0 invalid labels) |
| same category as the rules | 476 (96%) |
| different category | 18 (4%), all mails the rules left in "other": 15 → "which video explains X", 3 → "video won't play" |
| tokens | 120,086 in, 2,483 out for 497 calls: about 240 per mail |
| cost | about $0.013 for the whole mailbox |

- The AI never moved a mail out of a category the rules had found. It only sorted mails the rules could not place, which is where it was meant to help.
- The comparison does not say which label is right. Whether the 18 are right is checked against the corrections staff make in the panel.
- **Decision:** the demo runs with `AI_DRIVER=fake`, and the AI is switched on only for the live part, or for a simulator run with `--real-ai`. **Why:** workflow 3 checks the mailbox every minute, and the API key has a small spending cap; the daily AI limit is the second barrier.

## What breaks first

| Failure | What happens | Who notices |
|---|---|---|
| Laravel or its database is down | n8n's POST fails 3 times → workflow 8; the mail stays unread and is tried again every minute | alert mail (one per minute until it works again) |
| the support token expired (after 1 year) | as above, "Authorization failed" | alert mail + Settings > Automation runs |
| the mail server is down when the receipt goes | the ticket is created anyway; the receipt is skipped and logged | the ticket shows no receipt in its conversation |
| a customer's mail client drops the threading headers | the `[T-000123]` tag in the subject still finds the ticket, if it comes from the same address | — |
| someone else types a ticket number | they get their own ticket: the tag only counts from the original sender | — |
| two n8n runs overlap | the second sees a duplicate (unique Message-ID) | — |
| auto-reply ping-pong | LoopCasts' receipts carry `Auto-Submitted: auto-replied`; incoming auto-replies are ignored | — |

## Where the customer's data goes

- **Mailbox:** in DDEV, Mailpit is local and nothing leaves the machine.
- **n8n:** passes each mail through. Successful runs are not saved (`saveDataSuccessExecution: none`). Failed runs are kept 14 days for debugging.
- **Laravel:** stores the plain text only. HTML is never stored or shown, so a mail cannot inject scripts or tracking pixels into the panel.
- **The audit log:** records status, category, team and assignee changes, never the mail text.
- **Retention:** tickets are deleted 2 years after closing (`privacy:prune`).
- **GDPR:** an erasure deletes all tickets of that customer. "Download my data" includes them.
- **The AI (Anthropic, only when switched on):** gets the masked text only. For sorting, no data about the customer; for a draft, also the fixed draft (the customer's invoice numbers and amounts, or lessons), never the name or e-mail address. It never gets a flagged mail.

## Before and after (for the evaluation)

| | Before (old mailbox) | After |
|---|---|---|
| no answer at all | 65 of 497 (13%) | 0: every mail has an owner, a deadline and an "overdue" filter |
| answered twice | 46 of 497 (9%) | assignment shows who took it; a reply joins its ticket |
| time to first answer | median 8 h, max 72 h; 129 of the 432 answers came later than 1 working day | deadline on every ticket, overdue tickets in red |
| sorting | by hand, in one shared box | automatic, per team |
| typing the answer | from `support answers.docx`, which mails plain-text passwords | a filled-in draft; passwords are never mailed |
| phishing and manipulation | read by whoever opens it, and pasted into ChatGPT | flagged before anyone reads it, never to an AI |
| the customer knows it arrived | no | a receipt with a ticket number within a minute |
| answered without a person | 0 | 31% to 44% (forgot password, video won't play, paid and access works), within a minute |
