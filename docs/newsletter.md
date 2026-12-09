# Newsletter (workflow 6)

**Before:** every Thursday Yasmine sent the newsletter as about 69 BCC mails of 90 addresses each: the host allowed 100 recipients a mail and only a few thousand mails an hour. That took about 3 hours. The list was an Excel file with about 6,200 addresses and no record of consent. There was no unsubscribe link ("reply to this mail"), so unsubscribes were handled by hand from the replies, and once the addresses went into CC instead of BCC.

**Now:**
1. Marketing writes the newsletter in `/admin` > Marketing > Newsletters and presses "Send me a test".
2. After reading the test in their own mailbox, they press "Approve and schedule" and pick a time (default: the next Thursday at 10:00).
3. From that time, n8n workflow 6 asks the platform for one batch a minute. Each batch is at most 90 mails, one mail per person.
4. When the last batch is out, marketing gets a mail with the counts.

Every mail has a personal one-click unsubscribe link. Nobody ever sees anyone else's address.

## The list

| Status | Meaning | Gets |
|---|---|---|
| subscribed | consent is recorded (the "Basis" column says how) | the newsletter |
| pending | waits for a click on a confirm link | at most one confirm mail |
| unsubscribed | the address and name are deleted; only a hash (a fingerprint of the address) is kept | nothing, ever |

Ways onto the list, always by the person:
- **the sign-up form** at the bottom of every page: double opt-in. The address gets a confirm mail and is only on the list after the click. Without a click it is removed after 7 days.
- **the account page**: a logged-in customer ticks the box. The address is already proven by the login, so no confirm mail.

Nobody adds an address by hand: there is no "add" button in the panel.

Ways off the list:
- the link at the bottom of every newsletter (a page with one button);
- the mail client's own "Unsubscribe" button: the `List-Unsubscribe` and `List-Unsubscribe-Post` headers (RFC 8058) make it work in one click, without opening a page;
- the account page;
- staff, after a "please remove me" reply: support and marketing can press "Unsubscribe" in Marketing > Newsletter list;
- a GDPR erasure of the account.

