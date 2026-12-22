# PowerGarage

A multi-garage PHP + MariaDB workshop management application for car garages. Each garage keeps its own customers, vehicles, repair orders, payments, staff and settings. Garage managers self-register, verify their email, create Technician and Labor accounts, and print customer bills on A4, A5 or 80mm thermal paper. A platform administrator reviews every garage, tracks its expiry date, attaches the subscription bill that confirms the expiry, and receives an email when a new garage is verified.

- **Server:** PHP 8.5 (no framework, no Composer packages, no build step)
- **Database:** MariaDB at `localhost` — database `PowerGarage`, user `deck`, password `0000`
- **Local preview URL:** <http://127.0.0.1:8090>
- **Local preview administrator console:** <http://127.0.0.1:8090/admin/>
- **Published directory:** `/home/deck/Documents/www/powerplayx.com/PowerGarage/`
- **Published URL on this server:** <http://127.0.0.1/PowerGarage/>
- **Public site URL:** <https://powerplayx.com/PowerGarage/>
- **Version:** v0.69 (build 19)
- **Currency:** Thai baht (฿) by default, configurable per garage

## Initial accounts

The database contains one seeded administrator and one seeded manager for the existing `PowerGarage` garage. Both are already email-verified so they can sign in immediately.

| Role | Email | Password |
| --- | --- | --- |
| Administrator | `admin@powergarage.local` | `Admin@12345` |
| Garage Manager (PowerGarage) | `manager@powergarage.local` | `Manager@12345` |

**Change both passwords after the first sign-in** on the Account page. The administrator should also change their email from Account to a real address, or set `PG_ADMIN_EMAIL`, so new-garage notifications reach a real inbox.

The seeded garage manager email is a local address. Manager sign-in emails are fixed after registration; Technician and Labor emails can be changed by their manager. New garages registered through the public registration page choose their own real manager email and must verify it. Administrators can change their own email from Account.

## Features

Multi-garage platform:

- **Garage registration** — a Garage Manager registers a garage, manager name, phone, address, email and password.
- **Email verification** — a 6-digit code is emailed to the manager. The account cannot sign in until the code is confirmed. Codes expire after 30 minutes, allow 5 attempts and can be resent after a 60-second cooldown.
- **Administrator notification** — once the manager confirms the email, an email is sent to the platform administrator(s) with the new garage details and its trial expiry date.
- **Administrator console** — summary counts and a per-garage table with manager, status, verified date, expiry date, team size and job count.
- **Administrator workspace** — administrators can open any garage from the console and use that garage's full workshop menu, then switch to another garage.
- **Manager account recovery** — administrators can set a new manager password and lower the manager role to Technician or Labor without knowing the current password, from the garage page or the workspace Team page.
- **Subscription tracking** — expiry status is derived from the confirmed expiry date: Pending verification, Active, Expiring soon, Expired or No expiry set.
- **Bill attachments** — the administrator uploads a PDF/JPG/PNG/WebP subscription bill with the expiry date it confirms. The uploaded file is stored privately under `storage/bills/` and can be downloaded by administrators and that garage's manager.
- **Expired garage lock** — an expired garage's manager is sent to the Billing page, while staff see an access-paused page. A new bill with a future expiry date restores access automatically.
- **Garage isolation** — every query and record write is scoped to the signed-in user's garage. Managers cannot see or edit another garage's customers, vehicles, orders, settings, users or bills.

Garage workflow:

