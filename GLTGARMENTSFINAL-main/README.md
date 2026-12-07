# G.L.T. Garments Demo

## How to Open in VS Code

1. Extract this ZIP file into a folder on your computer.
2. Open **Visual Studio Code**.
3. Go to **File > Open Folder...** and select the extracted folder.
4. To view the website live:
   - Make sure you have the **Live Server** extension installed in VS Code.
   - Right-click on `index.html` and select **Open with Live Server**.

## Order, Deposit, and Pickup Workflow

- Checkout offers **Face-to-Face / In-Shop Payment** and calculates the grand total, 50% deposit, and balance due at pickup. Enter approved custom add-ons in the add-ons field.
- A submitted order waits for in-person deposit verification. Admin test login: **admin123 / 123**; client test login: **user123 / 123**.
- In the Admin Dashboard, confirm the deposit to start production, then mark the finished order ready for pickup. The client sees the updated tracker and can schedule or reschedule pickup.
- Pickup appointments are available Monday-Saturday, from 9:00 AM through 5:00 PM, on the next business day through 14 days after completion. A maximum of five appointments can be scheduled per calendar day; Sundays are closed.
- The Admin Dashboard's **Pickup Appointments** tab shows the daily schedule, remaining capacity, and balance due.

This is a browser-only demo: job orders are stored in the current browser's local storage, and dashboard alerts are in-app only. It does not send real email/SMS or synchronize data between different browsers/devices. A production deployment needs an authenticated backend and shared database for those capabilities.

## Website Sections

- **Landing page:** Starts with the About Us and five-step ordering timeline, followed by the interactive **Pick Your Style** apparel hero, public **Promos** and **Best Sellers** sections, the **Customer Reviews & Proof of Orders** gallery, and the **Contact Us** section. The About collage uses transparent garment cutouts. The product catalog and prices are publicly visible without sign-in; account sign-in is used for customer tracking and profile actions.
- **Featured products:** The public **Made for your people** grid is generated from `CATALOG_ITEMS` in `index.html`. Edit a product's `images` array to add alternate views; `badge` controls the card badge. The category filters, search, sort, quick-view estimates, and wishlist use that same product data. Wishlist choices are stored in this browser only.
- **Category slideshow:** The public **Made for your people** section has three editable slides in `CATEGORY_SLIDES` in `index.html` (Jerseys, T-Shirts & Polos, and PE Uniforms). Slide images are `images/SPORTS_JERSEYS-removebg-preview.png`, `images/TSHIRT_POLO_SHIRT-removebg-preview.png` plus `images/COMPANY_POLO_SHIRTS-removebg-preview.png`, and `images/PE_UNIFORMS-removebg-preview.png`, respectively. Starting prices and minimum quantities are pulled from the matching `CATALOG_ITEMS` records.
- **Dashboard:** Clients use **My Orders** to track jobs; the admin account uses the **Admin Dashboard** to manage production and pickups. Sign in to access either workspace.
- **Admin catalog and dashboard storage:** Admin **Products & Pricing** edits use the same `CATALOG_ITEMS` data that feeds the public product cards, catalog filters, slideshow pricing/images, and order-product dropdown. Changes are persisted in the browser's `localStorage` under `glt-garments-catalog-v1`; category order/names, change history, business settings, and dark-mode preference use separate browser-local keys. Uploaded catalog images are resized and stored as WebP data in that browser's local storage; for production, store images on a server and keep only their URLs in the product records. This does not synchronize between browsers or devices.
- **Admin security limitation:** The dashboard checks the current browser session's `admin` role, but this standalone demo has no trusted server and its role check can be bypassed by a user who controls the browser. Do not use it to protect real customer data or pricing. A production deployment must enforce admin authorization and validate changes on the server, with shared database access rules. The admin settings form updates the public contact information and optional announcement in this browser; it does not change authentication passwords or server-side settings.
- **About page:** Explains who G.L.T. Garments serves, its mission, and the custom apparel it offers.
- **Contact page:** Provides phone, email, social links, and a message form that opens a prefilled email.

## Authentication

- Use **Login / Register** to open the dedicated sign-in and account-creation frame. Client accounts land in **My Orders**; the admin account lands in the **Admin Dashboard**.
- Catalog & Pricing and public product information are available without sign-in. Create a client account to use order tracking and profile features.
- Active sign-in sessions are kept in this browser's local storage until logout. **Remember Me** stores only the username/email for convenience. The static demo does not provide server-side authentication or password recovery; its sample accounts are for demonstration only.
- Do not use real customer credentials with this static demo. A production release should replace the browser-only demo authentication with a secure server-side identity provider.

## MySQL / XAMPP backend starter

The PHP API and SQL files are a backend starter; the current `index.html` still uses browser `localStorage` and has **not** been switched to these endpoints. Until the frontend calls the API, accounts, catalog edits, and orders will not synchronize with MySQL or between browsers.

### Install locally

1. Copy the contents of this project folder (the folder containing `index.html`, `images`, `database`, and `api`) into a folder under `C:\xampp\htdocs\`, for example `C:\xampp\htdocs\glt-garments`.
2. Start **Apache** and **MySQL** in the XAMPP Control Panel.
3. In phpMyAdmin, import `database/schema.sql` first and then `database/seed.sql`. The schema creates the `glt_garments` database, tables, constraints, and triggers.
4. Visit `http://localhost/glt-garments/`. PHP must have `pdo_mysql` enabled.
5. The local XAMPP defaults in `api/bootstrap.php` are host `127.0.0.1`, port `3306`, database `glt_garments`, user `root`, and an empty password. Set `GLT_DB_HOST`, `GLT_DB_PORT`, `GLT_DB_NAME`, `GLT_DB_USER`, and `GLT_DB_PASSWORD` in the PHP/Apache environment for other credentials; do not commit production credentials.

