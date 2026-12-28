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
  weight and size, barcodes per unit (an internal `29…` EAN-13 when there is no factory barcode), up to 16 photos
  (resized in the browser), archive/restore and duplicate. Scanning a barcode into the search box opens the
  product. Costs are only shown with the `products.costs` permission.
- A product is simple or variable (options such as Size or Colour); all three shops show the variants as options of one
  product. New stock items need a supplier, picked from the list or added by name in the product form. The supplier shows
  only to staff with `suppliers.view`, and is used for reorder suggestions until the item has been ordered.
  Each variant has its own price and can have its own photo, picked from the product's photos or uploaded in its row ("Use for every
  Oak" copies it to the other sizes). The shops change the photo and price with the chosen option.
- Suppliers per company (local with ABN, or overseas with country and currency; payment terms) and customers
  shared by the group: one record per person or business, with a profile (code, status, notes) and delivery
  addresses per company. The form warns when the email, phone or ABN already exists and offers to add that
  customer to the current company.
- Stock: shared locations (warehouse, store, showroom) with bins, stock per company × location × SKU and per
  batch/expiry, an append-only movement ledger, moving average cost, first-expiry-first-out for batches, and no
  negative stock. Transfers (draft → in transit → received, shortfalls recorded), adjustments with reasons and an
  approval limit, blind stock counts with review and approval (including opening stock), stock card per SKU,
  minimum per location, expiry list (30/60/90 days). Like the rest of the back office, stock and
  purchasing screens only show the company selected at the top of the menu; a document of another company is "not found".
  Gap-free document numbers such as `FOOD-TR-2026-00001` (prefix per company in Settings). Camera barcode scanning
  on stock screens, product search and product barcodes (needs https).
- Purchasing: purchase orders in any currency (rate per 1 AUD), approval limit on the AUD total incl. GST, PDF
  and email to the supplier (needs `MAIL_*`), revisions after approval, partial receiving by barcode with batch and
  expiry, delivery note photo, import costs (freight, duty, broker…) spread by value, quantity, weight or volume into
  average cost, supplier returns, last price and supplier code per item, and reorder suggestions from minimum stock.
- Labels: PDF labels for A4 sticker sheets or label printers (shelf labels with unit price, price tags, item and
  carton stickers with batch and expiry, bin labels), templates per company, "start at label N", a reprint list
  when selling prices change, and a print offer after receiving goods.
- Import: products (variants, units, barcodes, categories, brands, supplier), suppliers and customers from an .xlsx or .csv
  template, with a preview of every problem per row and all-or-nothing saving.
- Daily low-stock and weekly expiry summaries in the notification bell.
- Add to cart from every product card in the three web stores. Products with a colour or size ask for it in a small sheet
  first; ANA Food adds one carton and asks guests to sign in.
- Guest checkout in ANA Furniture and ANA Shop: name, email and phone are enough to order. ANA Food still needs an account. Each guest is a customer
  marked "Guest" and is never matched to an existing customer by email, so nobody gets someone else's prices or orders. Right after ordering a guest can
  choose a password, and the order moves into the new account. Guests earn no points and can't pay on account. Behind a proxy, set `TRUSTED_PROXIES`:
  the limit on guest orders counts per IP address.
- Several delivery addresses in one web order (ANA Food, ANA Furniture and ANA Shop): everything goes to one address, and
  the customer moves items, or part of a quantity, to other recipients (name, phone, email, address). Every address pays its own delivery fee (free delivery
  is judged per address) and gets its own delivery note and invoice. Quantity prices still go by the whole order.
- Delivery is by your own team, or pick-up for free. Settings → Web store → Delivery and pick-up: the fee (GST included) and what
  makes a delivery free: distance, cartons (items in the retail shops) or amount; any one of them, or all. Distance is a straight
  line between suburbs, from `resources/data/au-postcodes.txt` (no map service). It starts at the suburb and postcode set there,
  or the company's address; without either, the distance rule does nothing.
