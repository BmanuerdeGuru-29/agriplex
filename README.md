# 🌾 Agriplex

**Trusted trade, payment and transport for farmers and buyers**

Agriplex is an online agricultural marketplace for **Zimbabwe**, where **farmers and co-operatives**, **buyers** and **transporters** trade with confidence. Buyers pay in US$ through **Paynow** (EcoCash, OneMoney, cards), Agriplex holds the payment until delivery is confirmed, produce is quality-graded from photos, transport is booked on the platform, and farmers get paid on delivery.

![PHP](https://img.shields.io/badge/PHP-777BB4?logo=php&logoColor=white)
![MySQL](https://img.shields.io/badge/MySQL-4479A1?logo=mysql&logoColor=white)
![HTML5](https://img.shields.io/badge/HTML5-E34F26?logo=html5&logoColor=white)
![CSS3](https://img.shields.io/badge/CSS3-1572B6?logo=css3&logoColor=white)
![JavaScript](https://img.shields.io/badge/JavaScript-F7DF1E?logo=javascript&logoColor=black)
![Python](https://img.shields.io/badge/Python-3776AB?logo=python&logoColor=white)

---

## 💡 Why Agriplex

- Sub-Saharan Africa loses about **23%** of its food after harvest.
- Most agri marketplaces that only *match* buyers and sellers have failed. The ones that survive control the **money** and the **movement of goods**.

Agriplex focuses on the parts of a trade that keep both sides coming back: **guaranteed payment, agreed quality and reliable transport**. See the full market research in [reports/](reports/Online%20farmers%20marketplace%20market%20outlook.md).

## ✨ Key Features

| | Feature | What it does |
|---|---|---|
| 🔒 | **Secure payments** | Buyers pay in US$ via Paynow (EcoCash, OneMoney, cards); Agriplex holds the money and pays farmers on confirmed delivery. |
| 👨‍🌾 | **Farmer & co-op listings** | Farmers and co-operatives list produce, quantities and prices; individual farmers can list through their co-op or an agent. |
| 🛒 | **Buyer marketplace** | Buyers search, compare and order produce directly from producers. |
| 🤝 | **Negotiation** | Buyers and sellers agree price, quantity and quality grade inside the platform before paying. |
| 📸 | **AI quality grading** | Photos at listing and at delivery produce a quality grade, so disputes are settled on evidence. |
| 🚚 | **Transport marketplace** | Independent transporters bid on or accept delivery jobs; Agriplex never owns trucks or prepays drivers. |
| ⚖️ | **Disputes & ratings** | Structured dispute handling backed by grading photos, plus ratings for every party. |
| 🤖 | **AI crop disease analysis** *(free)* | Farmers upload a leaf photo to identify likely diseases and get treatment guidance. |
| 📝 | **Agricultural content** *(free)* | Farming tips, market prices and advisory content in local languages. |
| 👨‍💼 | **Admin dashboard** | Manage users, listings, orders, disputes and payment-backed platform metrics. |

## 👥 User Roles

- **Farmer / co-op** – lists produce, negotiates, receives guaranteed payment on delivery.
- **Field agent** – registers farmers by phone and helps them list produce and answer offers (assisted mode).
- **Buyer** – searches, negotiates, pays via Paynow, confirms delivery and grade.
- **Transporter** – accepts delivery jobs and is paid through the platform on completion.
- **Admin** – oversees users, disputes, payments and platform health.

## 💰 Business Model

Agriplex combines several modest revenue lines instead of relying on one commission:

- A small **buyer-side fee** (about 1–5%) on completed trades
- A **margin on transport** bookings
- **Referral fees** from partner lenders and input sellers
- **Paid tiers** for co-operatives, traders and agribusiness buyers
- **Sponsored content** from input companies

Disease analysis and advisory content stay free for farmers.

## 🛠️ Technology Stack

| Layer | Technology |
|---|---|
| Frontend | HTML, CSS, JavaScript |
| Backend | PHP |
| Database | MySQL |
| AI / ML | Python (quality grading, crop disease analysis) |
| Payments | Paynow Zimbabwe (US$): EcoCash, OneMoney, cards; manual payouts |

## 🗺️ Roadmap

See [ROADMAP.md](ROADMAP.md) for the phased feature plan and pilot metrics.

## 🚀 Getting Started

### Prerequisites

- PHP 8.1+ with the `pdo_mysql`, `fileinfo` and `gd` extensions
- MySQL 5.7+ or MariaDB 10.3+
- XAMPP works out of the box (PHP 8.2 + MariaDB)

### Setup

1. **Start MySQL** (e.g. from the XAMPP Control Panel).
2. **Configure the database** (optional). The defaults are `root` with no password on `127.0.0.1`, database `agriplex`. To change them, copy `config/config.local.example.php` to `config/config.local.php` and edit it.
3. **Install the schema and demo data.** This drops and recreates the Agriplex tables:
   ```powershell
   C:\xampp\php\php.exe database/install.php --demo
   ```
   To upgrade an existing database **without losing data** (for example after pulling a new phase), run migrations instead:
   ```powershell
   C:\xampp\php\php.exe database/migrate.php
   ```
4. **Run the app** with PHP's built-in server:
   ```powershell
   C:\xampp\php\php.exe -S 127.0.0.1:8000 -t public
   ```
   Then open http://127.0.0.1:8000.

   To serve it from XAMPP's Apache instead, put the project in `htdocs/agriplex`, set `'base_url' => '/agriplex/public'` in `config/config.local.php`, and open http://localhost/agriplex/public.

### Demo accounts

All demo accounts use the password **`Agriplex@123`** (local testing only).

| Email | Role |
|---|---|
| `admin@agriplex.test` | Admin (two-factor: see below) |
| `admin2@agriplex.test` | Second admin, for approving payouts (two-factor: see below) |
| `farmer@agriplex.test` | Farmer (co-operative) |
| `farmer2@agriplex.test` | Farmer |
| `buyer@agriplex.test` | Buyer |
| `transporter@agriplex.test` | Transporter (5 t truck) |
| `transporter2@agriplex.test` | Transporter (refrigerated) |
| `agent@agriplex.test` | Field agent |
| `0770000008` (phone login) | Farmer registered by the agent (no email, Shona interface) |

Admins also need a code from an authenticator app (Google Authenticator, Microsoft Authenticator, Aegis…). For the demo admins, add an account in the app with **Enter a setup key**, time-based, using these published demo keys:

| Account | Setup key |
|---|---|
| `admin@agriplex.test` | `AGRIPLEXDEMOADMINONEKEYAAAAAAAAA` |
| `admin2@agriplex.test` | `AGRIPLEXDEMOADMINTWOKEYAAAAAAAAA` |

Without a phone, `php tests/totp_code.php admin@agriplex.test` prints the current code. Never use these keys outside the demo.

### Try the trade flow

1. Log in as the **buyer**, open a listing and make an offer.
2. Log in as the **farmer**, open *Negotiations* and accept or counter.
3. As the buyer, open the order, add a delivery address and choose **EcoCash**, **OneMoney** or **Paynow checkout**, and click **Pay now**. The sandbox lets you simulate the buyer approving or declining.
4. As the farmer, **mark as dispatched** (and optionally **mark as delivered**).
5. As the buyer, either **confirm delivery** (releases payment to the farmer) or **raise a dispute** with a photo.
6. For disputes, log in as the **admin**, open *Admin → Disputes* and release, partially refund or fully refund.
7. Both parties can then rate each other. The admin overview shows payment-backed metrics.

### Try transport

1. As the **buyer**, open a **paid** order and choose **Need transport? Get bids from transporters**.
2. Log in as **transporter** and **transporter2**, open **Jobs** and place bids.
3. As the buyer, open the job, accept a bid and pay the transport fee (bid + 10% margin).
4. As the transporter, **mark as collected** (the order goes in transit), then **mark as delivered** with a photo.
5. As the buyer, **confirm delivery** on the order. The seller and the transporter both get payouts, and the buyer can rate the transporter.

Transporters are never asked to pay upfront. If the transporter withdraws, the buyer cancels before collection, or a dispute ends in a full refund, the transport fee is refunded.

### Field agents, languages and notifications

- **Field agents** are created by an admin (*Admin → Users → Create a field agent*). An agent registers farmers with just a name and mobile number, gives them a starting PIN in person, and can click **Help this farmer** to work in the farmer's account. A banner shows assisted mode, every action is labelled with the agent's name, and payout details and passwords stay off-limits.
- **Phone login and sign-up without email:** people can sign up with just a Zimbabwean mobile number (email is optional) and log in with it once they have entered the SMS code. **Forgot your password?** on the login page texts a 6-digit code to the account's number; entering it with a new password signs out every other session. Anyone who has lost their number is directed to a field agent or support.
- **Languages:** English, chiShona and isiNdebele, from the switcher in the header or the profile page. Every interface string in `lang/` has a Shona and an Ndebele version, and `php tests/i18n_check.php` (also run by the test runner and CI) fails if one is missing or its `{placeholders}` differ. The Shona and Ndebele text is a draft that needs review by native speakers. Much page text and many error messages are still written directly in the PHP pages, in English; move them into `lang/` page by page (sign-up, login, password reset, the crop doctor and phone menus are done).
- **Feature phones:** a USSD menu (`public/ussd.php`: market prices, my orders, my listings, sell produce in a few steps, help) and SMS keywords (`public/webhooks/sms.php`: PRICES [crop], ORDERS, LISTINGS, STOP/START for alerts, HELP, with Shona and Ndebele keywords too). Both recognise people by their confirmed login number and reply in their language. See docs/DEPLOYMENT.md to connect a USSD gateway and Twilio.
- **Works offline:** a service worker (`public/sw.js`) saves the marketplace, listings, prices and learning pages as they are visited, so they still open without a connection; other pages show a "You are offline" page. Logging out clears the saved pages.
- **Notifications:** offers, payments, deliveries, disputes, payouts and transport updates appear under the 🔔 bell and, by each user's choice, by SMS and/or WhatsApp in their language. Messages are queued and sent by a scheduled job (every minute or so):
  ```powershell
  C:\xampp\php\php.exe cron/send_messages.php
  ```
  The default `log` driver writes them to `storage/logs/messages-YYYY-MM-DD.log`, with phone numbers masked; log files are deleted after 14 days (`messaging.log_keep_days`). One-time codes are blanked once sent, and the text and full numbers of sent messages are removed from the database after 30 days (`messaging.keep_message_days`) by `cron/daily.php`. For real delivery set `AGRIPLEX_MESSAGING_DRIVER=twilio` with `AGRIPLEX_TWILIO_SID`, `AGRIPLEX_TWILIO_TOKEN`, `AGRIPLEX_TWILIO_SMS_FROM` and, for WhatsApp, `AGRIPLEX_TWILIO_WHATSAPP_FROM` (a WhatsApp-approved Twilio sender). Failed messages are retried up to three times.
- **Learn and market prices:** `/learn.php` has free farming advice articles (admins write them under *Admin → Articles*), and `/prices.php` shows average traded and asking prices from real Agriplex orders and listings.

### Plans, finance and partners

- **Plans** (`/plans.php`), paid monthly through Paynow and never auto-renewed (users get a reminder 3 days before the end):
  - **Co-op Pro** (US$10 / 30 days) for farmers: feature up to 5 listings at the top of the marketplace, and download sales reports as CSV.
  - **Buyer Business** (US$25 / 30 days) for buyers: a 1% platform fee instead of 2%, up to 10 new-listing alerts, and purchase reports.
  Prices and features live in the `plans` table.
- **Finance** (`/finance.php`): farmers and buyers see their Agriplex track record (completed trades, disputes, rating) and can apply to a partner lender. The record is shared only if they tick the consent box, and the exact data shared is stored with the application. Admins forward applications from *Admin → Referrals* and record any referral fee. Agriplex doesn't lend or guarantee approval.
- **Input suppliers** appear (labelled "Partner") under crop doctor results that find a problem; clicks are tracked through `/go.php`.
- **Sponsored articles**: admins can mark an article as sponsored by a partner; readers always see "Sponsored by …".
- *Admin → Partners* manages lenders, suppliers and insurers. The demo install includes four **fictional** partners marked "(demo)" that must be replaced with real, signed partners.
- The admin overview shows revenue by line: buyer fees, transport margin, plans and referral fees.

Schedule the daily job for plan reminders:

```powershell
C:\xampp\php\php.exe cron/daily.php
```

Before launch, check with a lawyer that consent wording and partner data sharing meet Zimbabwe's Cyber and Data Protection Act.

### AI photo checks

A small Python service grades produce photos and screens crop photos for diseases:

- **Listing photos** are graded A/B/C and compared with the grade the seller claims.
- **Proof-of-delivery** and **dispute** photos are graded against the grade agreed in the order, so buyers and admins see a second opinion before releasing money.
- **Crop doctor** (`/crop_doctor.php`, free) suggests likely diseases, pests or deficiencies from a leaf photo, with practical next steps.

Start it alongside the PHP server, together with the worker that sends queued photos to it:

```powershell
python ai/server.py
```

```powershell
C:\xampp\php\php.exe cron/ai_worker.php --loop
```

Pages never wait for the AI: they add each check to a queue and return straight away. The worker runs the checks, usually within seconds. The crop doctor page shows "Checking your photo…" and refreshes itself until the result is ready. On a server, schedule `php cron/ai_worker.php` every minute, or keep `--loop` running under systemd or supervisor. Under PHP-FPM a check also starts as soon as the page has been sent. If the AI service is down, a check is tried 3 times, at least a minute apart, and then dropped. Crop doctor photos are kept privately in `storage/doctor/` only until they have been checked.

It needs Python 3.10+ with Pillow and NumPy (`ai/requirements.txt`). Out of the box it uses an **offline colour analysis**: no internet and no model downloads, but only a rough guide (results are marked low confidence). For much better results, install the optional `anthropic` package and set `ANTHROPIC_API_KEY`; the service then uses **Claude vision** (`claude-opus-5-5`, override with `AGRIPLEX_AI_MODEL`) and falls back to the offline check if a call fails. Each check sends one downscaled photo to the Claude API and is billed to that key.

Settings: `ai.url` / `AGRIPLEX_AI_URL` (default `http://127.0.0.1:8090`) and a shared `AGRIPLEX_AI_TOKEN` that must match on both sides. Set a strong token outside local development. If the service isn't running, listings, deliveries and disputes still work; the checks are just skipped. Each user can run 20 checks an hour, each IP address 40, and the whole site 2,000 a day (`limits.ai`), which caps what the Claude API key can be billed.

Run the Python tests with:

```powershell
python -m unittest discover -s ai -v
```

### Payments (Paynow, US$)

Agriplex is set up for the Zimbabwean market: prices and payments are in **US dollars**, collected through **[Paynow](https://www.paynow.co.zw)**.

- **How money flows:** the buyer pays through Paynow (Paynow checkout for cards/Zimswitch, or an EcoCash / OneMoney prompt on their phone). The money lands in Agriplex's Paynow merchant account. Agriplex holds it until the buyer confirms delivery, then pays the farmer.
- **Payouts are manual, but batched:** Paynow has no public payout or refund API, so seller payments and buyer refunds appear in **Admin → Payouts**. Admins can approve many at once (tick them, one authenticator code), and **Admin → Payout batches** groups approved payouts by method into a CSV for the EcoCash/OneMoney bulk payment portal or the bank. Afterwards an admin uploads the portal's results file (or enters one reference for the whole batch) and every payout is marked sent or failed in one go. Single payouts can still be sent one by one. Farmers add their payout details on their **Profile** page. Mobile-money payments are refunded to the number that paid.
- **Status updates:** Paynow posts results to `POST /webhooks/payment.php` (hash-verified, processed once per reference and status). The payment status page also asks Paynow directly, which is what makes payments work on localhost where Paynow cannot reach the site.
- **Fee:** buyers pay a 2% platform fee (`payments.buyer_fee_percent`). It is refunded on full refunds and kept on releases and partial refunds.
- **Paying in time:** once an offer is accepted, the buyer has 48 hours (`payments.unpaid_order_hours`) to pay. They are reminded 12 hours before the deadline. After it, the order is cancelled and the quantity goes back on the listing, so nobody can tie up a farmer's stock by agreeing and never paying. A checkout started in the last 30 minutes is given time to finish, and money that still arrives after cancellation is refunded automatically.
- **Exact amounts:** prices, fees, totals, refunds and payouts are calculated in whole cents, never with floating-point numbers.
- **Auto-confirm:** after the seller marks an order delivered, the buyer has 48 hours (`payments.auto_confirm_hours`) to confirm or dispute. Schedule this every 15 minutes (it also handles payment reminders and unpaid orders):
  ```powershell
  C:\xampp\php\php.exe cron/auto_confirm.php
  ```
- **Sandbox (default):** with no Paynow credentials the app runs a local sandbox that simulates Paynow, including mobile-money approvals. No real money moves.

**Connecting Paynow:** create a **USD** integration in your Paynow merchant account, then put these in `config/config.local.php` or environment variables:

| Setting | Environment variable |
|---|---|
| `payments.provider` = `paynow` | `AGRIPLEX_PAYMENT_PROVIDER=paynow` |
| `paynow.integration_id` | `AGRIPLEX_PAYNOW_ID` |
| `paynow.integration_key` | `AGRIPLEX_PAYNOW_KEY` |
| `paynow.auth_email` (merchant email, used for mobile payments) | `AGRIPLEX_PAYNOW_EMAIL` |
| `app_url` (public address Paynow can reach) | `AGRIPLEX_APP_URL` |

Before going live, confirm with Paynow: which statuses mean "paid" (set in `paynow.paid_statuses`; currently `paid`, `awaiting delivery`, `delivered`), how test mode works for your integration, and which mobile methods your account supports.

> **Regulatory note:** with Paynow, Agriplex receives buyers' money and holds it until delivery. Holding customer funds may require authorisation under Zimbabwe's national payment systems rules. Check with the Reserve Bank of Zimbabwe or a lawyer before taking real payments.

### Running in production

**[docs/DEPLOYMENT.md](docs/DEPLOYMENT.md)** is a step-by-step guide for an Ubuntu server (nginx, PHP-FPM, MariaDB, TLS, background services, cron, nightly backups with off-site copies, health checks and error alerts), with ready-made files in `deploy/`. Once live, point an uptime monitor at `/health.php`.

Set `AGRIPLEX_ENV=production` on the live server. Agriplex then **refuses to start** (HTTP 503, details in the PHP error log; cron scripts exit with an error) if any of these is still a development default:

- `debug` is on
- the database user is `root` or has no password (`AGRIPLEX_DB_USER`, `AGRIPLEX_DB_PASS`)
- payments are in sandbox mode (`AGRIPLEX_PAYMENT_PROVIDER=paynow`)
- `AGRIPLEX_APP_KEY` is missing or shorter than 32 characters (it encrypts admins' two-factor secrets; generate one with `php -r "echo bin2hex(random_bytes(32));"` and keep it: changing it means every admin must set up two-factor login again)
- the AI token is the default or shorter than 24 characters (`AGRIPLEX_AI_TOKEN`; the AI service checks this too)
- `app_url` is not `https://` (`AGRIPLEX_APP_URL`)
- messages only go to the log file (`AGRIPLEX_MESSAGING_DRIVER`): buyers must be warned before payments are released

In production the session cookie is always marked secure and HSTS is sent. If HTTPS ends at a reverse proxy or load balancer, list its IP addresses in `AGRIPLEX_TRUSTED_PROXIES` (comma-separated) so client IPs used for login limits are read from `X-Forwarded-For`, and only from that proxy.

Security behaviour to know about:

- **Login limits:** 5 failed logins per account, or 30 per IP address, in 15 minutes locks further tries for 15 minutes. Run `cron/daily.php` daily to prune old records.
- **Other rate limits** (`limits` in `config/config.php`, each per user, per IP address and/or site-wide): 5 sign-ups per IP address an hour, 30 offers per user an hour, 20 new listings a day, 60 dispute messages or transport bids an hour, the AI limits above, and 20 SMS/WhatsApp alerts per user a day (after that, alerts appear in the app only). As a backstop, one account can send at most 300 forms an hour; beyond that it gets HTTP 429.
- **Sessions:** a signed-in session ends after 12 hours without activity or 7 days in total; for admins, after 30 minutes or 12 hours (`session` in `config/config.php`).
- **Photos:** every uploaded photo is decoded and saved again as a new WebP image. That removes location (GPS) and camera data, turns the photo the right way up, and shrinks it to at most 1280 pixels (listing cards use a 480-pixel version). Images over 30 megapixels are refused.
- **Phone numbers:** a new phone number becomes a login number only after the user enters the 6-digit SMS code (profile page). Numbers registered by a field agent in person count as confirmed.
- **Payout details:** changing them needs the account password, texts the owner on their existing number, and needs an SMS code for a new mobile wallet. Payouts are held for an admin to check (Admin → Payouts shows why) for 24 hours after a change, while a wallet is unconfirmed, and until staff check bank details (Admin → Users → Verify).
- **Seller verification:** admins mark farmers and transporters as ID-verified after checking documents, with a note of what was checked. Verified sellers get a badge on their listings.
- **Admin two-factor login:** admins must enter a 6-digit code from an authenticator app after their password. New admins are sent to set it up (Admin → Two-factor) before they can use any page, and get 8 one-time recovery codes for a lost phone. Each code works once; wrong codes count towards the login limits. Another admin can reset two-factor login for someone who lost both their phone and recovery codes (Admin → Users), after confirming who they are.
- **Two-admin payouts:** every manual payout is approved by one admin, then sent by a *different* admin, who records the transfer reference. Approving, sending, creating an admin and resetting two-factor login all ask for a fresh authenticator code (valid for 10 minutes). Admins create other admins under Admin → Users. If you really have a single admin, set `AGRIPLEX_PAYOUT_TWO_ADMINS=0`.
- **Audit log:** payout approvals, confirmations and failures, dispute decisions, suspensions, verifications, new admins and two-factor changes are recorded in Admin → Audit log.
- **Automatic release:** buyers are reminded at least 12 hours before an undisputed payment is released to the seller. If `cron/auto_confirm.php` runs late, the release date moves back rather than shortening the notice.

## 🧪 Testing

End-to-end tests drive the app over HTTP, the way a browser would, and check the database after each step. PHP and Python unit tests cover the building blocks.

```powershell
bash tests/run.sh
```

The runner uses its **own database** (`agriplex_test`, created if missing; the name must end in `_test`), starts its **own PHP server** on `127.0.0.1:8010`, and keeps files and settings in `tests/.data/` and `public/uploads/test/`. Your development database, photos and `config/config.local.php` are never touched, and your development server can keep running. It needs MySQL/MariaDB, curl and Python 3 with Pillow and NumPy. Start the AI service (`python ai/server.py`) to include the AI suite; otherwise it is skipped. A fake Paynow server is started on port 8001.

GitHub Actions (`.github/workflows/ci.yml`) runs everything on each push and pull request, against a fresh MariaDB.

| Suite | Covers |
|---|---|
| `translations` | Every English string has Shona and Ndebele versions with the same placeholders (`tests/i18n_check.php`) |
| `php-unit` | Money in cents, TOTP, redirects, phone numbers, encryption, CSV safety, Twilio signatures (`tests/unit/`) |
| `python-ai-unit` | Offline image analysis and the AI HTTP service (`ai/test_analysis.py`) |
| `01_payments_paynow` | USD locale, EcoCash and web payments, payouts, payout queue, Paynow hashing and status updates |
| `02_transport` | Delivery jobs, bids, transport payments, collection and delivery photos, payouts and refunds |
| `03_ai` | Listing, delivery and dispute photo grading, crop doctor, behaviour when the AI service is down |
| `04_reach` | Phone login, languages, notifications and SMS/WhatsApp queue, field agents and assisted mode, content |
| `05_revenue` | Plans and billing, fee override, featured listings, alerts, reports, finance and supplier referrals |
| `06_security` | Login redirect guard and limits, payout changes and holds, SMS codes, seller verification, audit log, headers, production checks, release reminder |
| `07_admin_2fa` | Admin authenticator codes, code reuse and limits, recovery codes, setup for new admins, reset, encrypted secrets, two-admin payout approval |
| `08_limits_and_queues` | Unpaid orders expiring, rate limits, photo cleaning and resizing, the AI queue, amounts in cents, session timeouts |
| `09_product_ops` | Password reset by SMS, sign-up without email, message log privacy, USSD and SMS menus, offline pages, payout batches, health check, error pages |
| `smoke` | Every page loaded as every type of user, failing on server errors or PHP warnings |

Run one suite by name, e.g. `bash tests/run.sh transport`. Settings such as `TEST_PORT`, `PHP`, `MYSQL` and `DB_HOST`/`DB_USER`/`DB_PASS`/`DB_NAME` can be overridden with environment variables (see `tests/lib.sh`).

## 📁 Project Structure

```
config/        App, database and payment settings (config.local.php overrides)
cron/          Scheduled jobs (order deadlines, AI worker, send SMS/WhatsApp, daily housekeeping)
deploy/        Server files: nginx, PHP-FPM, systemd services, crontab, backup script
docs/          Deployment guide
lang/          Interface strings: English, chiShona, isiNdebele
database/      schema.sql, migrations/, install.php and migrate.php
includes/      Bootstrap, auth, marketplace, escrow, disputes & ratings, layout
includes/payments/  Payment gateway interface, Paynow and sandbox gateways
public/        Web root: pages, profile, admin/ (incl. payouts), pay/, webhooks/, assets/, uploads/
storage/       Private files (dispute evidence, delivery photos), not web-accessible
ai/           Python AI service (grading, crop doctor) and its tests
tests/         End-to-end, unit and translation tests, smoke test and fake Paynow server
reports/       Market research report
```

## 🎯 Focus Areas

**Agri e-commerce** • **Payments & trust** • **Logistics** • **Applied AI** • **Database systems**

## 📄 License

Released under the [MIT License](LICENSE). The pre-2026 version of Agriplex (tag `legacy-2025`) was released under GPL-3.0 and keeps that license.

The home page hero photo (`public/assets/img/hero-*.webp`) is not covered by the MIT License: it is adapted from ["Zimbabwe in summer"](https://commons.wikimedia.org/wiki/File:Zimbabwe_in_summer.jpg) by Ryan Timothy777 and released under [CC BY-SA 4.0](https://creativecommons.org/licenses/by-sa/4.0/), as the original is.