The seed creates demo accounts `user123` and `admin123`, both with password `123`. Change or remove these accounts before exposing the site publicly. Use HTTPS in production; the API uses HTTP-only, same-site session cookies and requires the CSRF token returned at login on write requests.

### API starter endpoints

All paths below are relative to the project root. Send JSON with `Content-Type: application/json` and use `credentials: 'same-origin'` in browser `fetch` calls so the PHP session cookie is included.

- `GET api/products.php` returns active products, including their numeric `product_id`, `slug`, image path, price, MOQ, and jersey-number mode. The public pages can map these fields to the existing `CATALOG_ITEMS` shape.
- `GET api/settings.php` returns the seeded public brand name and logo path.
- `POST api/login.php` accepts `{"login":"user123","password":"123"}` and returns the user plus `csrf_token`. `POST api/logout.php` requires `X-CSRF-Token`.
- `GET api/session.php` returns the current signed-in user and CSRF token after a page reload.
- `POST api/create-order.php` requires a customer session and `X-CSRF-Token`. Example body:

  ```json
  {
    "product_id": 1,
    "quantity": 14,
    "include_jersey_numbers": true,
    "roster_submission_mode": "interactive_table",
    "notes": "Navy and gold",
    "roster": [
      {"name": "Alex Sample", "number": "12", "topSize": "Large", "bottomSize": "Large", "gender": "Unisex"}
    ]
  }
  ```

  Interactive rosters require one row per ordered unit. `file_upload` mode permits an empty roster; the file-upload handler/storage UI still needs to be connected to `order_files`.
- `GET api/my-orders.php` returns the signed-in customer's orders, roster rows, and payment history.
- `GET api/pickup-slots.php?order_id=123` returns the available date window, remaining daily capacity, and time choices.
- `POST api/schedule-pickup.php` requires authentication and CSRF, with `{"order_id":123,"pickup_date":"2026-07-14","pickup_time":"09:00"}`. Use the date and time list returned by `pickup-slots.php`.
- `POST api/admin-order.php` requires an admin session and CSRF. Supported actions are `{"action":"record_payment","order_id":123,"payment_stage":"downpayment","amount":"2450.00"}`, `{"action":"set_status","order_id":123,"status":"In Production"}` or `{"action":"set_status","order_id":123,"status":"Finished"}`, and `{"action":"mark_picked_up","order_id":123}`. The API only accepts payment amounts as decimal strings with up to two decimal places.

Example browser request after a successful login:

```js
const response = await fetch('api/create-order.php', {
  method: 'POST',
  credentials: 'same-origin',
  headers: {
    'Content-Type': 'application/json',
    'X-CSRF-Token': loginResult.user.csrf_token
  },
  body: JSON.stringify(orderRequest)
});
if (!response.ok) throw new Error((await response.json()).error);
```

### Data and business rules

- Product photos are served as static files from the project root. Store paths such as `images/SPORTS_JERSEYS-removebg-preview.png` in MySQL and render them relative to the site root.
- The legacy image names from the initial database request are not present in this checkout. `seed.sql` uses the existing transparent product images: `SPORTS_JERSEYS-removebg-preview.png`, `TSHIRT_POLO_SHIRT-removebg-preview.png`, `COMPANY_POLO_SHIRTS-removebg-preview.png`, `COMPANY_TSHIRTS-removebg-preview.png`, and `PE_UNIFORMS-removebg-preview.png`, plus `images/LOGO.png` for branding.
- Orders snapshot client and product details, price, unit, MOQ, and jersey-number mode. The server calculates totals from the current product price and saves a 50% required downpayment. Product MOQ and jersey-number behavior are checked in the API and database triggers; order status transitions are constrained, and the database trigger blocks moving into production before the required deposit is recorded.
- Backend status mapping: `Pending Deposit` corresponds to the current UI's `PENDING (Awaiting In-Person Deposit)`; `In Production` maps directly; `Finished` maps to the UI's ready-for-pickup state until `pickup_completed_at` is set, after which the UI can show `Completed`.
- Pickup dates are Monday through Saturday, starting the next business day after production is finished and ending 14 calendar days after that finish date. `pickup_day_locks` rows serialize concurrent reservations for each date; the endpoint checks the five-booking capacity within that transaction. These business rules must only be changed through the API, not direct SQL updates.
- The current browser-only admin role check is not sufficient protection. The provided API re-reads roles from MySQL and protects administrative payment/status operations, but the existing dashboard and catalog editor are still local-only. Connect their data reads and writes to authenticated server endpoints before using this for real orders. Apply authorization on every future admin endpoint and never trust a role sent by the browser.
- Configure MySQL with enforced `CHECK` constraints (MySQL 8.0.16+ or MariaDB 10.2.1+; this XAMPP installation includes MariaDB 10.4.32). Keep database access private; use a least-privilege database account in production, enable HTTPS, and add deployment-appropriate rate limiting, backups, and file-upload validation/storage before accepting real customer files.
