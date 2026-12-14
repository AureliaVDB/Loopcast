# Staff panel access

Who may see and change what in the staff panel at `/admin`.

The matrix below comes from `App\Enums\Role::permissions()`. `RoleSeeder` writes it to the database. After a change to the matrix, run:

```bash
ddev artisan db:seed --class=RoleSeeder
```

The tests in `tests/Feature/Panel/AccessMatrixTest.php` open every screen as every role. They check each result against this matrix.

## The matrix

- **C** = can see and change
- **S** = can see only
- **–** = the screen is hidden, and opening it by URL gives "403 Forbidden"

| Area (menu item) | admin | finance | support | content | marketing | developer |
|---|---|---|---|---|---|---|
| Customers | C | C | C | – | – | – |
| Orders | C | C | S | – | – | – |
| Subscriptions and team seats | C | S | C | – | – | – |
| Invoices | C¹ | C¹ | S | – | – | – |
| Payments (bank review queue) | C | C | – | – | – | – |
| Courses and videos | C | S | S | C | S | S |
| Products, prices and discount codes | C | S | – | – | – | S |
| Logins and roles | C | – | – | – | – | – |
| Audit log | S¹ | – | – | – | – | – |
| Newsletters | C | – | – | – | C | – |
| Newsletter list | C | C² | C² | – | C | – |

¹ "Change" on invoices means two buttons, never editing: **Issue invoice** on an order made on the platform, and **Cancel with credit note** on an invoice. The app picks the number, the VAT and the amounts (see [invoicing.md](invoicing.md)). Nobody types or edits an invoice. The audit log is read-only for everyone, admin included, because it is evidence.

² Support and finance handle the support mailbox, where "please take me off the list" replies arrive. They can see the list and press **Unsubscribe**; nobody can add an address by hand (see [newsletter.md](newsletter.md)).

A person can have more than one role and gets everything each role allows. For example, the founder is admin and finance.

Customers (`customer`, `team_owner`) have no staff permissions and can never open `/admin`.

## Rules that apply to every role

- **Nothing is deleted from the panel**, with one exception: support can empty the spam folder (flagged tickets nobody answered, see [support.md](support.md#the-spam-folder)). No record has a delete button, and the policies refuse a delete even when it is called directly. Invoices must be kept for 7 years. A customer who asks to be forgotten goes through the GDPR erasure process (see [security.md](security.md#privacy-gdpr)), not a delete button.
- **Invoices are never typed in or edited.** Orders from the old sheet get no new invoice, because they were already invoiced in Word. Everyone who may see invoices may download the PDF.
- **Payments are never typed in.** They come only from the bank import. A person confirms, links or ignores them in the review queue. The app records who did it and when.
- **Seats on a team licence** are added and removed with the buttons on the licence page. The app refuses a seat beyond the paid number, the same e-mail twice, and seats on a licence that is not active. A removed seat keeps its history (`removed_on`).
- **An admin cannot lock themselves out.** On their own login, the roles and "Login disabled" fields are greyed out.
- **A disabled login** can no longer open the staff panel. The customer side checks the same field.
- **Every change is logged** in the audit log: who did it, when, and the old and new values. Role changes are logged too. Signing in is not in the audit log; the last sign-in time is shown on the login itself.

## Where it lives in the code

| What | Where |
|---|---|
| The matrix | `app/Enums/Role.php` (`permissions()`) |
| Writing it to the database | `database/seeders/RoleSeeder.php` |
| Checks per screen | `app/Policies/*Policy.php` (they extend `StaffPolicy`) |
| Who may open `/admin` at all | `User::canAccessPanel()` |
| Seat rules | `app/Services/Subscriptions/SeatManager.php` |

The panel runs in Filament's strict authorization mode. A screen without a policy throws an error instead of being open to everyone.

## Demo logins

On a local install, the seeder creates one demo login per role (see the README). Sign in as each one to see the panel as that person sees it.