**Decision:** an unsubscribed address keeps only its SHA-256 hash. **Why:** the address must never be mailed or imported again, and a hash can be checked without keeping the address. It is pseudonymous, not anonymous: someone who already knows the address can check it. That is the point, and the reason it is in the [GDPR register](gdpr-register.md#12-newsletter).

**Decision:** confirm and unsubscribe links open a page with a button; they do not act on the click itself. **Why:** mail scanners open every link in a mail. They must not confirm a sign-up or unsubscribe anyone. The one-click POST from the mail client is the only exception: scanners do not send POSTs.

## The old list

`ddev artisan import:subscribers` (also part of `import:all`, after the customers) reads `newsletter list MASTER.xlsx` and the 46 "unsubscribe" replies in Yasmine's old inbox.

**Decision:** customers on the old list stay subscribed; everyone else gets one confirm mail and is removed 30 days later without a click. **Why:** the list has no record of consent.
- Belgian law allows mailing your own customers about similar products, as long as every mail has an unsubscribe link (the "soft opt-in").
- For the others there is no basis to keep mailing. One mail that asks is common practice. It is still a grey area: the data protection authority can see that mail itself as marketing. The safer choice would be to delete them without asking. It was decided against, because marketing would lose most of the list.

Result on the real files:

| | Addresses |
|---|---|
| rows in the sheet | 6,195 |
| twice on the list | 228 (skipped) |
| unreadable (no @, and so on) | 47 (skipped); 8 typing slips repaired |
| customers: stay subscribed | 858 |
| not customers: get the confirm mail | 5,046 |
| replied "unsubscribe": off the list | 16 |
| replied "unsubscribe", already gone from the sheet: kept as a hash | 29 |

The replies are read with keyword rules in English, Dutch and French ("unsubscribe", "uitschrijven", "remove", "stop", "désabonner", …). All 46 old replies are short and clear, so no AI is needed. A reply that the rules do not recognise is listed in the import report for a person to read.

The mail text is untrusted input. It only decides yes or no for its own sender. An address written in the text ("also remove my colleague …") is never acted on.

The "sent?" column (an x on about half the rows) is ignored: it was the progress marker for the BCC batches.

**Sending the confirm mail:** in Marketing > Newsletters, "Confirm mail to the old list" makes a draft with a ready text. It is tested and approved like any newsletter. It goes only to the pending addresses from the old list, and adds the confirm link and the date the address will be deleted.

## How a send works

```
marketing: write → test → approve (send time)
n8n, every minute: POST /api/newsletters/send-batch
Laravel: idle | start (fix the recipients) | send ≤ 90 | finished → summary
n8n: on "finished": mail marketing + report the run
```

- **The recipients are fixed when the send starts:** one delivery row per address. Someone who unsubscribes during the send is skipped.
- **A sent row is never sent again.** If n8n, Laravel or the server stops in the middle of a send, the next run carries on where it stopped.
- **Retries:** a failed mail is tried again in the next runs, at most 3 times.
- **Three failures in a row stop the batch:** the mail server is probably down. The answer is a 503, so the n8n run fails and the error workflow (8) records it. The rest waits for the next minute.
- **A lock** stops two runs at the same time from sending the same batch twice.
- **90 a minute** stays under the old host's limits. It is a setting (`NEWSLETTER_BATCH_SIZE`); a real newsletter provider allows more. 6,000 addresses take about 70 minutes.

**Decision:** Laravel builds and sends each mail; n8n paces the sending. This is different from the billing mails, which n8n sends itself. **Why:**
- Every mail needs the `List-Unsubscribe` headers for one-click unsubscribe, and the n8n mail node cannot set custom headers.
- The personal unsubscribe links are keys to someone's subscription; like the set-password link in workflow 1, they do not pass through n8n.

n8n keeps the parts it is good at: the schedule, the pacing, the summary mail, and the error workflow.

**Decision:** no open or click tracking. **Why:** a tracking pixel and rewritten links are personal data about reading habits and need consent of their own. The panel shows what is known without tracking: sent, failed, and how many people unsubscribed after each newsletter.

**Decision:** whoever writes the newsletter may also approve it; the test mail in their own mailbox is the check. **Why:** marketing is one person, and a second approver would only add waiting time. A changed text needs a new test before it can be approved.

## What breaks first

| Failure | What happens | Who notices |
|---|---|---|
| the mail server refuses or is down | the batch stops after 3 failures; it carries on by itself when the server is back | Settings > Automation runs (workflow 8); the error mail goes through the same mail server, so it may not arrive |
| n8n is down | nothing is sent; the newsletter stays "sending" or "scheduled" and starts when n8n is back | the "n8n is down" mail (`monitor:n8n`) |
| a newsletter went out with a mistake | "Stop sending" in the panel: nobody else gets it; sent mails cannot be taken back | marketing |
| marketing forgets to approve | it is not sent: a draft never goes out by itself | marketing |
| the list contains a spam trap or dead addresses | locally nothing happens (Mailpit takes everything). With a real provider, bounces must be handled; not built | — |

Locally every mail goes to Mailpit, which keeps only the newest mails. A send to the whole list pushes older test mails out.

## Privacy

| Data | Kept |
|---|---|
| address, first name, basis, dates | while subscribed |
| pending sign-up | 7 days after the confirm mail |
| pending from the old list | 30 days after the confirm mail |
| unsubscribed | only the hash, the dates and how |
| who got which newsletter | 1 year; the counts stay on the newsletter |

All of it is cleaned up by `privacy:prune` every night. The data export on the account page includes the newsletter record; erasure takes the address off the list.

## Tests

`tests/Feature/Newsletter/NewsletterTest.php`: the import rules, double opt-in, one-click unsubscribe with the headers, sending in batches with skips, the pause on mail errors (without the address in the error), test before approval, the confirm mail to the old list and its 30-day clean-up, the API token, the account checkbox and the panel rights.
