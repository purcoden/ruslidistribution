# Rusli Distributions

Internal system for **Rusli Distributions Pty Ltd** (Imports / Exports) and its three businesses:
ANA Shop, ANA Food and ANA Furniture.

Stack: Laravel 13, Blade, Alpine.js, Tailwind CSS 4, MySQL. PHP 8.3 or 8.4.

## What's included

- Public landing page at `/` introducing the three businesses. The staff back office lives under `/admin-panel`
  (sign in at `/admin-panel/login`); old addresses such as `/login` and `/dashboard` redirect there.
- Sign in, forgot password, mandatory change of temporary passwords.
- Account security: two-factor authentication (authenticator app + single-use recovery codes), list of
  signed-in devices with "sign out other devices", sign-in limits per account and per IP address, and a hard
  maximum sign-in age (`SESSION_MAX_HOURS`). Administrators can reset a user's two-factor if they lose their phone.
- iOS-style alerts for every action (loading, success, failure, confirm). Available in scripts as
  `showLoadingIos()`, `hideLoadingIos()`, `showSuccessIos()`, `showErrorIos()`, `confirmIos()` and `IosAlert.run()`.
- Companies: company switcher and user access per company. No branches.
- Settings per company: business details (trading and legal name, ABN with check-digit validation, address,
  phone, email), GST (registered or not, prices including or excluding GST) and tax codes (GST 10% and
  GST-free to start; codes are deactivated, never deleted).
- Products per company: categories (two levels), brands, units with pack sizes (Carton = 24 Pcs), variants
  generated from options (Size, Colour…), one SKU each with price, starting cost, content (for unit pricing),
  weight and size, barcodes per unit (an internal `29…` EAN-13 when there is no factory barcode), up to 8 photos
  (resized in the browser), archive/restore and duplicate. Scanning a barcode into the search box opens the
  product. Costs are only shown with the `products.costs` permission.
- Suppliers per company (local with ABN, or overseas with country and currency; payment terms) and customers
  shared by the group: one record per person or business, with a profile (code, status, notes) and delivery
  addresses per company. The form warns when the email, phone or ABN already exists and offers to add that
  customer to the current company.
- Users: add to one or more companies, change role, deactivate, reset password.
- Roles & permissions per company: a built-in **Administrator** role (locked, every permission) and custom
  roles with a permission matrix, plus extra per-user permissions.
- Activity log: every action with user, email, IP address, device and a plain-English description;
  filter, search and CSV export. Anything a controller doesn't log itself (rejected or forbidden requests)
  is caught by the `RecordActivity` middleware.
- Notifications: bell in the header with unread count, plus a notifications page. Administrators hear about
  changes to users, roles and the company; users hear about their own role changes, password changes,
  sign-ins from a new IP and blocked sign-in attempts.
- Dashboard, PWA for staff (installable to the home screen, scope `/admin-panel/`), security headers and
  Content-Security-Policy. Back-office pages send `X-Robots-Tag: noindex`.

Group identity (name, tagline, logo) lives in `config/group.php`. Modules and permissions live in `config/rbac.php`;
to add a module, add it to `modules` and run `php artisan db:seed --class=RolePermissionSeeder`.

All interface text is in Australian English (`APP_LOCALE=en_AU`).

## Running locally (Laragon)

1. Copy `.env.example` to `.env`, fill in `DB_*`, then set the initial administrator account:
   `SEED_ADMIN_EMAIL` and `SEED_ADMIN_PASSWORD`. Never commit the password.
2. Install dependencies and build the database from scratch:

   ```bash
   composer install
   npm install
   npm run build
   php artisan key:generate
   php artisan migrate:fresh --seed
   ```

3. Run `php artisan storage:link` once, so product photos show.
4. Open `APP_URL/admin-panel` and sign in as the administrator. Clear `SEED_ADMIN_PASSWORD` again after seeding.

## Tests

```bash
php artisan test
```

Tests use in-memory SQLite (see `phpunit.xml`).

## Deployment

See `docs/DEPLOY.md`.
