# Automation (n8n)

Laravel is the source of truth: it decides and stores everything that must be correct (payment, access, invoice numbers, VAT). n8n does the follow-up work around it: mails, notifications and schedules. It never changes data directly; it only uses the API.

```
 customer pays
      │
 Laravel: order paid ──► access, invoice, welcome mail (one transaction + after commit)
      │                  + outbox row "order.paid"   (same transaction)
      │
      └─► POST http://n8n:5678/webhook/order-paid   {event, type}  + X-Loopcast-Token
                │
           n8n workflow 1 ──► GET  /api/events/{uuid}     (Sanctum token "onboarding")
                          ──► mail to the team             (SMTP → Mailpit)
                          ──► GET  /api/courses?level=beginner
                          ──► "getting started" mail to the customer
                          ──► POST /api/automation-runs   status: success
                │
           any failure ──► n8n workflow 8 ──► POST /api/automation-runs  status: error
                                          ──► alert mail to admin
```

| Course concept | Where |
|---|---|
| event trigger (webhook) | workflow 1 starts when Laravel sends `order.paid` |
| integrations | the Laravel API (HTTP + token), and SMTP (Mailpit locally) |
| error handling | retries on every HTTP and mail step (3 tries); workflow 8 as the global error workflow; the outbox retries delivery from the Laravel side |
| no secrets in workflows | the JSON in `n8n/workflows/` only names credentials; the secrets are in n8n's encrypted credential store |
| time trigger (cron) | workflow 2 (every morning, and Fridays) and workflow 3 (every minute); Laravel's scheduler for `automation:deliver`, see [operations.md](operations.md) |

## Set up (once per machine, and to replace the tokens)

```bash
ddev n8n-setup
```

1. issues new API tokens, one per workflow, and a new webhook secret (stored in `.env` as `N8N_WEBHOOK_SECRET`)
2. puts them, with the Mailpit SMTP settings, into n8n's credential store, through a temporary file that is deleted right away; nothing is printed
3. imports the workflows from `n8n/workflows/`
4. publishes them and restarts n8n

Run it again any time: the old tokens stop working at once. Run it once a year at least, because tokens expire after a year.

The first time you open http://loopcast.ddev.site:5678, n8n asks you to create its owner account. Keep that password in the password manager.

**Changing a workflow:** edit it in the n8n editor, then run `ddev n8n-export` and commit the JSON. Check the diff: it may only hold credential names and ids, never values (a Pest test checks this too).

