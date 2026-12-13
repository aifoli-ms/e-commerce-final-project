# Delish by Harness

Delish by Harness is an online store for Harness Goldys Enterprise. Customers can shop for honey, cereals, coconut oil, palm oil and brown sugar, choose a pack size, and place an order for delivery or pickup. Payments are handled through Paystack.

The store is built with PHP, MySQL, HTML, CSS and JavaScript. It does not require a framework, Composer or a frontend build step.

## What the store does

Customers can browse and filter products, use a guest cart or register an account, review their order total before payment, and track an order. Signed-in customers can view their order history and update their account details. Reviews are tied to eligible paid purchases and require approval before they appear on the storefront.

The admin area covers products, categories, pack sizes, prices, stock, orders, payments, customers, reviews, sales reports and delivery settings. Administrators can upload product images, record stock adjustments and manage pickup instructions.

## Requirements

- 64-bit PHP 8.2 or later, with PDO MySQL and OpenSSL.
- MySQL 8.0.16 or later. MariaDB is not supported by the database connection code.
- Apache 2.4 with `mod_rewrite`, or PHP’s built-in server for local use.
- Outbound HTTPS access to Paystack, with `allow_url_fopen` enabled and valid CA certificates.
- Writable PHP session storage. Image uploads also need write access to `public/assets/images/`.

## Project layout

```text
app/
  Actions/         Form input, validation, sessions, redirects and page responses
  Controllers/     Business operations and calls to models
  Core/            Sessions, database access and shared utilities
  Models/          Database queries
  Services/        Payment gateway, signing, uploads and other supporting helpers
  Views/           Storefront and admin templates
config/app.php     Application settings
public/index.php   Home page entry point
public/actions/    Direct form and page action scripts
public/assets/     Images, CSS and JavaScript
project-support/   Configuration example, baseline SQL and local router
db_cred.php        Private configuration; excluded from version control
```

## Request flow

The application follows the semester lab structure:

```text
View/form -> public/actions/*_action.php -> app/Actions/*Actions.php
          -> app/Controllers/*Controller.php -> app/Models/
```

Forms submit directly to action scripts. Each script declares its allowed HTTP methods,
then uses an action handler for input checks, session handling, redirects and page rendering.
Controllers contain business operations or delegate to models. They do not read request
variables, manage sessions, or render pages. Models keep the existing database queries.
Supporting services handle tasks such as Paystack communication and signing review tokens.

`public/index.php` only loads the home action. There is no central production PHP router.
The Apache aliases keep existing links, product addresses, Paystack callbacks and webhook
URLs working. The local development router mirrors those aliases for PHP's built-in server.
Deploy the updated `.htaccess` together with the action scripts and application files.

## Running locally

Run the following commands from the project root.

### Manual configuration

If `db_cred.php` does not already exist, copy the configuration example (preserve any existing private configuration):

```sh
cp project-support/db_cred.example.php db_cred.php
```

Edit `db_cred.php` with your database details. Set `APP_ENV` to `local` and `APP_URL` to `http://localhost:8080`. Set `LOCAL_REVIEW_PREVIEWS` to `0` unless you specifically need local preview reviews.

The database settings in this file are `DATABASE`, `SERVER`, `USERNAME`, `PASSWD` and `DB_PORT`. Environment variables take precedence; their equivalents are `DB_DATABASE`, `DB_HOST`, `DB_USERNAME`, `DB_PASSWORD` and `DB_PORT`. Other settings use the same names in either place. Bootstrap requires `db_cred.php` even when environment variables supply all values. It does not automatically load a `.env` file.

### Database

`project-support/schema.sql` defines the current application's 22 tables, including saved addresses, delivery locations, inventory holds and movements, checkout/cart allocations, storefront content, local review fixtures, shared rate-limit buckets and admin audit logs. It also retains the legacy email-log table. No products, delivery zones, users or preview reviews are seeded.

Create an empty MySQL database, then import the schema using your database account:

```sh
mysql -h 127.0.0.1 -P 3306 -u YOUR_USERNAME -p YOUR_DATABASE < project-support/schema.sql
```

This is a fresh-install schema, not an upgrade migration. For an existing database, back it up and prepare a separate migration; do not re-import this file over existing tables. Populate catalogue and delivery settings before testing checkout. Numbered delivery zones use unique numbers from 1 to 10; locations belong to those zones. The schema does not seed the deployment's zone names, fees or locations.

There are no default login credentials. The administrator provisioning service is in `app/Services/AdminProvisioner.php`, but this checkout does not include a provisioning command or setup page. Public registration creates customer accounts only.

### Start the server

Once the database and configuration are ready:

```sh
php -S 127.0.0.1:8080 -t public project-support/local-router.php
```