- **Dashboard** — today's jobs, in-progress count, money collected today, outstanding balances, last-seven-days chart and quick actions.
- **Repair orders** — customer, vehicle, service date, mileage, complaint, diagnosis, assigned mechanic, job status and internal notes.
- **Quick new-job entry** — open a new repair order without creating the customer or vehicle first. Type a customer name, mobile or car plate to search existing records grouped by customer and their vehicles, or enter a new customer name, mobile and plate; missing records are created when the order is saved.
- **Parts and labour** — any number of line items with type, description, quantity and unit price. Quantities may be decimal (for example 4.5 litres of oil).
- **Payments** — full or partial payments by cash, bank transfer, card or other method, with date, reference and note. Overpayment and future payment dates are rejected. Removing a payment brings the balance back.
- **Billing** — subtotal, discount, VAT rate and total are calculated automatically. Each order stores its own VAT rate. Editing a paid order cannot lower the total below payments already received.
- **A4, A5 and 80mm thermal printing** — every repair order can be printed on A4 (210 × 297 mm), A5 (148 × 210 mm) or an 80mm thermal receipt roll, or saved as a PDF.
- **Garage logo** — the manager (or an administrator in that workspace) uploads a JPG, PNG or WebP logo (up to 2 MB) in Settings; it appears in the sidebar and on customer bills and can be replaced or removed.
- **Invoice footer image** — upload a JPG, PNG or WebP image (up to 2 MB) in Settings; it prints above the footer message on customer bills, for example a payment QR code or thank-you mascot.
- **Search** — search customer name, mobile phone, email, address, notes, car plate, province, make, model, VIN, order number, complaint, diagnosis and mechanic. Mobile numbers and plates match with or without spaces/dashes.
- **Day grouping** — Repair orders are grouped by service date with daily counts, billed totals and outstanding balances.
- **Pagination** — repair-order, customer, vehicle, search-result and repair-history lists show 100 records per page, with the active filters preserved.
- **Settings** — garage logo, name, address, phone, email, Tax ID, invoice prefix, default VAT rate, currency symbol, default paper and invoice footer, per garage.
- **English / ไทย interface** — use the globe control in the top bar or Account → Language. The choice is saved in the browser. Menus, forms, messages, invoices and dates are translated; verification and new-garage notification emails follow the language active when they are sent. User-entered data, notes and item descriptions are left as entered.
- **Light and dark themes** — toggle from the top bar or Account → Appearance. The choice is saved in the browser; the system preference is followed until a choice is made. Printed bills always stay on white paper.
- **Responsive interface** — usable on desktop, tablet and phone.

## Roles and permissions

| Action | Administrator | Garage Manager | Technician | Labor |
| --- | --- | --- | --- | --- |
| Administrator console, expiry, bill attachments | Yes | — | — | — |
| Full workshop menu for a selected garage | Yes (any garage) | Yes (own garage) | Role-limited | Role-limited |
| Billing and expiry | Yes (selected garage) | Yes | — | — |
| Settings | Yes (selected garage) | Yes | — | — |
| Create/edit Technician and Labor accounts | Yes (selected garage) | Yes | — | — |
| Reset manager password / lower manager role | Yes | — | — | — |
| Customers and vehicles: create/edit | Yes | Yes | Yes | — |
| Customers and vehicles: view | Yes | Yes | Yes | Yes |
| Repair orders and line items: create/edit | Yes | Yes | Yes | — |
| View repair orders | Yes | Yes | Yes | Yes |
| Update job status | Yes | Yes | Yes | Yes |
| Update diagnosis and mechanic | Yes | Yes | Yes | Yes |
| Record/remove payments | Yes | Yes | — | — |
| Delete customers, vehicles and orders | Yes | Yes | — | — |
| View/print bills | Yes | Yes | Yes | Yes |
| Download subscription bills | Yes | Yes (own garage) | — | — |

Administrators can open any garage with **Admin → Garages → Open** and work inside its complete workshop menu with full access, then switch to another garage. They bypass the expired-garage lock in that workspace so they can repair subscription data. A garage has one manager account, created during registration. Managers create Technician and Labor accounts from **Team**. Administrators can reset the manager password or lower the manager role to Technician or Labor from **Admin → Garages → Manage manager account** (also linked from Team). No old password is required; lowering the role leaves the garage without a manager account, while the administrator retains workspace access.

## Registration and email verification

1. Open **Register your garage** from the sign-in page.
2. Enter the garage and manager details plus a password (8+ characters, at least one letter and one number).
3. The garage is created in **Pending verification** status. A 6-digit code is emailed to the manager.
4. The manager enters the code on the Verify email page. The code expires after 30 minutes; five incorrect attempts lock that code. A new code can be requested after 60 seconds.
5. When the code is confirmed, the manager account is verified, the garage receives a trial expiry date (`PG_TRIAL_DAYS`, default 30 days) and an email is sent to the administrator notifying them of the new garage.
6. The manager signs in and can create Technician and Labor accounts.

