# 🗺️ Agriplex Roadmap

This plan follows the market research in [reports/Online farmers marketplace market outlook.md](reports/Online%20farmers%20marketplace%20market%20outlook.md). The core idea: **win on transactions, not features.** Agriplex earns its place by making trades safe (payment held until delivery), fair (grading) and deliverable (transport). AI and content are free tools that bring users in.

## Guiding principles

1. **Control the money, and account for every cent.** Payments are collected through Paynow and held until delivery; every payout and refund is recorded with a transfer reference. Move to a licensed escrow or disbursement partner when one is available, and confirm fund-holding rules with the Reserve Bank of Zimbabwe.
2. **Stay asset-light.** No owned trucks, warehouses or inventory, and never prepay transporters from Agriplex's own funds.
3. **Acquire supply through farmer co-operatives and agents**, not app downloads.
4. **Measure honestly.** Every headline metric (GMV, active users) comes from payment records.

---

## Phase 1 — Core marketplace (MVP)

Goal: a working trade flow from listing to confirmed delivery.

- [x] User authentication with roles: farmer/co-op, buyer, transporter, admin
- [x] Farmer and co-op product listings (crop, quantity, price, location, photos)
- [x] Buyer search and filtering by crop, location and price
- [x] In-platform negotiation (offer / counter-offer on price, quantity, grade)
- [x] Order lifecycle: agreed → paid → in transit → delivered → settled
- [x] Basic admin dashboard: users, listings, orders
- [x] Database schema for users, listings, negotiations, offers, orders and order history *(payments and deliveries tables arrive with Phases 2 and 3)*

## Phase 2 — Trust layer

Goal: give both sides a reason to keep trading through Agriplex after the first deal.

- [x] Escrow payments through a payment-partner interface (buyer pays in, farmer paid on delivery), with a local sandbox partner and a signed, idempotent webhook endpoint
- [x] Delivery confirmation by buyer, with automatic settlement after a 48-hour window (`cron/auto_confirm.php`)
- [x] Ratings and reviews for farmers and buyers *(transporters join in Phase 3)*
- [x] Dispute workflow (raise, attach private photo evidence, both sides respond, admin releases / partially refunds / fully refunds)
- [x] Payment-backed metrics in the admin dashboard (GMV, money held, released, refunded, fee revenue, dispute rate, repeat buyers)
- [x] 2% buyer-side platform fee, refunded on full refunds
- [x] Database migrations (`database/migrate.php`) so upgrades keep existing data
- [x] **Zimbabwe market:** US$ pricing, Africa/Harare time, provinces, local crops and units (bags, buckets)
- [x] **Paynow gateway:** web checkout and EcoCash / OneMoney express payments, hash-verified result URL and status polling
- [x] Payout queue (Admin → Payouts) and farmer payout details (EcoCash, OneMoney, InnBucks, bank), since Paynow has no payout API
- [ ] **Go-live:** confirm Paynow status values, test mode and supported mobile methods with Paynow; check fund-holding rules with the Reserve Bank of Zimbabwe
- [ ] Automate payouts if a disbursement API (Paynow or a mobile-money operator) becomes available

## Phase 3 — Transport marketplace

Goal: make delivery bookable without owning a fleet.

- [x] Transporter profiles (vehicle type, capacity, refrigeration, plate, provinces served)
- [x] Delivery jobs posted by buyers from paid orders; transporters in matching provinces bid; capacity and cold-chain checks
- [x] Buyer accepts a bid and pays the transport fee via Paynow; held until delivery
- [x] Trip status updates (collected → delivered) that move the order automatically, with private proof-of-delivery photos
- [x] Transporter payout created when the buyer confirms delivery (no prepayment); refunds on cancellation, transporter withdrawal or a refunded dispute
- [x] 10% transport margin as a platform revenue line (`transport.margin_percent`)
- [x] Buyers rate transporters; transporter reputation counts completed trips
- [ ] Live GPS tracking and route-based pricing suggestions
- [ ] Load pooling: several small orders on one truck

## Phase 4 — AI modules (Python)

Goal: use photos to settle quality questions and help farmers act early on crop problems.

- [x] Python service (`ai/server.py`, standard library HTTP server) with a shared-token API used by the PHP app
- [x] **Quality grading:** listing photos, proof-of-delivery photos and dispute photos are graded A/B/C and compared with the seller's or agreed grade
- [x] **Crop doctor (free):** leaf photo → likely problems for the crop and practical next steps, pointing to Agritex for chemical treatments
- [x] Two backends: offline colour analysis (Pillow + NumPy, no downloads) and Claude vision with structured JSON output when the `anthropic` package and a key are available; falls back to offline on errors
- [x] AI checks never block a listing, delivery or dispute when the service is down
- [ ] Collect labelled photos from real trades (agreed grade vs. dispute outcome) to measure and improve grading accuracy
- [ ] Local-language crop doctor answers (Shona, Ndebele)

## Phase 5 — Reach and content

Goal: work for farmers with low literacy, no email and limited connectivity.

- [x] Field-agent accounts (created by admins) that register farmers by phone, with a one-time starting PIN
- [x] Assisted mode: an agent works inside a farmer's account to list produce and answer offers, with a banner, an audit trail and no access to payout details or passwords
- [x] Log in with a mobile number as well as email; email optional for agent-registered farmers
- [x] Interface in English, chiShona and isiNdebele (navigation, home, dashboard, crop doctor, notifications); other pages fall back to English
- [x] Notifications for offers, payments, deliveries, disputes, payouts and transport: in-app bell plus SMS / WhatsApp in the user's language (`cron/send_messages.php`; log driver or Twilio)
- [x] Farming advice articles (admin editor, categories, languages) and a market prices page built from real Agriplex trades
- [ ] **Before launch:** native-speaker review of the Shona and Ndebele translations, and translation of the remaining pages
- [ ] USSD menu for feature phones (check prices, accept offers)
- [ ] Agent commissions and performance reporting

## Phase 6 — Revenue and partnerships

Goal: stack several modest revenue lines.

- [x] Buyer-side fee on completed trades (2% by default, 1% on Buyer Business)
- [x] Paid plans billed through Paynow (30 days, no auto-renew, reminder 3 days before): **Co-op Pro** (featured listings, sales reports) and **Buyer Business** (lower fee, new-listing alerts, purchase reports)
- [x] Finance referrals: farmers (input loans) and buyers (invoice/stock financing) apply to partner lenders using their Agriplex track record, shared only with explicit consent; admins forward applications and record referral fees
- [x] Input-supplier referrals from crop doctor results, labelled as partners, with click tracking
- [x] Sponsored articles from partners, always labelled "Sponsored"
- [x] Admin: partners, referrals and a revenue overview across all lines
- [ ] Sign real partners (lenders, agro-dealers) and replace the demo partners
- [ ] Partner portal or API so lenders receive applications directly instead of by email
- [ ] Explore links with Zimbabwean agricultural marketing bodies and commodity exchanges rather than competing with them

---

## Pilot plan

Before scaling, run a pilot in **one province or crop corridor** (e.g. Mutoko–Harare horticulture) with a few partner co-operatives and buyers. Track:

| Metric | Why it matters |
|---|---|
| Contribution margin per order | Shows whether each trade makes or loses money |
| Repeat transaction rate | Shows whether users keep trading on-platform instead of going direct |
| Dispute rate | Shows whether grading and held payments are building trust |

A small group of farmers and buyers who keep coming back is a stronger signal than a large number of sign-ups.