- Points (Settings → Web store → Points): customers get them for registering and use them as a discount on goods at checkout, never
  for cash and not on delivery. You set the points per $1, the welcome points, the fewest to use and the most they take off.
  They come back when an order is cancelled. Customers → customer → Points shows the history and lets staff give or take points.
  Customers see their balance and history under My Account → My points.
  Purchases earn points too when "Points per $1 of goods" is above 0. They arrive once the invoice is paid in full, at the rate of the
  day it was made, and a credit note takes its share back.
- **Referrals** (Settings → Web store → Referrals, off in every shop until you turn them on): every registered customer has a code under
  My Account → Refer friends, which friends type in when they sign up. When someone who joined with it buys, the referrer gets points once the invoice is paid in full, for every
  purchase, online, by phone or at the till. Set points per $1 for up to 5 levels: level 2 is the person who referred the referrer, and so on.
  Joining is free and signing people up earns nothing. Returned goods take the points back. Rates and referrers are fixed on the invoice when it
  is raised, and points round down per invoice. Customers → Referrals lists who brings in the most; the customer page shows their network and
  lets staff change the referrer. Referral rewards and multi-level plans are regulated in Australia: get legal advice before turning this on.
  To try it: `php artisan demo:referrals you@example.com` puts five demo friends under your web store account and lets them buy (local only; it turns
  referrals on in that shop).
- **Card and online payments** (Settings → Card & online payments, separately for each company, nothing is offered until it is set up):
  - *Square* for Visa, Mastercard, Apple Pay and Google Pay: online on Square's payment page, at the counter as **Scan to pay** (a QR code the
    customer scans with their phone) or on a paired Square Terminal. Needs the access token of an application in the Square Developer Console.
  - *PayPal*: customers pay on paypal.com. Needs the client ID and secret of a REST app.
  - *Wise*: customers get your Wise payment link with the order number as reference. Wise has no public API for this, so staff record the payment.

  Card numbers never reach this app, and keys are stored encrypted with `APP_KEY`. An order counts as paid only after Square or PayPal says so:
  when the customer returns, and every minute by `payments:sync` (needs the scheduler). Goods wait until then; an unpaid order keeps its stock
  reserved until staff cancel it. Refunds of Square and PayPal payments go back through them. Money that came in without a sale (say, for a
  cancelled order) is listed on Sales → Payments with "Send back". Start in **Test** mode with sandbox keys; test mode is not offered when
  `APP_ENV=production`.
- **Refunds** (Settings → Web store → Refunds, on with 14 days by default): customers ask on their order page with a reason (or their own
  words under "Other"), the items and up to 3 photos of 5 MB; staff approve, decline or pay under Sales → Refunds, and can enter one from any invoiced order (phone, POS, guests). The "Refundable"
  switch on a product, the days and the conditions are about changing one's mind and are fixed on the order the day it is sold. Damaged, wrong or
  not-as-described goods can always be claimed, as Australian consumer law requires. Paying a refund issues credit notes, records the money out as
  a negative payment (or keeps it as credit), can put the goods back in stock and settles points. Square and PayPal payments go back by themselves; for other ways to pay, pay the customer yourself.
- Promotions (Settings → Promotions): buy some and get some free or cheaper, a percentage off, or a fixed price for a number (3 for $10),
  for chosen products, categories or everything, with dates and a limit per order. They apply by themselves in the three web stores, on sales
  orders and at the counter. An item gets one promotion, the best for the customer, and a promo code then skips it. Customers put the free
  item in the cart too. A promotion may sell below cost: that needs no approval. Orders keep the promotions they were placed with.
- Customer tiers (ANA Food, Settings → Price levels): new customers start on a chosen price level and move up by themselves at a number of paid orders,
  or an amount paid. An order counts once its invoice is paid in full. Customers never move down by themselves; staff can put a customer on any level
  and lock it (customer → Prices & credit). Saving the settings changes nobody's prices: "Move them up" does that for customers who already qualify.
  Customers get an email when they reach a higher level (Settings → Emails → Moved up a tier); going down or getting the starting level sends nothing.