Until the email is verified, signing in with the correct password redirects to the verification page instead of opening the garage.

### Email delivery

Email delivery is controlled by `PG_MAIL_DRIVER`:

- `log` (default) — emails are captured in the administrator **Email log** instead of being sent to external inboxes. In this local mode, the administrator can retrieve a manager's verification code from the Email log. This is useful for testing and localhost use.
- `smtp` — emails are delivered through a real SMTP server (STARTTLS, implicit SSL or plain, with optional AUTH LOGIN).

To send real verification emails and administrator notifications, configure SMTP in the environment before starting the app. For example:

```bash
export PG_MAIL_DRIVER=smtp
export PG_SMTP_HOST=smtp.example.com
export PG_SMTP_PORT=587
export PG_SMTP_ENCRYPTION=tls
export PG_SMTP_USERNAME=your-username
export PG_SMTP_PASSWORD=your-password
export PG_MAIL_FROM=no-reply@example.com
export PG_MAIL_FROM_NAME="PowerGarage"
export PG_ADMIN_EMAIL=owner@example.com
./run.sh
```

Use `PG_SMTP_PORT=465` with `PG_SMTP_ENCRYPTION=ssl` for implicit TLS. Use `PG_SMTP_ENCRYPTION=none` for a local/test relay. Set `PG_SMTP_VERIFY_PEER=false` only for a self-signed certificate on a trusted local server. When `PG_ADMIN_EMAIL` is set, it overrides the administrator accounts for new-garage notifications. Otherwise notifications go to all active administrator accounts.

By default, the local environment uses the email log, so no mail server is required to try the complete registration and verification flow.

## Subscription expiry and bills

### Expiry lifecycle

- A newly verified garage gets a trial expiry date equal to its **manager email verification date + `PG_TRIAL_DAYS`** (default 30 days). If the administrator already stored an expiry date before verification, that date is kept.
- The administrator can attach a bill at any time. The expiry date entered with the bill immediately replaces the garage's current expiry date.
- A **past expiry date** marks the garage Expired and pauses workshop access. A **future expiry date** restores or extends access.
- A garage expiring within `PG_EXPIRY_WARNING_DAYS` (default 7) is marked **Expiring soon**.
- An expired garage's manager can still open **Billing**, **Account** and download bills. Staff are shown an access-paused page. All other workshop pages redirect back to Billing/Expired until a future expiry is saved.

### Administrator bill attachment

1. Sign in as the administrator and open a garage.
2. In **Attach subscription bill**, choose the expiry date the bill confirms, select a PDF/JPG/PNG/WebP file (up to 5 MB) and optionally add a note.
3. Submit. The bill is stored as a private file, the garage's expiry date is updated, and both the bill and expiry appear in the garage's billing history.
4. The garage manager can download their garage's bills from **Billing**.

The local PHP limits are raised by `run.sh` (`upload_max_filesize=8M`, `post_max_size=12M`, `memory_limit=512M`) and by the published `.user.ini` files, so uploads and the large imported repair-order data can be processed. Attachments are validated by MIME type and saved under `storage/bills/<garage-id>/`; direct web access to `storage/` is denied. Garage logos and invoice footer images are similarly validated and stored under `storage/logos/<garage-id>/` and `storage/footer_images/<garage-id>/`.

## Quick start

MariaDB should be running and the database already migrated. In a fresh checkout, create the local configuration first:

```bash
cp config.example.php config.php
# edit config.php and set PG_DB_USER / PG_DB_PASS (or export the PG_DB_* variables)
```

This workspace already has its `config.php`. Start the local preview with:

```bash
cd /home/deck/Documents/PowerGarage
./run.sh
```

Open <http://127.0.0.1:8090> and sign in with one of the initial accounts. The built-in server binds to `127.0.0.1` only. To stop it, press `Ctrl+C`. Use another port with:

```bash
PG_PORT=8099 ./run.sh
```

### First configuration

1. Sign in as the administrator and change the password and email from **Account**. Set a real administrator email if you plan to use real SMTP delivery.
2. From the administrator console, review the `PowerGarage` garage and confirm/extend its expiry date if needed.
3. Sign in as the garage manager (or register a new garage). Open **Settings** and fill in the garage name, address, phone, email and Tax ID used on bills.
4. Change the manager password from **Account**.
5. If you want real email delivery, stop the server, configure the SMTP variables above, and start it again.

The dashboard shows a reminder until the garage address and phone are set, because those are normally needed on a customer bill.

## Publishing

The site is published into the `powerplayx.com` website tree at:

```text
/home/deck/Documents/www/powerplayx.com/PowerGarage/
```

After **every code update**, publish the application with:

```bash
./scripts/publish.sh
```

The script:

1. Checks PHP syntax before copying anything.
2. Increments the build number (and therefore the app version) unless `--no-bump` is passed.
3. Syncs the application into the published directory while preserving uploaded subscription bills, logos and footer images in `storage/`.
4. Installs the Apache and PHP-FPM settings for this target.
5. Creates small entry-point files in the published root that include each page under `public/`, so URLs such as `/PowerGarage/login.php` resolve without `mod_rewrite`. The real PHP files stay under `public/` and remain available to internal includes.
6. Applies permissions so Apache/PHP-FPM can read the code and write subscription bills, logos and footer images.

Do not edit the published copy directly: the next publish overwrites code changes. Edit this source tree and run the script again.

The published directory is designed to be mounted at `/PowerGarage/` on `powerplayx.com`. If the folder name or domain changes, update `SetEnv PG_BASE_PATH` and `SetEnv PG_APP_URL` in [deploy/powerplayx.htaccess](deploy/powerplayx.htaccess) and publish again. The application automatically prefixes links, redirects, assets and email URLs with the mount path. The deployment has no symlinks, so it can be uploaded or synchronised with standard file-copy tools.

The deployed session cookie is named `powergarage_session`, scoped to `/PowerGarage/`, and marked `Secure` when the request arrives over HTTPS. In the current environment the published copy can be viewed directly at <http://127.0.0.1/PowerGarage/>; the public URL becomes available when this directory is synchronised to the public website host.

## Versioning

The tracked [`BUILD`](BUILD) file holds a single integer build number. The app version is calculated as:

```text
version = 0.5 + build / 100
```

Build 1 is `v0.51`, build 2 is `v0.52`, build 50 is `v1.00`, and so on. The current version is shown at the bottom of the sidebar, on the sign-in pages, in the page metadata and is appended to CSS/JS URLs for cache busting.

- `./scripts/publish.sh` — bump the build and publish the next version (default).
- `./scripts/publish.sh --no-bump` — republish without changing the version.
- `php scripts/version.php` — show the current build and version.
- `php scripts/version.php --bump` — bump the build without publishing.
- `php scripts/version.php --set=N` — set a specific manual build number.

The version helper is in [`app/version.php`](app/version.php). The build bump also updates the version line at the top of this README.

## Database

### Current workspace

This workspace's database has already been migrated from the original single-garage schema. The original sample records now belong to garage #1 (`PowerGarage`), and the two initial accounts in this README have been created. All original customers, vehicles, orders, items, payments and invoice settings are preserved.

### Fresh installation

```bash
mariadb -u deck -p0000 -e "CREATE DATABASE PowerGarage CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
mariadb -u deck -p0000 PowerGarage < database/schema.sql
```

`schema.sql` creates the multi-garage tables and seeds garage #1, the administrator and the manager. Optionally load the demonstration data:

```bash
mariadb -u deck -p0000 PowerGarage < database/sample_data.sql
```

### Importing the NES Auto Shop legacy bills

`database/import_nes_autoshop.php` imports the old `local_nesautoshop` database into a new garage and can re-import missing bills later:

```bash
NES_MANAGER_PASSWORD='choose-a-password' php database/import_nes_autoshop.php \
  --manager-email=manager@example.com --manager-name='Shop Manager'
```

