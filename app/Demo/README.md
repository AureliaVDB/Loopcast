# Demo and test tools

Nothing in this folder runs the business. These tools exist to try the platform on a local copy and to show it:

| Command | What it does |
|---|---|
| `demo:simulate` | simulated customers: orders, support mail, bank payments, seat changes, sign-ups, questions; `--real-ai` for a run with the real Claude API ([operations.md](../../docs/operations.md#simulated-customers-demo)) |
| `bank:demo-statement` | writes a demo KBC export that pays some open invoices ([payments.md](../../docs/payments.md)) |
| `support:send-test` | sends a mail to the support mailbox as if a customer wrote it ([support.md](../../docs/support.md)) |
| `automation:try-token` | a one-hour API token with one workflow's rights, for the Bruno collection ([automation.md](../../docs/automation.md#trying-the-api-by-hand-bruno)) |

**Decision:** the commands are only registered on a local copy and in the tests (`DemoTools`, called from `AppServiceProvider`). **Why:** they place orders, send mail in customers' names and make API tokens. On a real server they should not exist at all, not merely refuse. Each command still checks the environment itself, as a second barrier.

A new demo tool goes in this folder and in `DemoTools::COMMANDS`. A test checks that every command here is listed there.
