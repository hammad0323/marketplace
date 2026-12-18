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

The installer creates all tables, the ticket pool **0001–0700**, four ready forms (**Ticket
Registration**, **General Registration**, **Donation**, **Pledge**) and writes `config.local.php`.

### Updating an existing installation
Upload the new files over the old ones, **but keep your `config.local.php`** (it is not in the zip).
Database changes are applied automatically on the next page load (tracked in `settings.db_version`);
your forms, submissions and tickets are kept. Do not run `install.php` again.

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
* **Ticket Number** field: pick its **ticket pool** in the field settings. Create pools (name,
  optional prefix like `VIP-`, digits, range) in **Ticket Management → New ticket pool**, e.g.
  0001–0700 for one event and 0001–0200 for another. Numbers are unique inside a pool.
  Choose *hide* or *disable* registered tickets in **Form → Settings → Tickets**.
* **Payment Method** field: place the payment selector anywhere (dropdown or cards).
* **Settings & Design:** title, slug, submit text, success message (`{submission_id}`),
  redirect URL, open/close dates, max submissions, notifications, colours, radius, spacing,
  label position, font, logo, header/footer, custom CSS, **field height, row and column spacing,
  label / heading size, heading colour, submit button height / width / font size / radius /
  alignment / uppercase, and the "add members" button size**.

## 4. Payments (PayPal, Stripe, Direct Bank Transfer, Cheque)

1. **Settings → Payment gateways**
   * Stripe: secret key (`sk_live_…` / `sk_test_…`). Optional webhook: endpoint
     `https://yoursite.com/form/stripe-webhook.php`, event `checkout.session.completed`,
     paste the signing secret (`whsec_…`).
   * PayPal: REST *Client ID* + *Secret* (developer.paypal.com → Apps & Credentials),
     Sandbox or Live mode.
   * Moneris (Canada): Store ID, API Token and Checkout ID from the Moneris Merchant Resource
     Center (Admin → Store Settings, and Admin → Moneris Checkout Config → create a profile with
     transaction type *Purchase* and order processing *Process transaction*). Choose Testing (QA)
     or Live. Visitors pay on the secure Moneris Checkout form (`moneris-pay.php`); the receipt is
     verified with Moneris server-to-server before the entry is marked **Paid**.
   * Bank transfer and cheque instructions (`{submission_id}`, `{amount}` placeholders).
2. **Form → Settings → Payment:**
   * **Amount:** either *price per ticket/member* (× number of repeater groups) or *amount entered
     in a field* (e.g. Contribution Amount), plus an optional fixed amount and minimum.
   * **Payment options:** add as many as you like. For each: the label the visitor sees, what
     happens after submit (**Stripe card checkout**, **Moneris card checkout**, **PayPal checkout**, **show a message**, or
     **redirect to a URL**), a hint shown under the selector, and the message / URL.
     Placeholders: `{submission_id}` `{amount}` `{name}` `{email}` `{phone}` `{method}`.
3. Add a **Payment Method** field in the builder to place the selector (otherwise a payment
   section appears above the submit button).

The total updates live and is always recalculated on the server. Stripe / PayPal payments are
verified server-to-server before they are marked **Paid**; message and redirect options stay
**Pending** until you click *Mark paid* on the submission. Card / PayPal options are hidden until
their keys are configured.

### Confirmation screen after submit
Form → Settings → General → **Confirmation screen**: the success message is shown first, then the
**description of the chosen payment method** (Payment tab → each option's *Description after
submit*), then the **closing text** (e.g. *Jazakum Allahu Khayran!*), then a button:
**Proceed to Payment** for card / PayPal / Moneris / redirect options (optionally opened
automatically), otherwise **Return to Homepage** (address and texts are configurable).
The Donation and Pledge forms ship with the Al Kitab Academy texts.

## 4b. Tabbed forms (toggle between forms)
**Tabbed Forms** in the admin: create a group, click **Add Tab** for each tab, give it a title and
choose a form. Each tab shows its form in its own iframe (its iframe code is shown next to it).
Reorder or remove tabs, style the toggle bar, then copy the group's link
(`/form/t/{slug}`) or iframe code (`/form/tabs-embed/{slug}` + `embed.js`) into WordPress.
A "Donation & Pledge" group is created automatically.

## 5. Data views and exports

* **Parent Entries:** hierarchical; expand a parent to see its child records.
* **Child Entries:** every child row with parent name, email and phone.
* **Combined Data:** flat spreadsheet, one row per child with the parent info repeated
  (parents without children are included).
* Filters: form, ID, names (parent or child), email, phone, reference, age, ticket,
  relationship, date range, ticket count, status, payment status, global search, sorting, pagination.
* **Choose columns:** pick and reorder the columns of each view. With a form selected in the
  filter, every field of that form is available as a column. Your choice is remembered per view
  and form, and the **downloads use exactly the columns you see**.
* Export the **filtered** records as Excel (.xlsx), CSV, PDF or a printable view.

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
| `ticket_pools` | ticket ranges (name, prefix, digits) |
| `ticket_numbers` | ticket numbers per pool (VARCHAR, keeps leading zeros) + status |
| `ticket_assignments` | UNIQUE(`pool_id`, `ticket_number`) – database-level duplicate guard |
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