It imports only bills whose `rec_owner` is `nes_auto_shop`, removes duplicate bill header rows by `bill_id`, imports active detail lines (deleted `D` lines are skipped), converts old mileage-note lines into the order's mileage, and creates customer/vehicle records from the old customer label and plate/code fields. Imported bills are archived as completed and fully paid; the original bill ID, status, totals and paid amounts are kept in the order's internal notes. Negative legacy totals are archived as zero because the new billing model has no negative invoice totals.

After the first import, the garage and manager already exist, so the initial command is intentionally refused. To restore deleted old bills, run the re-import mode against the existing garage (no manager password is needed):

```bash
# Re-import every source bill that is missing from the garage.
php database/import_nes_autoshop.php --reimport

# Or restore one bill by its PowerGarage order number or old bill ID.
php database/import_nes_autoshop.php --reimport --bill-no=NES-13097
php database/import_nes_autoshop.php --reimport --bill-id='<old bill id>'
```

Re-import finds the existing garage by name, reuses existing customers and vehicles (recreating any that were deleted), skips orders whose `NES-<runno>` number is already present, and restores the missing order, its line items and its archived payment. It is safe to run repeatedly. In the web app, delete the bill's payments first if the bill was archived as paid; a repair order with payments cannot be deleted.

### Upgrading an older single-garage installation

1. Back up the database.
2. Stop the web server.
3. Run the migration:

```bash
php database/migrate_v2.php
```

The migration preserves existing data, assigns it to garage #1, adds per-garage settings and order-number uniqueness, and creates the administrator and manager accounts. It is safe to run again; it skips objects that already exist and does not duplicate accounts.

### Tables

| Table | Purpose |
| --- | --- |
| `garages` | Garage name, contact details, email-verification state, expiry date |
| `users` | Administrators, managers, technicians and labor, with roles, password hashes and email-verification fields |
| `settings` | Per-garage invoice and business settings (`garage_id`, key, value) |
| `customers` | Customer name, mobile phone, email, address, notes, garage ID |
| `vehicles` | Car plate/province, make, model, year, colour, VIN, mileage, owner, garage ID |
| `orders` | Repair order header, service date, complaint, diagnosis, mechanic, status, discount, VAT, garage ID |
| `order_items` | Labour and part lines |
| `payments` | Partial and full payments against orders |
| `garage_bills` | Administrator-attached subscription bills and confirmed expiry dates |
| `email_log` | Outgoing verification emails, administrator notifications and their delivery status |

The schema uses `utf8mb4` for Thai names, plates and notes. Order numbers are unique per garage, so two garages can both have `PG-20261221-001` on the same day.

### Demonstration data and cleanup

The local database contains the original demonstrated workshop: 5 customers, 5 vehicles, 7 repair orders, 22 line items and 4 payments, all in garage #1. The administrator and manager accounts above are separate.

To remove all workshop records (customers, vehicles, orders, items, payments) from every garage while keeping garages, users, settings and bills:

```bash
mariadb -u deck -p0000 PowerGarage <<'SQL'
SET FOREIGN_KEY_CHECKS = 0;
TRUNCATE TABLE payments;
TRUNCATE TABLE order_items;
TRUNCATE TABLE orders;
TRUNCATE TABLE vehicles;
TRUNCATE TABLE customers;
SET FOREIGN_KEY_CHECKS = 1;
SQL
```

This does not remove registered garages or accounts. To remove those as well, drop and recreate the database and import `schema.sql` again.

### Backup and restore

```bash
mariadb-dump -u deck -p0000 PowerGarage > ~/powergarage-backup-$(date +%F).sql
mariadb -u deck -p0000 PowerGarage < ~/powergarage-backup-YYYY-MM-DD.sql
```

## Light and dark themes

Use the moon/sun button in the top bar (or **Account → Appearance**) to switch between light and dark. The selection is stored in a browser cookie and `localStorage`, so it follows you across the sign-in page, the garage workspace and the administrator console. If no choice has been stored yet, the app follows the operating system's light/dark preference. Technician and Labor accounts see the same theme control.