- Promotions, points, delivery rules and emails work the same in ANA Food, ANA Furniture and ANA Shop, each with its own settings (choose the company at
  the top of the menu). An update starts ANA Furniture and ANA Shop with ANA Food's points and free delivery distance where nothing was set. The
  delivery fee itself is never filled in: while it is empty, delivery is free.
- Minimum and maximum stock (Stock → Min & max), per item and location, or for all items without limits at once. Staff get one email when an item runs
  out, drops below its minimum or goes over its maximum, and no second one until it gets worse or recovers. Reorder suggestions fill up to the maximum.
- Emails in the classic WooCommerce layout, per company in Settings → Emails (switch each one off, preview it, send yourself an example): order
  received, invoice with PDF when goods are sent, payment reminders, new products, and stock warnings to staff. New products go out once a day
  to customers who agreed to news, with an unsubscribe link. Web store accounts from before this was added count as agreed; new ones tick a box.
  Invoices from before it was added are never chased by themselves. Needs `MAIL_*`, the right `APP_URL` for the links, and the scheduler running.
- Checkout offers the last five addresses of the customer's earlier orders ("Used before"), also when they weren't saved. The account's own default
  address is chosen for the whole cart; customers change it under Account > Addresses. A friend's address never becomes the default by itself.
- Sales orders (B2B): customer, delivery address and date, items scanned or searched, prices/GST/credit worked out on
  the server, stock held for open orders, approval when over the credit limit, on hold or priced below cost, and a
  confirmation PDF. Roles Sales, Finance and Cashier are included.
- Order progress: Received → Preparing → Packing (or Cooking) → Ready to send → On the way → Delivered, with an animated picture per
  step, on the order's own page: in the admin panel and in all three shops (My Account → Orders → the order). Lists only name the step.
  The packing and preparing pictures show the ordered goods. They move even where the device asks for less motion; a pause button
  shows for keyboard users only. Pick-up ends with Ready to collect → Collected.
  Staff press Start packing and Mark as ready; Dispatch and Mark as delivered do the rest. Settings → Web store picks Packing or
  Cooking per company. The customer's page checks for news every 20 seconds while it is open. Till sales have no steps.
- Prices & credit (B2B): price levels (3 to start, up to 10) with a % off and fixed or % prices per item and unit,
  special prices per customer with an end date, payment terms (days, end of month, COD) with a default, and a credit
  limit plus over-limit rule (warn, needs approval, not allowed) per company and per customer.
- Web store for ANA Foods at `/ana-food` (React, `resources/storefront`): catalogue for guests, prices for approved
  trade customers, quantity prices, promo codes, delivery fee or pick-up, checkout to a sales order, order history
  with invoice PDFs, password reset, wishlist. Staff signed in to the admin panel get a cashier screen at
  `/ana-food#pos`. Settings → Web store holds the delivery fee, cashier discount limit; Settings → Promotions the promo codes.
- Users: add to one or more companies, change role, deactivate, reset password.
- Roles & permissions per company: a built-in **Administrator** role (locked, every permission), **Purchasing** and **Warehouse** starter roles, and custom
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