Open `http://localhost:8080`. The admin sign-in page is at `/admin/login`.

## Payments

Configure these settings in private server configuration:

| Setting | Purpose |
| --- | --- |
| `APP_URL` | Full storefront URL, including the subfolder when applicable |
| `PAYSTACK_MODE` | `test` or `live` |
| `PAYSTACK_SECRET_KEY` | Secret key matching the selected mode |
| `PAYSTACK_CHANNELS` | `mobile_money,card` enables both Mobile Money and cards (the example configuration uses both) |
| `STOCK_RESERVATION_MINUTES` | Payment stock hold duration, 5–120 minutes; defaults to 30 |
| `PAYSTACK_WEBHOOK_SECRET` | Optional `whsec_…` key; enables timestamped signature verification instead of the default secret-key HMAC |

Only enable channels supported by the merchant account. Live mode requires `APP_ENV=production`. Use HTTPS for the storefront and keep secret keys out of public files.

Paystack returns the customer to `APP_URL/payments/callback`. Configure `APP_URL/payments/webhook` as the webhook URL in the Paystack dashboard. Both paths must include any deployment subfolder.

An order starts as pending. Starting payment reserves stock; a verified, accepted payment marks the order paid, deducts stock and removes the purchased quantities from the cart. Returning from the payment page alone does not prove that payment succeeded.

The code also supports explicit HTTP options for the school host: `PAYSTACK_ALLOW_HTTP_TEST` for local/test environments and `PAYSTACK_ALLOW_HTTP_LIVE` for live mode. Both default to `0` in the example. Paystack API calls and hosted payment URLs still use HTTPS; these options do not encrypt the connection to the storefront.

## Other configuration

- `REVIEW_SIGNING_KEY`: 64 hexadecimal characters for signing guest purchase-review codes, which expire after seven days.
- `LOCAL_REVIEW_PREVIEWS`: enables preview reviews only when set to `1` with `APP_ENV=local`; the example enables it, so set it to `0` for normal local data.
- `PICKUP_DETAILS`: fallback pickup instructions read by the application configuration.

## Store administration

Sign in at `/admin/login` with an existing administrator account.

- **Products and categories:** manage descriptions, images and availability. Each pack size has its own SKU, price and stock balance.
- **Inventory:** review physical, reserved and available quantities, record adjustments and check movement history.
- **Orders and payments:** search references, inspect payment verification and follow the permitted fulfilment steps.
- **Reviews:** approve or reject reviews from eligible purchases.
- **Sales reports:** filter by date and compare verified transactions with sales totals.
- **Delivery and business settings:** manage location-to-zone assignments, delivery fees and pickup instructions.

Product images can be JPEG, PNG or WebP, up to 5 MB and 6000 pixels on each side. Existing images can also be selected by their `/assets/images/` path.

Order items retain the product details and prices recorded at checkout. Later catalogue or delivery-fee changes do not rewrite past orders. Disable unavailable products or sizes to preserve their history.

## Deployment

Point the web server’s document root at `public/`. Keep `db_cred.php`, application code and logs outside the public web root.

On the school shared host, retain the supplied `.htaccess` files at both the project root and inside `public/`. The root rules block requests outside `public/`; the public rules serve action scripts directly and map older URLs to their corresponding scripts. Include hidden files when uploading through FileZilla. Set `APP_URL` to the full deployed public URL.

Use the existing private server configuration when uploading code changes. Back up the database before schema changes, and give the application database account only the permissions it needs. Temporary setup scripts are not included in this checkout.

After deployment, check the storefront, product images, customer sign-in, cart, checkout and admin sign-in. Confirm the Paystack callback and webhook URLs for that host. Application errors are recorded in PHP's configured server error log.

## Checks

To check PHP syntax:

```sh
find app config public project-support -name '*.php' -exec php -l {} \;
```

The syntax command checks parsing only. To verify schema import and core database constraints in a disposable MySQL 8.0.40 Docker container:

```sh
python3 project-support/tests/schema.py
```

This check requires Docker and the `mysql:8.0.40` image (Docker downloads it if absent). It imports all tables, checks application SQL table coverage, exercises representative writes, and verifies checkout uniqueness, accepted-payment uniqueness, totals and cart-lot deletion behavior. It removes its own container and anonymous volumes afterward, exposes no host ports, and does not use your private database configuration. It does not test the full HTTP application or contact Paystack. There is no application Docker Compose setup or package-manager script.

With a compatible test database and configuration, use browser checks for the main flows. Payment testing also requires matching Paystack test credentials and callback/webhook configuration.

Browser checks should cover product selection, cart quantities, delivery and pickup totals, order history, admin search and filters, and sign-out. Confirm that visiting a protected admin page after signing out returns to the sign-in page.
