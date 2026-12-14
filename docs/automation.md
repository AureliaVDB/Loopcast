# Automation (n8n)

Laravel is the source of truth. It decides and stores everything that must be correct: payment, access, invoice numbers and VAT. n8n does the follow-up work around it: mails, notifications and schedules. n8n never changes data directly; it only uses the API.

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
| event trigger (webhook) | workflow 1 starts when Laravel sends `order.paid`, workflow 4 on `video.uploaded`, workflow 5 on `bank.uploaded` |
| integrations | the Laravel API (HTTP + token), and SMTP (Mailpit locally) |
| error handling | retries on every HTTP and mail step (3 tries); workflow 8 as the global error workflow; the outbox retries delivery from the Laravel side |
| no secrets in workflows | the JSON in `n8n/workflows/` only names credentials; the secrets are in n8n's encrypted credential store |
| API testing (Bruno) | `bruno/`: the API calls of each workflow, with checks; see [Trying the API by hand](#trying-the-api-by-hand-bruno) |
| time trigger (cron) | workflow 2 (every morning, and Fridays), workflows 3 and 6 (every minute), workflow 7 (every 5 minutes) and workflow 9 (Fridays); Laravel's scheduler for `automation:deliver`, see [operations.md](operations.md) |

## Set up (once per machine, and to replace the tokens)

```bash
ddev n8n-setup
```

1. It issues new API tokens, one per workflow, and a new webhook secret (stored in `.env` as `N8N_WEBHOOK_SECRET`).
2. It puts them, with the Mailpit SMTP settings, into n8n's credential store. This goes through a temporary file that is deleted right away. Nothing is printed.
3. It imports the workflows from `n8n/workflows/`.
4. It publishes them and restarts n8n.

You can run it again at any time: the old tokens stop working at once. Run it at least once a year, because tokens expire after a year.

The first time you open http://loopcast.ddev.site:5678, n8n asks you to create its owner account. Keep that password in the password manager.

**Changing a workflow:** edit it in the n8n editor, then run `ddev n8n-export` and commit the JSON. Check the diff: it may only hold credential names and ids, never values. A Pest test checks this too.

**Trying it out:** buy something on the site with the demo payment (http://loopcast.ddev.site/pricing). In Mailpit (http://loopcast.ddev.site:8025) you then see:
- Laravel's welcome mail with the invoice
- n8n's "New order" mail to the team
- n8n's "Three courses to start with" mail to the customer

In `/admin` > Settings > Automation runs, the run shows as "success".

## Laravel → n8n: the outbox

The outbox is a table of events that still have to reach n8n. Laravel writes to it first and sends from it later.

- **Recorded in the payment's transaction.** `FulfilOrder` writes an `automation_events` row together with the payment. If the payment is saved, so is the event.
- **Sent after the response**, so the customer never waits for n8n. It sends the event id and type, and the shared secret in the `X-Loopcast-Token` header.
  - **Decision:** no personal data in the webhook. n8n fetches the details with its own token. **Why:** a leaked webhook URL or secret then gives away nothing.
  - **Decision:** a shared secret in a header, not an HMAC signature. **Why:** n8n blocks environment access in workflow code (`N8N_BLOCK_ENV_ACCESS_IN_NODE`, on purpose). Checking a signature in n8n would mean putting the key in the workflow JSON. The header secret lives in the credential store instead, and the fetch-back with a token makes a forged call useless.
- **Retries when n8n is down or answers with an error:** after 1, 5, 15, 60 and 240 minutes (`automation:deliver`, every minute). After that the event is "failed". The panel shows a red badge, and admin can "Send again" once n8n is fixed.
- **Nothing is lost:** an event that never got through stays in the table until someone acts on it.
- **Sent once, also when two senders run at the same time.** The job after a payment and the scheduled `automation:deliver` can pick up the same event. A sender first claims the event with one atomic database update; only the winner posts it. If that process dies, the claim runs out after 2 minutes and the event is sent again.
  - Found in the fresh-clone test: a bank import that settled a renewal gave the team two identical "new order" mails, because both senders posted the same event.

## n8n → Laravel: the API

| Route | Ability | Used by |
|---|---|---|
| `GET /api/events/{uuid}` | `events:read` | workflow 1 |
| `GET /api/courses?level=&limit=` | `courses:read` | workflow 1 |
| `POST /api/automation-runs` | `runs:write` | workflows 1, 2, 3, 4, 5, 6, 8 and 9 |
| `POST /api/support/inbound` | `tickets:ingest` | workflow 3, see [support.md](support.md) |
| `POST /api/billing/run` | `billing:run` | workflow 2, see [billing.md](billing.md) |
| `GET /api/billing/notices` | `notices:read` | workflow 2 |
| `POST /api/billing/notices/{id}/sent` | `notices:write` | workflow 2 |
| `GET /api/billing/overdue` | `billing:read` | workflow 2 (finance's Friday list) |
| `POST /api/social/drafts` | `social:draft` | workflow 4 |
| `POST /api/bank/imports` | `bank:import` | workflow 5, see [payments.md](payments.md) |
| `POST /api/newsletters/send-batch` | `newsletter:send` | workflow 6, see [newsletter.md](newsletter.md) |
| `GET /api/health` | `health:read` | workflow 7, see [operations.md](operations.md#uptime-monitoring) |
| `GET /api/reports/weekly` | `reports:read` | workflow 9 |

- **One token per workflow**, with only its own abilities (`AutomationTokens::WORKFLOWS`). The error workflow can only write run reports. The onboarding token cannot touch invoices.
- **The tokens belong to the technical login `n8n@automation.loopcasts.internal`.** It has no role and no password, so it can never open the panel or the website. Disable that login and every n8n token stops working.
- **Limits and logging:** 120 calls a minute per token. Every call is logged (token, route, answer), but never the body.
- **The event data is minimal:** first name and e-mail, the product, the amount, the country and the invoice number. No address or VAT number. For an erased customer, `customer` is `null`, so workflow 1 sends no mail.
- **Links in API answers use `APP_URL`**, even though n8n calls Laravel at `http://web` inside Docker.

### Trying the API by hand (Bruno)

The folder `bruno/` is a [Bruno](https://www.usebruno.com) collection with the calls the workflows make, one folder per workflow, plus the security checks and the staff assistant (MCP).

1. Install Bruno (the desktop app) and open the folder `bruno/` as a collection. Pick the environment "Local".
2. Make a token for one workflow:

   ```bash
   ddev artisan automation:try-token kpi      # or onboarding, billing, support, monitoring
   ```

3. Paste it in the environment as the secret variable `token`, and send the requests in that workflow's folder.
4. For the staff assistant folder, make a personal token in `/admin` > Settings > AI assistant and paste it as `staffToken`.

What to look at:

- "Security checks": no token gives 401, a made-up token 401, and the KPI token on the health check 403. A token only opens its own workflow's routes.
- "Staff assistant (MCP)": the same "list tools" call gives a support member fewer tools than finance, and "Revenue report" is refused for support.
- Every request has checks (status code, the shape of the answer, and for the KPI report and the event: no extra personal data). Bruno shows them as passed or failed.

The whole collection can also run from the command line, for example:

```bash
cd bruno && npx @usebruno/cli run "6 KPI report (workflow 9)" --env Local --env-var token=<token>
```

**Decision:** a separate try-out token (`try:<workflow>`) with the same abilities as the workflow's token, ending after an hour. **Why:** issuing a new n8n token would stop the running workflow, and a short life means a token left in Bruno is soon worthless. The automation overview ignores try-out tokens. `--revoke` ends them all; on production the command refuses.

**Decision:** tokens are Bruno *secret* variables. **Why:** Bruno keeps those on the computer, outside the collection files, so they never end up in git. A test checks that no file in `bruno/` contains a token.

**Decision:** only calls that read, plus the support mail, which makes one test ticket. The billing run, "mark as sent", the newsletter batch, the bank import, the social drafts and the run reports are left out. **Why:** those change invoices, send mail to customers, or fill the automation overview with fake runs. They run from their workflow.

## What breaks first, and what happens then

| Failure | What happens | Who notices |
|---|---|---|
| n8n is down | Laravel keeps the event and retries for about 5 hours; payment and access are not affected | the "n8n is down" mail from Laravel (`monitor:n8n`) within 10 minutes; the failed badge in the panel |
| a token was revoked or expired | workflow 1 fails at "Fetch event details" after 3 tries → workflow 8 | alert mail, and "Automation runs" shows the step and the error |
| Mailpit / the mail server is down | the mail step retries 3 times, then workflow 8 | the panel run report (the alert mail may fail too) |
| Laravel is down | n8n's calls fail → workflow 8 → its report to Laravel fails quietly, the alert mail still goes. Workflow 7 notices within 10 minutes, also when no other workflow runs | alert mail; the "DOWN" mail |
| the same event arrives twice (n8n answered after the 5-second timeout, so Laravel sent it again later) | the team gets two "new order" mails; access and invoices are never doubled (Laravel is idempotent). Two senders at the same moment can no longer cause this: the claim above | — |

Idempotent means that handling the same event twice has the same result as handling it once.

**Tested by hand:**
- **The normal run:** the run, both mails and the success report all worked.
- **A broken token:** workflow 8 logged "Fetch event details: Authorization failed" and the admin got the alert mail.

## Data and privacy

- n8n keeps the data of each run (including the customer's e-mail) for 14 days (`EXECUTIONS_DATA_MAX_AGE`).
- The outbox and the run reports hold no personal data. They are deleted after a year (`privacy:prune`).
- Locally all mail goes to Mailpit. Nothing leaves the machine.

## Workflow 2: renewals and payment reminders

Every morning at 07:00, n8n starts the billing round in Laravel: renewal and monthly invoices, reminders and expiry. It then sends the mails Laravel returns and marks each one as sent. Every Friday at 08:00, finance gets the list of invoices unpaid for 30 days or more. The rules, decisions and failure table are in [billing.md](billing.md). Workflow 1 skips paid renewals (`is_renewal` in the `order.paid` event), so an existing customer gets no welcome mail.

## Workflow 4: new lesson → social post drafts

Content staff add a lesson on the course page in `/admin`, with a few lines on what it shows. Laravel sends `video.uploaded` through the outbox. Workflow 4 asks Laravel for the drafts, mails marketing that they are ready, and reports the run. Marketing finds one draft per platform (LinkedIn, X, Instagram, YouTube) under Marketing > Social posts: they edit it, click the text to copy it, paste it on the platform and mark it as posted. "Draft social posts" on a lesson asks for new drafts.

```
 content staff add a lesson ──► outbox "video.uploaded" ──► n8n workflow 4
                                                              │
                     POST /api/social/drafts (token "social") ◄┘
                       Laravel: AiClient (title, course, summary) → 4 drafts, link added
                                │   bad or missing answer → the standard text
                     mail to marketing ──► Marketing > Social posts: edit, copy, "Mark as posted"
```

- **Decision:** drafts in the panel, no posting to the platforms. **Why:** posting needs a developer app and an approval per platform, and a paid API for X. It would also put login tokens in the system and make the demo depend on four outside services. A post is public at once and cannot be taken back, so a person reads every post first anyway. Copying it takes seconds.
- **Decision:** Claude writes the drafts (the larger model), through `AiClient`. **Why:** the same news is written four times in a different length and tone. That is a language task: a template reads the same every week.
- **Decision:** the input is the lesson's title, course and summary, written by our own staff. **Why:** no customer text means no prompt injection from outside, and no personal data goes to the AI. The model gets no tools.
- **Decision:** Laravel adds the course link, never the model. **Why:** a link the model writes can be wrong or made up. A post with a link in it, or one that is too long for its platform, gets the standard text instead.
- **Decision:** new drafts replace only drafts nobody touched. **Why:** an edited or posted text is someone's work.
- **Not built:** the video files themselves (upload, transcript, subtitles, chapters). The demo lessons have no real video, so the drafts come from the summary, not a transcript.

| Failure | What happens | Who notices |
|---|---|---|
| the AI is off (fake driver), times out or answers badly | every post, or the bad one, gets the standard text; the lesson is never blocked | "Written by: standard text" in the list; the run report counts the AI posts |
| n8n is down when the lesson is added | the outbox retries for about 5 hours | the "n8n is down" mail; the failed badge |
| Laravel is down | the call retries 3 times, then workflow 8 | the alert mail |
| the event arrives twice | the second call returns the same drafts; no second AI call | – |

**Tested by hand:** a lesson added to "n8n basics" gave 4 drafts in the panel (standard texts, the AI being on the fake driver), the mail to marketing and a success line in "Automation runs". With the API key, Claude wrote all four drafts in one call (365 tokens in, 383 out, about half a cent, 3.6 seconds). Each was within its length limit, and Laravel added the link.

## Workflow 5: bank statement import

Finance uploads a KBC export in the panel. Laravel checks and stores it, and sends `bank.uploaded` to n8n through the outbox. Workflow 5 asks Laravel to import and match it, mails finance the counts and reports success. The flow, the decisions and the failure table are in [payments.md](payments.md).

## Workflow 3: support mail → ticket

Every minute, n8n hands unread mail to support@ to the Laravel API, which makes or updates a ticket. The flow, the risk check and the failure table are in [support.md](support.md). Successful runs are not saved in n8n, because they would hold customer mail. Failed runs are kept for 14 days.

## Workflow 6: newsletter

Every minute, n8n asks Laravel to send the next batch of an approved newsletter (at most 90 mails). Laravel builds and sends each mail itself, with a personal one-click unsubscribe link and headers the n8n mail node cannot set. When the last batch is out, n8n mails marketing the counts and reports the run. Successful runs are not saved in n8n (most of them find nothing to send). The list, the decisions and the failure table are in [newsletter.md](newsletter.md).

## Workflow 7: uptime monitoring

Every 5 minutes, n8n asks `GET /api/health` how the platform's parts are doing, and mails the admin only when the state changes. Laravel checks n8n in return. The checks, decisions and what to do on an alert are in [operations.md](operations.md#uptime-monitoring). Successful runs are not saved in n8n (288 a day, all the same).

## Workflow 9: weekly KPI report

Every Friday at 08:00 (Marieke's admin day), n8n fetches `GET /api/reports/weekly` and mails the report to the admin, then reports the run. The week is the 7 days before the report day, compared with the week before. `ddev artisan report:weekly` shows the same report without sending it (`--date=` for an earlier week).

| Part | Figures |
|---|---|
| Money | invoiced (net, after credit notes), received on invoices, still to come in and overdue |
| Orders and customers | paid orders per product, new customers, customers with an active subscription against the goal of 3,000, recurring revenue per month, renewals and stops in the next 30 days, subscriptions that ended |
| Support | tickets in, closed and open; first answers later than the promise of 1 working day; the median time to a first answer |
| Newsletter | subscribers, new and unsubscribed this week, mails sent |
| Automation | failed runs this week, and the workflows and scheduled jobs that are late or failing now |

- **Decision:** Laravel counts, n8n only schedules and mails. **Why:** the figures come from one place, the same queries as the revenue page, so the report and the panel never disagree. Before, two people who summed the green rows got different totals.
- **Decision:** counts and amounts only: no names, addresses or invoice lines. **Why:** the mail can be forwarded to the whole team, and nothing personal sits in a mailbox. The details stay in the panel, behind a login.
- **Decision:** a plain-text mail, no charts or dashboard. **Why:** it is read once a week in a mailbox; the panel already has the revenue page and the automation overview for the details.

| Failure | What happens | Who notices |
|---|---|---|
| Laravel is down at 08:00 | the fetch retries 3 times, then workflow 8 | the alert mail; no report that Friday |
| n8n is down at 08:00 | no run; n8n does not catch up a missed weekly run | the automation overview shows workflow 9 as late after a week and two hours; `report:weekly` gives the same figures by hand |
| a figure looks wrong | the report reads the same tables as the panel | check the figure on the revenue page or with `report:weekly --date=` |

**Tested by hand:** a run through n8n delivered the report to Mailpit and left a success line in "Automation runs".

## Seeing what runs

`/admin` > Settings > Automation overview lists every workflow with its trigger, when it was last seen, its last report and what it did today, and every scheduled job with its last and next run. See [operations.md](operations.md#automation-overview).

## Adding a workflow

The core workflows (1, 2, 3, 5 and 8) and workflows 4, 6, 7 and 9 are built. A new workflow gets its own token line in `AutomationTokens::WORKFLOWS`, with only the abilities it needs, and names "8 · Error alerts" as its error workflow.

**After `ddev n8n-setup`** the scheduler and PHP-FPM are restarted. **Why:** long-running PHP processes keep the environment they started with, and Laravel never overwrites a variable that is already set. Without the restart they would keep sending the old webhook secret, and n8n would refuse every event.
