# Dynamic Form Builder & Form Management Portal

Core PHP (procedural) + MySQL (MySQLi prepared statements) + Bootstrap 5 + jQuery/AJAX.
No framework, no Composer. Upload the `form` folder and run the installer.

## 1. Installation (shared hosting)

1. Upload the whole `form` folder to your site, so it lives at `https://yoursite.com/form/`.
2. Create an empty MySQL database + user in your hosting panel (cPanel → MySQL Databases).
3. Make sure `form/uploads` and `form/logs` are writable (755 or 775).
4. Open `https://yoursite.com/form/install.php` and fill in the database and admin details.
5. **Delete `install.php`** after installing.
6. Log in at `https://yoursite.com/form/admin/`.

The installer creates all tables, the ticket pool **0001–0700**, the **Ticket Registration Form**
and the **General Registration Form**, and writes `config.local.php`.

*Manual alternative:* import `database.sql` in phpMyAdmin, copy `config.sample.php` to
`config.local.php` and fill it in, then log in with `admin` / `ChangeMe123!` and change the
password right away (Profile). The prebuilt forms are created on first visit to the login page.

**Requirements:** PHP 7.4+ (8.x recommended), MySQL 5.7+ / MariaDB 10.3+ (InnoDB), extensions
mysqli, mbstring, json, zip (Excel export), curl (Stripe / PayPal), Apache `mod_rewrite` for
pretty URLs (otherwise switch off *Pretty URLs* in Settings).

## 2. Public URLs

| Purpose        | URL                                               |
|----------------|---------------------------------------------------|
| Form page      | `/form/f/ticket-registration`                     |
| Short link     | `/form/ticket-registration`                       |
| Embed (iframe) | `/form/embed/ticket-registration`                 |
| Fallback       | `/form/public.php?slug=ticket-registration`       |

**WordPress:** *Form → Share* gives the iframe code (with auto-height script) and a one-line
JavaScript embed. Paste it into a *Custom HTML* block / Elementor *HTML* widget. No plugin needed.
QR codes download as PNG or SVG, or print, from the same page.

## 3. Using the builder

* **Form Builder → New form**, or open any form from **All Forms → Builder**.
* Drag a field type from the left (or click it) onto the canvas, click a field to configure it.
* **Two fields in one row:** set *Field width* to *Half (50%)*. 33% gives 3 per row, 25% gives 4.
  *Always start on a new row* forces a line break.
* **Field note** (Note & help text) appears directly below the field, in the note colour
  (red by default, like the reference design). Use the **Paragraph** field for rich text anywhere.
* **Repeater Group:** the number entered by the visitor (or the *Add* button) creates that many
  groups. Drag any field types into the repeater box. Configure min / max / default groups,
  group heading (`Ticket Detail {n}`), add/remove buttons, and where groups appear.
* **Ticket Number** field: options come from the shared ticket pool. Choose *hide* or *disable*
  registered tickets in **Form → Settings → Tickets**.
* **Settings & Design:** title, slug, submit text, success message (`{submission_id}`),
  redirect URL, open/close dates, max submissions, notifications, colours, radius, spacing,
  label position, font, logo, header/footer, custom CSS.

## 4. Payments (PayPal, Stripe, Direct Bank Transfer, Cheque)

1. **Settings → Payment gateways**
   * Stripe: secret key (`sk_live_…` / `sk_test_…`). Optional webhook: endpoint
     `https://yoursite.com/form/stripe-webhook.php`, event `checkout.session.completed`,
     paste the signing secret (`whsec_…`).
   * PayPal: REST *Client ID* + *Secret* (developer.paypal.com → Apps & Credentials),
     Sandbox or Live mode.
   * Bank transfer and cheque instructions (`{submission_id}`, `{amount}` placeholders).
2. **Form → Settings → Payment:** enable, choose currency, *price per ticket/member* and/or
   *fixed amount*, tick the methods to offer.

Total = fixed amount + price × number of repeater groups. It updates live on the form and is
always recalculated on the server. Card / PayPal visitors are sent to the secure Stripe / PayPal
page after submitting; the payment is verified server-to-server before it is marked **Paid**.
Bank / cheque entries stay **Pending** until you click *Mark paid* on the submission.
Unconfigured gateways are hidden from the form automatically.

## 5. Data views and exports

* **Parent Entries:** hierarchical; expand a parent to see its child records.
* **Child Entries:** every child row with parent name, email and phone.
* **Combined Data:** flat spreadsheet, one row per child with the parent info repeated
  (parents without children are included).
* Filters: form, ID, names (parent or child), email, phone, reference, age, ticket,
  relationship, date range, ticket count, status, payment status, global search, sorting, pagination.
* Export the **filtered** records as Excel (.xlsx), CSV, PDF or a printable view. Pick a form in
  the filter to export *all* of its custom fields as columns.

## 6. Folder structure

```
form/
├── index.php, install.php, public.php, submit.php, api.php, embed.js
├── payment-return.php, payment-retry.php, stripe-webhook.php
├── config.php, config.sample.php, config.local.php (created by installer)
├── database.sql, .htaccess
├── includes/   bootstrap, functions, schema, fields, render, processor, tickets,
│               payments, entries (query builder), xlsx, seed
├── admin/      dashboard, forms, builder, settings, share/QR, entries, view, edit,
│               export, tickets, settings, profile, ajax
├── assets/css  admin.css (teal admin), form.css (public form design)
├── assets/js   admin.js, builder.js (drag & drop), form.js (repeater/tickets/validation)
├── uploads/    file uploads (script execution disabled)
└── logs/       error logs (web access denied)
```

## 7. Database architecture

| Table | Purpose |
|---|---|
| `admins` | admin accounts (`password_hash`) |
| `settings` | site + gateway settings (key/value) |
| `forms` | forms, slug, status, JSON settings (design, availability, payment) |
| `form_fields` | field definitions; `parent_id` links repeater children; JSON `config` |
| `form_field_options` | dropdown / radio / checkbox options |
| `form_submissions` | parent records + indexed summary columns (name, email, phone, ticket, payment) |
| `form_submission_values` | every parent field value (dynamic, no hard-coded columns) |
| `child_submissions` | one row per repeater group, linked by `submission_id` |
| `child_submission_values` | every child field value |
| `ticket_numbers` | the ticket pool (VARCHAR, keeps leading zeros) + status |
| `ticket_assignments` | UNIQUE(`ticket_number`) – database-level duplicate guard |
| `payments` | payment attempts (method, amount, status, gateway reference) |
| `submission_logs` | audit trail |
| `rate_limits` | public submission + login throttling |

Submissions are saved in **one transaction**: ticket rows are locked with `SELECT … FOR UPDATE`,
then assigned; the UNIQUE key is the final guard, so two people can never get the same ticket.

## 8. Security

password_hash/password_verify · prepared statements everywhere · CSRF tokens (admin) ·
signed one-time tokens on public forms (work inside cross-site iframes) · honeypot ·
IP rate limiting · login lockout after 5 failures · full server-side validation (JS validation is
only a convenience) · HTML sanitiser for rich text · output escaping · upload type/size checks
and no script execution in `/uploads` · session hardening (HttpOnly, SameSite, idle timeout,
ID regeneration) · admin pages not frameable · CSV formula-injection protection.
