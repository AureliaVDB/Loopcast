# Staff AI assistant (MCP)

Staff ask questions about the business in their own AI client, for example:

- "Did Jos Peeters pay his last invoice?"
- "Which invoices are more than 30 days overdue?"
- "How much revenue did we make last quarter?"
- "Which video explains webhooks?"
- "Send Jos a copy of invoice 2026-0412." (the assistant asks; a person approves in the panel)

The platform is an MCP server (Model Context Protocol, the standard way to give an AI client tools). The AI client picks a tool, the platform runs it with the person's own rights, and the AI writes the answer from the result.

## The tools

| Tool | What it returns | Who gets it |
|---|---|---|
| `find_customer` | customers by name, company, part of an e-mail address or an invoice number; at most 10, with masked e-mail | roles that may see customers (admin, finance, support) |
| `customer_overview` | one customer: plans with end dates, the last 10 invoices (status, due date, days overdue), the last 5 payments, the number of open tickets | the same; invoices and tickets only if the role may see those |
| `open_invoices` | unpaid invoices, oldest due date first, with totals in euros | roles that may see invoices |
| `revenue_report` | a quarter's figures, the same as Finance > Revenue | admin and finance |
| `ticket_summary` | ticket counts per status and category; no mail text | roles that may see tickets |
| `search_courses` | lessons that match a subject (full-text search), with links | roles that may see courses |