Invoices are deliberately excluded from the theme and always print on white A4, A5 or 80mm thermal paper.

## Printing A4, A5 and 80mm thermal bills

On a repair order page, the **Customer bill** panel has three buttons:

- **A4** — 210 × 297 mm
- **A5** — 148 × 210 mm
- **80mm** — 80mm thermal receipt roll

The 80mm layout is a narrow single-column receipt with compact type, a reduced item table and no forced CSS page size. It uses the paper selected in the printer driver, which avoids Firefox overriding an Xprinter roll paper size. The former B4 option and any old B4 default are mapped to the 80mm thermal layout.

The garage's default paper button is highlighted. The preview has a **Print / Save PDF** button. In the browser print dialog:

1. Select the matching paper size (A4, A5 or 80mm thermal roll).
2. For 80mm printing, select the **80mm roll** paper size in the printer driver and print dialog. Xprinter drivers commonly use **72 × 3276 mm** for 80mm rolls; do not use an A4-length 297 mm roll size.
3. In the printer driver, set the cutter to **cut at end of document**.
4. Use **Default** margins and **100%** (or Default) scale; do not use "Shrink to fit".
5. Enable **Background graphics** so the table header and colour accents print.
6. Print, or choose **Save as PDF**.

For Firefox: open **Print Preview**, select the 80mm thermal printer, choose the driver's **80mm roll** paper size (for Xprinter usually **72 × 3276 mm**), and set scale to **100%**. A blank receipt with only feed/cut usually means the driver is set to A4-length 297 mm or the wrong roll paper size.

The matching `@page` margins are included in the bill, with A4/A5 sizes as well; 80mm thermal printing uses the printer driver's roll paper size. Useful URLs:

- `/invoice.php?id=1&paper=A4`
- `/invoice.php?id=1&paper=A5`
- `/invoice.php?id=1&paper=THERMAL`
- `/invoice.php?id=1&paper=THERMAL&print=1` — opens the print dialog automatically

The default bill paper is set per garage in **Settings**. Print buttons are available to garage staff and managers; customers' bills remain scoped to the signed-in garage.

## Searching

The top search box and Search page search the signed-in garage only and group matches into **Customers**, **Vehicles** and **Repair orders**.

Examples:

- customer name — `Somchai`
- mobile with or without separators — `081-234-5678` or `0812345678`
- car plate with or without spaces — `1กก 1234` or `1กก1234`
- plate and province — `1กก1234Bangkok`
- order number — `PG-20261221-001`
- VIN — `MR053REH205123456`

## Grouping by day

**Repair orders** (`/orders.php`) is the daily record book:

- Records are grouped under their **service date**, newest day first.
- Each day header shows the date, number of orders, amount collected, billed total and outstanding amount.
- Orders can be filtered by status, date range and search text.
- **Today** and **Yesterday** are labelled.
- Clicking a day in the dashboard's last-seven-days chart opens that day's records.

## Configuration

`config.php` holds the database and mail settings outside `public/` and is protected by the deployment rules. Environment variables override the file. `config.php` is intentionally ignored by Git; start from [`config.example.php`](config.example.php) in a fresh clone.

### Database and server

| Variable | Purpose | Default |
| --- | --- | --- |
| `PG_DB_HOST` | MariaDB host | `localhost` |
| `PG_DB_PORT` | MariaDB port | `3306` |
| `PG_DB_NAME` | Database name | `PowerGarage` |
| `PG_DB_USER` | Database user | `deck` |
| `PG_DB_PASS` | Database password | `0000` |
| `PG_SERVER_HOST` | Host for the PHP server | `127.0.0.1` |
| `PG_PORT` | Port for the PHP server | `8090` |
| `PG_BASE_PATH` | URL path prefix when the app is mounted below the domain root | auto-detected, or empty at the root |
| `PG_APP_URL` | Public base URL used in emails; include the mount path, e.g. `https://powerplayx.com/PowerGarage` | derived from request and `PG_BASE_PATH` |
| `PG_TRIAL_DAYS` | Trial days after manager verification | `30` |

### Email

