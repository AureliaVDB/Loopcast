# Invoicing and VAT

How the platform issues invoices, decides the VAT and moves old passwords to bcrypt.

**Decision:** all of this lives in Laravel, not in n8n. **Why:** it must be correct and atomic (done completely or not at all), also when two requests arrive at the same moment.

| What | Where |
|---|---|
| VAT rule per customer | `app/Services/Vat/VatCalculator.php` |
| VAT number check (VIES) | `app/Services/Vat/` (`FakeVatNumberChecker`, `ViesVatNumberChecker`, `CustomerVatCheck`) |
| Invoice numbers | `app/Services/Invoicing/InvoiceNumberer.php` |
| Issuing invoices and credit notes | `app/Services/Invoicing/InvoiceIssuer.php` |
| Payment reference | `app/Services/Invoicing/StructuredReference.php` |
| PDF | `app/Services/Invoicing/InvoicePdf.php`, template `resources/views/pdf/invoice.blade.php` |
| Old MD5 passwords | `app/Auth/LegacyPasswordUserProvider.php` |

## VAT rules

From the handbook:

| Customer | VAT | On the invoice |
|---|---|---|
| Belgium (person or company) | 21% | |
| EU private person | 21% | |
| EU company, VAT number confirmed by VIES | 0% | "VAT reverse charged (Article 196, Directive 2006/112/EC)" |
| Outside the EU | 0% | "No Belgian VAT: the customer is established outside the EU" |

"Reverse charged" means the customer pays the VAT in their own country, not LoopCasts.

**Decision:** when in doubt, the customer pays 21%. That is the case when:
- the country is unknown
- the VAT number was never confirmed
- VIES rejected the VAT number, or did not answer
- the VAT number belongs to another country than the address

**Why:** VAT that was charged but not due is fixed with a credit note. VAT that was due but forgotten is a debt to the tax office.

Money is never a float. Amounts are whole cents, and the rate is in basis points (21% = 2100). VAT is rounded half away from zero, so a credit note is the exact mirror of its invoice. The discount (for example SUMMER26) comes off before VAT.

> **To check with the accountant.** Since July 2021, e-services such as video courses sold to private persons in other EU countries carry the VAT rate of the customer's country once those sales pass €10,000 a year (the OSS scheme). The handbook says 21% for all EU private persons, and the platform follows the handbook. If LoopCasts is over the threshold, only `VatCalculator::decide()` needs a rate per country.

## VAT number check (VIES)

- The platform checks the VAT number before it issues an invoice, and before the database transaction starts, so a slow VIES never holds a lock.
- The answer is stored on the customer (`vat_valid`, `vat_checked_at`) and used for 30 days.
- Staff can force a new check with **Check VAT number (VIES)** on the customer page.
- A changed VAT number forgets the old answer, so 21% applies until the new number is checked.
- Only the VAT number is sent to VIES: no name, no e-mail.
- **Decision:** a timeout or "member state unavailable" is **not** treated as invalid, and the last known answer stays. **Why:** a VIES outage must not turn a real company into an invalid one.

`VIES_DRIVER=fake` (the default, and forced in tests) works offline. A number ending in `000` is invalid, one ending in `999` behaves as "VIES down", and every other well-formed number is valid. For Dutch numbers the `B01` suffix is ignored, so `NL123456000B01` is invalid. `VIES_DRIVER=vies` uses the real EU service.

## Gapless numbering

The accountant's rule: consecutive numbers, never a gap, never twice. "Gapless" means no number is ever skipped.

| Series | Numbers | Used for |
|---|---|---|
| `2026` | `2026-0001`, `2026-0002`, ... | invoices and credit notes of that year |
| `M26-01` | `M26-01-001`, ... | monthly subscription invoices of January 2026 |

How it works:
1. The last number of each series is a row in `invoice_sequences`.
2. Taking a number locks that row (`SELECT ... FOR UPDATE`). A second request waits until the first one is finished.
3. The number is taken **inside the same transaction that saves the invoice**. If anything fails, the counter rolls back with it, and the next invoice gets that number. `InvoiceNumberer::next()` refuses to run outside a transaction.
4. A unique index on the invoice number is the last safety net.

Numbering continues after the imported invoices. The import set the `2026` counter to 283, so the first platform invoice is `2026-0284`. The historical gaps (0023, 0088, 0241) and duplicates (0029, 0071) stay as they were issued; `import:invoices` lists them for the accountant.

**Test:** `tests/Feature/Money/InvoiceNumberConcurrencyTest.php` starts 4 separate PHP processes, each with its own database connection. All of them take numbers from the same series at the same moment. About one attempt in four fails on purpose after taking its number. The committed numbers must be exactly 1 to 160. With the lock removed, this test fails (duplicate numbers), which shows that the test really checks the lock.

## Issuing an invoice

`InvoiceIssuer::forOrder()` (button **Issue invoice** on an order, for admin and finance):

1. Checks the VAT number with VIES, outside the transaction.
2. Locks the order. If it already has an invoice, it returns that invoice instead of issuing a second one, so an n8n retry or a double click is harmless.
3. Refuses old-sheet orders (they were invoiced in Word) and cancelled orders, without using a number.
4. Decides the VAT, takes the next number, and saves the invoice with a **snapshot** of the billing data (name, company, VAT number, address, PO number). An invoice never changes when the customer moves later.
5. Adds a Belgian structured reference (`+++000/0001/55503+++`, check digits modulo 97) that the bank matcher recognises.
6. After the commit, renders the PDF to `storage/app/private/invoices/{series}/{number}.pdf`. A failed render never costs a number; `ddev artisan invoices:render-pdfs` makes the missing ones.

If the order was already paid (checkout first, invoice second), the invoice is issued as paid.

## Credit notes

`InvoiceIssuer::creditNote()` (button **Cancel with credit note**, for admin and finance):
- cancels an invoice in full: same VAT rule, negative amounts, next number in the year series
- marks the invoice "credited"; nothing else on it changes
- can be done once per invoice, and never on a credit note
- whether money goes back to the customer is Marieke's decision, outside the platform (refunds are not automated)

## Old MD5 passwords

The old members script stored unsalted MD5 hashes. They were imported into `users.legacy_password_md5`; `password` stays empty.

- **First successful login:** the password is checked against the MD5 hash once (`hash_equals`). It is then stored as a bcrypt hash, and the MD5 hash is erased.
- **Wrong password:** nothing changes.
- **Password reset:** "Forgot password" also erases the MD5 hash.
- **Audit log:** the password and both hashes are never written to the audit log.

After either event, no MD5 hash is left for that login. Not built yet: send every imported customer a reset mail, so the old (often weak, "first name + number") passwords disappear without waiting for a login.