3. Run `php artisan storage:link` once, so the web server sends product photos itself. Without it they still show, only slower.
   Optional: `php artisan db:seed --class=AnaFoodsCatalogSeeder` adds the ANA Foods web store catalogue (8 products
   with pack and carton prices and a photo gallery), then `php artisan stock:opening --company=FOOD --cartons=20`. Running it
   again keeps prices and texts, but switches those products on in the store and replaces their photos.
   ANA Food customers pay now (0 days), before delivery (goods can't be dispatched until the payment is recorded on the
   order) or on account with the term staff gave them. Choose which are offered, and enter the bank details customers see, in
   Settings → Payment terms; a customer's own term is in Customers → customer → Prices & credit.
   The default is 0 days, so a customer gets credit only after staff give them a term.
   Optional: `php artisan db:seed --class=AnaFurnitureCatalogSeeder` adds the ANA Furniture demo range (62 products
   across Sofa, Chair, Table, Bed, Storage and Lighting, with up to three real photos each for the gallery, a dozen of them on sale for 30 days; running it again refreshes the photos), four published guides for the shop's Articles section and three
   hidden sample testimonials; then `php artisan stock:opening --company=FURN --cartons=10`. Articles and testimonials are
   managed in Settings → Web content (shoppers review a product from its page or the home page; reviews wait for staff, then show on that product and on the home page, marked "Verified buyer" if they ordered it); products on sale in Settings → Promotions.
   Only publish testimonials in a real customer's words, with their permission.
   The slideshow behind each page title (About, Shop, Cart…) is set there too, per company and per page; pages without their
   own pictures show the standard ones ([sources](docs/page-title-pictures.md)).
   Optional: `php artisan db:seed --class=AnaShopCatalogSeeder` adds the ANA Shop demo range for `/ana-shop` (105
   everyday packaged goods across Rice & Staples, Noodles & Pasta, Sauces & Spices, Snacks & Biscuits, Drinks, Personal Care,
   Laundry & Cleaning and Household, with net content for unit prices, origin, ingredients and allergens, real photos, a dozen
   on sale, basic foods GST-free). It hides the fresh food an earlier version added, keeping its stock and orders. It also adds
   four guides and three hidden sample testimonials; then `php artisan stock:opening --company=SHOP --cartons=20`.
   Prices, origins and ingredients are examples: check them against your own labels before selling.
   Articles: `php artisan db:seed --class=StoreArticleSeeder` adds four guides to "From our journal" in each of the three
   shops, every one with a [photo of its own](database/seeders/journal/README.md); the catalogue seeders above run it too.
   Running it again keeps the text, date and visibility of those guides but puts their covers back, so rename a guide
   before giving it your own cover. Articles staff wrote aren't touched.
   Testimonials: copy `database/seeders/data/testimonials.example.json` to `testimonials.json` (not committed), fill in
   real customer reviews (their own words, with permission) and run `php artisan db:seed --class=StoreTestimonialSeeder`:
   they are published on the shops' home pages, and running again updates them instead of adding duplicates. Without
   that file, and only when `APP_ENV=local`, it publishes three reviews named "Demo review" per shop so you can preview
   the layout; the import removes them.
   Optional: `php artisan stock:opening` adds 100 cartons of every stock item that has no stock at `WH` (one posted
   "Opening stock" adjustment; `--company=all`, `--cartons=`, `--location=`, `--dry-run`). Items without a cost get
   60% of the price as cost (`--cost-ratio=`), and expiry-tracked items an `OPEN-` batch expiring in 18 months.
   Optional, local only: `php artisan db:seed --class=OrderProgressSeeder` adds one demo order at every step of the order
   progress for all three shops (received, preparing, packing, ready to send, on the way, delivered, ready to collect, collected)
   and prints a demo customer login per shop, to see the steps and animations under My Account and in the admin panel. It needs
   stock (see above). `php artisan demo:orders you@example.com` puts them in your own web store account instead (its password stays
   the same). The orders take real stock and raise paid invoices. Running it again refills the steps that have no order.
4. Open `APP_URL/admin-panel` and sign in as the administrator. Clear `SEED_ADMIN_PASSWORD` again after seeding.
5. Emails, stock warnings and payment reminders need `MAIL_*` in `.env` and the scheduler, in a second terminal:

   ```bash
   php artisan schedule:work
   ```

   `php artisan crm:mail-test you@example.com` checks the mail settings.

## Tests

```bash
php artisan test
```

Tests use in-memory SQLite (see `phpunit.xml`).

## Deployment

See `docs/DEPLOY.md`.