| Variable | Purpose | Default |
| --- | --- | --- |
| `PG_MAIL_DRIVER` | `log` or `smtp` | `log` |
| `PG_SMTP_HOST` | SMTP server hostname | empty |
| `PG_SMTP_PORT` | SMTP port | `587` |
| `PG_SMTP_ENCRYPTION` | `tls`, `ssl` or `none` | `tls` |
| `PG_SMTP_USERNAME` | SMTP username | empty |
| `PG_SMTP_PASSWORD` | SMTP password | empty |
| `PG_SMTP_VERIFY_PEER` | Verify SMTP TLS certificate | `true` |
| `PG_MAIL_FROM` | Sender email address | `no-reply@powergarage.local` |
| `PG_MAIL_FROM_NAME` | Sender display name | `PowerGarage` |
| `PG_ADMIN_EMAIL` | New-garage notification recipient override | empty (all administrators) |

The built-in SMTP client supports STARTTLS (`tls`), implicit TLS (`ssl`), plain connections (`none`) and AUTH LOGIN. If SMTP delivery fails, the app records the error in the administrator Email log and the affected account can request a new verification code.

## Security notes

- The built-in PHP server is bound to `127.0.0.1` and is intended for local preview. The published copy is served by Apache/PHP-FPM from the protected `/PowerGarage/` directory; keep HTTPS, access controls and rate limiting in place on the public host.
- The published Apache rules deny direct access to `app/`, `database/`, `storage/`, `public/` and deployment files. Uploaded bills, garage logos and invoice footer images are stored privately and served only through authorised handlers.
- Sessions use the dedicated cookie name `powergarage_session`, a mount-path-scoped path, and the `Secure` flag when HTTPS is detected.
- Default passwords are documented above. Change them after first sign-in.
- Managers self-register with email verification. Technicians and Labor are created by a manager. A manager cannot create another manager or an administrator.
- Administrator accounts can open any garage workspace with full access; garage accounts cannot open the administrator console. Protect administrator credentials carefully.
- Passwords are stored with PHP's `password_hash`; the default accounts should be changed immediately.
- All writes use prepared statements and CSRF tokens. Displayed values are escaped.
- All records, settings, users and bills are scoped by garage ID; bill downloads verify ownership.
- Uploaded bills, garage logos and invoice footer images are type-checked, size-limited, stored privately under `storage/` and served only through authorised handlers; direct access to `storage/` is denied. Logos and footer images must be JPG, PNG or WebP images up to 2 MB.
- Verification codes are stored hashed, expire after 30 minutes and allow 5 attempts.
- `.env`-style SMTP credentials should be supplied through environment variables, not committed to source control.
- This application does not include self-service password reset or a second administrator-creation UI. Managers can reset staff passwords from **Team**; users can change their own password on **Account**.

## File layout

