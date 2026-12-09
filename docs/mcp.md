# Staff AI assistant (MCP)

Staff ask questions about the business in their own AI client, for example:

- "Did Jos Peeters pay his last invoice?"
- "Which invoices are more than 30 days overdue?"
- "How much revenue did we make last quarter?"
- "Which video explains webhooks?"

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

The rules come from the staff panel's access matrix ([access.md](access.md)): the assistant never shows more than the panel would.

**Decision:** a tool the person may not use is not listed at all, and is refused when called anyway. **Why:** the AI cannot be talked into a tool it never sees.

**Decision:** read-only. There is no tool that changes, sends or deletes anything. **Why:** the AI turns a question into tool calls, and a wrong guess should cost a wrong answer, not a wrong invoice or a mail to a customer. Actions stay in the panel, where a person clicks.

**Decision:** "did X pay?" takes two steps: `find_customer`, then `customer_overview` with the id. **Why:** two people with the same name exist; the AI has to pick one (or ask) instead of mixing two customers' invoices.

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

Every tool call is in the audit log (log `assistant`): who, which tool, and which customer id. The question and the answer are not stored.

The activity is in the [GDPR register](gdpr-register.md#11-staff-ai-assistant).

## How it fails

| What happens | Result |
|---|---|
| The token has expired or was revoked | 401; make a new token |
| The person's role changed | the next call lists the new set of tools |
| The AI picks the wrong customer | the answer names the customer and the id, so the person can see it; nothing is changed |
| A mail or ticket text tries to instruct the AI | the tools never return mail or ticket text, only counts |
| The database is down | the tool returns an error; the AI client says so |

## Tests

`tests/Feature/Mcp/StaffAssistantTest.php`: tools per role, the "did Jos pay?" path with masked e-mail, euro totals, refused tools, refused tokens and sessions, the audit entry, and making and revoking a token.
