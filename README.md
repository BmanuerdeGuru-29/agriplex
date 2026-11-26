# 🌾 Agriplex

**Trusted trade, payment and transport for farmers and buyers**

Agriplex is an online agricultural marketplace where **farmer groups (FPOs)**, **buyers** and **transporters** trade with confidence. Buyers pay into escrow, produce is quality-graded from photos, transport is booked on the platform, and farmers get paid on delivery.

![PHP](https://img.shields.io/badge/PHP-777BB4?logo=php&logoColor=white)
![MySQL](https://img.shields.io/badge/MySQL-4479A1?logo=mysql&logoColor=white)
![HTML5](https://img.shields.io/badge/HTML5-E34F26?logo=html5&logoColor=white)
![CSS3](https://img.shields.io/badge/CSS3-1572B6?logo=css3&logoColor=white)
![JavaScript](https://img.shields.io/badge/JavaScript-F7DF1E?logo=javascript&logoColor=black)
![Python](https://img.shields.io/badge/Python-3776AB?logo=python&logoColor=white)

---

## 💡 Why Agriplex

- Indian farmers receive only about **33–37%** of the consumer price for staples like tomatoes, onions and potatoes.
- Sub-Saharan Africa loses about **23%** of its food after harvest.
- Most agri marketplaces that only *match* buyers and sellers have failed. The ones that survive control the **money** and the **movement of goods**.

Agriplex focuses on the parts of a trade that keep both sides coming back: **guaranteed payment, agreed quality and reliable transport**. See the full market research in [reports/](reports/Online%20farmers%20marketplace%20market%20outlook.md).

## ✨ Key Features

| | Feature | What it does |
|---|---|---|
| 🔒 | **Escrow payments** | Buyers pay into escrow held by a licensed payment partner; farmers are paid on confirmed delivery. |
| 👨‍🌾 | **Farmer & FPO listings** | Farmer groups list produce, quantities and prices; individual farmers can list through their FPO or an agent. |
| 🛒 | **Buyer marketplace** | Buyers search, compare and order produce directly from producers. |
| 🤝 | **Negotiation** | Buyers and sellers agree price, quantity and quality grade inside the platform before paying. |
| 📸 | **AI quality grading** | Photos at listing and at delivery produce a quality grade, so disputes are settled on evidence. |
| 🚚 | **Transport marketplace** | Independent transporters bid on or accept delivery jobs; Agriplex never owns trucks or prepays drivers. |
| ⚖️ | **Disputes & ratings** | Structured dispute handling backed by grading photos, plus ratings for every party. |
| 🤖 | **AI crop disease analysis** *(free)* | Farmers upload a leaf photo to identify likely diseases and get treatment guidance. |
| 📝 | **Agricultural content** *(free)* | Farming tips, market prices and advisory content in local languages. |
| 👨‍💼 | **Admin dashboard** | Manage users, listings, orders, disputes and payment-backed platform metrics. |

## 👥 User Roles

- **Farmer / FPO** – lists produce, negotiates, receives guaranteed payment on delivery.
- **Field agent** – onboards farmers and lists on their behalf (assisted, low-literacy friendly).
- **Buyer** – searches, negotiates, pays into escrow, confirms delivery and grade.
- **Transporter** – accepts delivery jobs and is paid through the platform on completion.
- **Admin** – oversees users, disputes, payments and platform health.

## 💰 Business Model

Agriplex combines several modest revenue lines instead of relying on one commission:

- A small **buyer-side fee** (about 1–5%) on completed trades
- A **margin on transport** bookings
- **Referral fees** from partner lenders and input sellers
- **Paid tiers** for FPOs, traders and agribusiness buyers
- **Sponsored content** from input companies

Disease analysis and advisory content stay free for farmers.

## 🛠️ Technology Stack

| Layer | Technology |
|---|---|
| Frontend | HTML, CSS, JavaScript |
| Backend | PHP |
| Database | MySQL |
| AI / ML | Python (quality grading, crop disease analysis) |
| Payments | Licensed payment aggregator with escrow (partner integration) |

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
| `admin@agriplex.test` | Admin |
| `farmer@agriplex.test` | Farmer (FPO) |
| `farmer2@agriplex.test` | Farmer |
| `buyer@agriplex.test` | Buyer |
| `transporter@agriplex.test` | Transporter |

### Try the trade flow

1. Log in as the **buyer**, open a listing and make an offer.
2. Log in as the **farmer**, open *Negotiations* and accept or counter.
3. As the buyer, open the order, add a delivery address and click **Pay into escrow**. The sandbox checkout lets you simulate a successful or failed payment.
4. As the farmer, **mark as dispatched** (and optionally **mark as delivered**).
5. As the buyer, either **confirm delivery** (releases payment to the farmer) or **raise a dispute** with a photo.
6. For disputes, log in as the **admin**, open *Admin → Disputes* and release, partially refund or fully refund.
7. Both parties can then rate each other. The admin overview shows payment-backed metrics.

### Escrow payments

Agriplex never holds buyer money. A licensed payment partner holds it in escrow, and Agriplex tells the partner when to release it to the seller or refund the buyer.

- **Sandbox (default):** `includes/payments/SandboxGateway.php` simulates the partner locally. No real money moves.
- **Webhook:** partners call `POST /webhooks/payment.php`. Events are HMAC-signed (`payments.webhook_secret`), verified, and processed once per event id.
- **Fee:** buyers pay a 2% platform fee (`payments.buyer_fee_percent`). It is refunded on full refunds and kept on releases and partial refunds.
- **Auto-confirm:** after the seller marks an order delivered, the buyer has 48 hours (`payments.auto_confirm_hours`) to confirm or dispute. Schedule this every 15 minutes:
  ```powershell
  C:\xampp\php\php.exe cron/auto_confirm.php
  ```
- **Going live:** implement `PaymentGateway` for an RBI-authorised payment aggregator that supports escrow or split settlement, register it in `gateway()` in `includes/escrow.php`, and set `AGRIPLEX_PAYMENT_PROVIDER` and a strong `AGRIPLEX_WEBHOOK_SECRET`.

## 📁 Project Structure

```
config/        App, database and payment settings (config.local.php overrides)
cron/          Scheduled jobs (auto-confirm deliveries)
database/      schema.sql, migrations/, install.php and migrate.php
includes/      Bootstrap, auth, marketplace, escrow, disputes & ratings, layout
includes/payments/  Payment partner interface and sandbox implementation
public/        Web root: pages, admin/, pay/, webhooks/, assets/, uploads/
storage/       Private files (dispute evidence), not web-accessible
reports/       Market research report
```

## 🎯 Focus Areas

**Agri e-commerce** • **Payments & trust** • **Logistics** • **Applied AI** • **Database systems**