```
PowerGarage/
├── app/
│   ├── bootstrap.php       Session, database, auth and mail bootstrapping
│   ├── db.php              Shared PDO connection
│   ├── helpers.php         Domain helpers, order totals, scoped searches
│   ├── i18n.php            English / Thai language layer and date localisation
│   ├── lang_th.php         Thai interface translation dictionary
│   ├── auth.php            Users, roles, guards, garage status
│   ├── mailer.php          SMTP/log mailer, bill upload storage
│   ├── logo.php            Garage logo storage, validation and URLs
│   ├── footer_image.php    Invoice footer image storage, validation and URLs
│   └── layout.php          Tenant, administrator and public auth layouts
├── public/
│   ├── assets/             Theme-aware CSS, invoice CSS, JS, icons
│   ├── index.php           Garage dashboard
│   ├── login.php           Sign-in
│   ├── register.php        Garage manager self-registration
│   ├── verify.php          Email verification and resend
│   ├── logout.php          Sign-out
│   ├── language.php        Switch interface language
│   ├── account.php         Profile and password
│   ├── orders.php          Day-grouped repair orders
│   ├── order_form.php      Create/edit repair order with line items
│   ├── order_view.php      Order detail, payments, status, work notes
│   ├── invoice.php         A4/A5/80mm thermal printable bill
│   ├── garage_logo.php     Authorised garage logo image handler
│   ├── garage_footer_image.php  Authorised invoice footer image handler
│   ├── customers.php       Customer list and search
│   ├── customer_form.php   Add/edit customer
│   ├── customer_view.php   Customer profile, vehicles and history
│   ├── vehicles.php        Vehicle list and search
│   ├── vehicle_form.php    Add/edit vehicle
│   ├── vehicle_view.php    Vehicle profile and history
│   ├── search.php          Global search within the garage
│   ├── settings.php        Garage business and invoice settings
│   ├── team.php            Technician and Labor accounts
│   ├── user_form.php       Add/edit team member
│   ├── billing.php         Manager subscription and bills
│   ├── expired.php         Staff access-paused page
│   ├── bill_download.php   Authorised subscription bill download
│   └── admin/
│       ├── index.php       All garages, summary and expiry
│       ├── garage.php      Garage detail, bill upload, history
│       ├── manager.php     Reset manager password / lower manager role
│       ├── emails.php      Administrator email log
│       └── workspace.php   Select a garage workspace for the administrator
├── deploy/
│   ├── powerplayx.htaccess  Apache rules for the published /PowerGarage/ path
│   └── powerplayx.user.ini   PHP-FPM upload and error-display limits
├── scripts/
│   ├── publish.sh          Publish the app to the powerplayx.com web tree
│   └── version.php         Show, bump or set the build number
├── database/
│   ├── schema.sql          Full multi-garage schema and initial accounts
│   ├── migrate_v2.php      Upgrade from single-garage v1
│   ├── import_nes_autoshop.php  Import the old NES Auto Shop bills
│   └── sample_data.sql     Optional demonstration records for garage #1
├── storage/
│   ├── bills/              Private uploaded subscription bills
│   ├── logos/              Private uploaded garage logos
│   └── footer_images/      Private uploaded invoice footer images
├── BUILD                   Current build number (version = 0.5 + build/100)
├── config.example.php      Safe configuration template (copy to local config.php)
├── run.sh                  Start the local PHP server
├── .gitignore
└── README.md
```

## Troubleshooting

- **"PowerGarage cannot reach MariaDB"** — check MariaDB, the database name and the credentials in `config.php`. Import `database/schema.sql` for a fresh database or run `database/migrate_v2.php` for a v1 database.
- **Cannot sign in as a newly registered manager** — the email must be verified. Use the code from the manager's inbox, or in local log mode retrieve it from the administrator Email log (`/admin/emails.php`).
- **Verification email did not arrive** — check the Administrator Email log for an SMTP error. If `PG_MAIL_DRIVER=log`, configure SMTP for real delivery. Request a new code if the old one expired.
- **Administrator did not receive the new-garage email** — in log mode it appears in the Email log. In SMTP mode, make sure the administrator's account email (or `PG_ADMIN_EMAIL`) is reachable and confirm SMTP delivery status.
- **A garage is locked** — its expiry date is in the past. Sign in as administrator, open the garage, and attach a bill with a future expiry date. The manager can download the attached bill from Billing.
- **Port already in use** — run with another port, e.g. `PG_PORT=8099 ./run.sh`, and open `http://127.0.0.1:8099`.
- **Garage details are missing from a bill** — fill in Settings and save. Bills are generated live from the garage's settings.
- **Bill prints without colours** — enable Background graphics in the print dialog.
- **Bill does not fit the paper** — select A4, A5 or 80mm thermal for the matching bill button, use 100% scale and no extra margins.
- **Uploading a bill fails** — use a PDF, JPG, PNG or WebP up to 5 MB. The storage folder must be writable by the web-server user; `run.sh` raises PHP's upload limits.
- **Large order archive** — repair-order, customer, vehicle, search and repair-history lists show 100 records per page, so the imported NES history no longer renders all orders at once. PHP still has 512 MB (`run.sh` and the published `.user.ini`) for imports and aggregate dashboard queries.
- **Uploading a logo fails** — use a JPG, PNG or WebP image up to 2 MB and no larger than 5000 × 5000 pixels. The storage folder must be writable by the web-server user.