Three tools ask for an action. They do nothing themselves (see [Actions](#actions-with-approval)):

| Tool | What it asks for | Who gets it |
|---|---|---|
| `resend_invoice` | mail a copy of an invoice (PDF) to the address on file | roles that may see invoices (admin, finance, support) |
| `send_password_link` | mail the normal "choose a new password" link to the customer's login | roles that manage customers (admin, finance, support) |
| `extend_access` | 1 to 14 extra days on a plan, as a goodwill gesture | roles that manage plans (admin, support) |

The rules come from the staff panel's access matrix ([access.md](access.md)): the assistant never shows more than the panel would.

**Decision:** a tool the person may not use is not listed at all, and is refused when called anyway. **Why:** the AI cannot be talked into a tool it never sees.

**Decision:** the reading tools only read. The three action tools only write a request; a person approves it in the panel. **Why:** the AI turns a question into tool calls, and a wrong guess should cost a wrong answer or a request someone rejects, not a wrong invoice or a mail to the wrong person.

**Decision:** "did X pay?" takes two steps: `find_customer`, then `customer_overview` with the id. **Why:** two people with the same name exist; the AI has to pick one (or ask) instead of mixing two customers' invoices.

## Actions with approval

The three most common small support tasks (25% of the support mail is "forgot password", 15% is "invoice copy") can be asked for in the same chat: "send Jos his invoice again". The flow:

1. The AI calls `resend_invoice` (or another action tool) with a short reason.
2. The platform checks the request and writes it to the list **Customers > Assistant requests**. Nothing is sent or changed. The AI gets back a link to it and says that nothing has happened yet.
3. A staff member opens the link (a browser login with two-factor), reads "Mail a copy of invoice 2026-0412 to Jos Peeters at the address on file", and presses **Approve** or **Reject**.
4. On approve, the platform checks everything again and does it once. The result ("Invoice 2026-0412 sent.") is on the request.

The person who asked may approve their own request. The approval is the human step: the AI cannot press the button, and the token it uses cannot open the panel.

**Decision:** approval in the panel, never through the assistant. **Why:** an AI client can be misled (for example by text it read somewhere else). A click in a browser session with two-factor is a step it cannot take.

**Decision:** the tools have no e-mail parameter. Mail goes to the address on file, or to the login's own address. **Why:** "send the invoice to this other address" is the classic phishing request. That stays a manual task where a person checks who is asking.

**Decision:** small, fixed limits instead of trusting the approver to spot everything:

| Limit | Value |
|---|---|
| a request is valid for | 24 hours |
| requests per staff member per day | 20 |
| extra access | 1 to 14 days, once per plan per 30 days |
| plans that can get extra days | active or ended at most 60 days ago, with an end date (not cancelled, unpaid or monthly) |
| invoices that can be resent | platform invoices; old Word invoices have no PDF here |
| password links | customer logins only; never a staff or disabled login |

**Why:** if a mistake gets approved anyway, the damage is a copy of the customer's own invoice to their own address, a reset link they can ignore, or two free weeks. Nothing moves money or deletes data.

**Decision:** approving checks again: the approver's role, the time limit, and the target (a plan cancelled since the request cannot be extended). Two clicks on Approve do the action once (the row is locked). **Why:** a request can be hours old; the situation may have changed.

Each role only sees the kinds of request it could also do by hand; another role gets "not found". Requests are deleted after a year, and right away when the customer is erased. The audit log keeps who asked, who approved and what happened, but not the reason the AI wrote, because that may name the customer.

### Tested live

Through the real endpoint with a support member's token: the tool list held the 3 action tools; `resend_invoice` answered "waiting for approval" with the panel link, and Mailpit stayed empty; `extend_access` with 30 days was refused. After Approve, Mailpit had one mail "Copy of your LoopCasts invoice …" with the PDF attached; a second Approve said the request was already done.

### What it costs

Nothing on the platform's AI key: the reasoning happens in the staff member's own AI client. The platform only runs the checks and sends the mail.

## Connecting

1. In `/admin` > Settings > AI assistant, press "Make a new token".
2. Copy the command that is shown once, for example for Claude Code:

   ```bash
   claude mcp add --transport http loopcast http://loopcast.ddev.site/mcp/staff --header "Authorization: Bearer <token>"
   ```

3. Ask a question. Other MCP clients need the URL `http://loopcast.ddev.site/mcp/staff` and the same header.

A token ends after 90 days and can be revoked on the same page. Only its owner can see or revoke it.

**Decision:** each person makes their own token; there is no shared one. **Why:** the token carries that person's role, and the audit log shows who asked.

## Who gets in

The endpoint (`POST /mcp/staff`) accepts only:

- a personal token with the ability `assistant:use`,
- of an active staff member.

Refused: no token (401), the n8n workflow tokens, customer logins, tokens with other abilities, disabled staff, and a logged-in browser session (403). Calls are rate-limited like the rest of the API.

## Privacy

What the tools return goes to the staff member's AI client, and from there to the client's AI provider (for Claude: Anthropic, in the United States). That is a transfer of personal data, so the tools return as little as an answer needs:

- e-mail addresses are masked (`j***@example.org`): enough to tell two people apart, not enough to mail them;
- no addresses, VAT numbers, IBANs, passwords or ticket texts;
- lists are short (at most 10 customers, at most 50 invoices).

Every tool call is in the audit log (log `assistant`): who, which tool, and which customer id, plan id or invoice number. The question and the answer are not stored.

The activity is in the [GDPR register](gdpr-register.md#11-staff-ai-assistant).

## How it fails

| What happens | Result |
|---|---|
| The token has expired or was revoked | 401; make a new token |
| The person's role changed | the next call lists the new set of tools |
| The AI picks the wrong customer | the answer names the customer and the id, so the person can see it; nothing is changed |
| A mail or ticket text tries to instruct the AI | the tools never return mail or ticket text, only counts; an action still needs a person's click, and mail only goes to the address on file |
| The AI asks for an action nobody wanted | the request waits in the list; it is rejected or expires after 24 hours |
| A request is approved twice | the second click says it is already done |
| The mail server is down at approval | the approval fails as a whole, the request stays waiting, and the approver sees the error |
| The database is down | the tool returns an error; the AI client says so |

## Tests

`tests/Feature/Mcp/StaffAssistantTest.php`: tools per role, the "did Jos pay?" path with masked e-mail, euro totals, refused tools, refused tokens and sessions, the audit entry, and making and revoking a token.

`tests/Feature/Mcp/AssistantActionsTest.php`: action tools per role, nothing sent before approval, the same request when asked twice, one action for two clicks, refused targets (old invoices, erased customers, staff logins, cancelled plans), the limits, checks at approval (role, expiry, changes), approve and reject in the panel, and deletion with the customer and after a year.