**Trying it out:** buy something on the site with the demo payment (http://loopcast.ddev.site/pricing). In Mailpit (http://loopcast.ddev.site:8025) you then see:
- Laravel's welcome mail with the invoice
- n8n's "New order" mail to the team
- n8n's "Three courses to start with" mail to the customer

In `/admin` > Settings > Automation runs, the run shows as "success".

## Laravel → n8n: the outbox

- **Recorded in the payment's transaction.** `FulfilOrder` writes an `automation_events` row together with the payment: if the payment is saved, so is the event.
- **Sent after the response**, so the customer never waits for n8n. What it sends: the event id and type, and the shared secret in the `X-Loopcast-Token` header.
  - **No personal data in the webhook.** n8n fetches the details with its own token. A leaked webhook URL or secret therefore gives away nothing.
  - **Why not an HMAC signature:** n8n blocks environment access in workflow code (`N8N_BLOCK_ENV_ACCESS_IN_NODE`, on purpose). Checking a signature in n8n would mean putting the key in the workflow JSON. The header secret lives in the credential store instead, and the fetch-back with a token makes a forged call useless.
- **Retries when n8n is down or answers with an error:** after 1, 5, 15, 60 and 240 minutes (`automation:deliver`, every minute). After that the event is "failed": the panel shows a red badge, and admin can "Send again" once n8n is fixed.
- **Nothing is lost:** an event that never got through stays in the table until someone acts on it.

## n8n → Laravel: the API

| Route | Ability | Used by |
|---|---|---|
| `GET /api/events/{uuid}` | `events:read` | workflow 1 |
| `GET /api/courses?level=&limit=` | `courses:read` | workflow 1 |
| `POST /api/automation-runs` | `runs:write` | workflows 1, 2, 3 and 8 |
| `POST /api/support/inbound` | `tickets:ingest` | workflow 3, see [support.md](support.md) |
| `POST /api/billing/run` | `billing:run` | workflow 2, see [billing.md](billing.md) |
| `GET /api/billing/notices` | `notices:read` | workflow 2 |
| `POST /api/billing/notices/{id}/sent` | `notices:write` | workflow 2 |
| `GET /api/billing/overdue` | `billing:read` | workflow 2 (finance's Friday list) |

- **One token per workflow**, with only its abilities (`AutomationTokens::WORKFLOWS`). The error workflow can only write run reports; the onboarding token cannot touch invoices.
- **The tokens belong to the technical login `n8n@automation.loopcasts.internal`**, which has no role and no password: it can never open the panel or the website. Disable that login and every n8n token stops working.
- **Limits and logging:** 120 calls a minute per token. Every call is logged (token, route, answer), never the body.
- **The event data is minimal:** first name and e-mail, the product, the amount, the country and the invoice number. No address or VAT number. For an erased customer, `customer` is `null`, so workflow 1 sends no mail.
- **Links in API answers use `APP_URL`**, even though n8n calls Laravel at `http://web` inside Docker.

## What breaks first, and what happens then

| Failure | What happens | Who notices |
|---|---|---|
| n8n is down | Laravel keeps the event and retries for about 5 hours; payment and access are not affected | the failed badge in the panel; the warning in the log |
| a token was revoked or expired | workflow 1 fails at "Fetch event details" after 3 tries → workflow 8 | alert mail, and "Automation runs" shows the step and the error |
| Mailpit / the mail server is down | the mail step retries 3 times, then workflow 8 | the panel run report (the alert mail may fail too) |
| Laravel is down | n8n's calls fail → workflow 8 → its report to Laravel fails quietly, the alert mail still goes | alert mail |
| the same event arrives twice | the team gets two "new order" mails; access and invoices are never doubled (Laravel is idempotent) | — |

**Tested by hand (2026-12-07):**
- **The normal run:** the run, both mails and the success report all worked.
- **A broken token:** workflow 8 logged "Fetch event details: Authorization failed" and the admin got the alert mail.

## Data and privacy

- n8n keeps the data of each run (including the customer's e-mail) for 14 days (`EXECUTIONS_DATA_MAX_AGE`).
- The outbox and the run reports hold no personal data and are deleted after a year (`privacy:prune`).
- Locally all mail goes to Mailpit; nothing leaves the machine.

## Workflow 2: renewals and payment reminders

Every morning at 07:00 n8n starts the billing round in Laravel (renewal and monthly invoices, reminders, expiry), then sends the mails it returns and marks each one as sent. Every Friday at 08:00 finance gets the list of invoices unpaid for 30 days or more. Rules, decisions and the failure table: [billing.md](billing.md). Workflow 1 skips paid renewals (`is_renewal` in the `order.paid` event): an existing customer gets no welcome mail.

## Workflow 3: support mail → ticket

Every minute, n8n hands unread mail to support@ to the Laravel API, which makes or updates a ticket. The flow, the risk check and the failure table are in [support.md](support.md). Its successful runs are not saved in n8n (they would hold customer mail); failed runs are, for 14 days.

## Next workflows

- 5 bank import: the matcher already completes a paid order (access, renewal) when a bank payment settles its invoice; the import of the old export does not (it can be a dry run, and must send nothing)

Each gets its own token line in `AutomationTokens::WORKFLOWS`, with only the abilities it needs, and names "8 · Error alerts" as its error workflow.
