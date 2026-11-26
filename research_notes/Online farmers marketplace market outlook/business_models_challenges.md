# Business Models, Unit Economics, Failures and Success Factors of Online Farmers Marketplaces / Agri E-commerce

Research date: 26 November 2026. Scope: global, with emphasis on emerging markets (India, Kenya, Nigeria, Indonesia). Written to guide "Agriplex", a planned platform with farmer listings, buyer marketplace, transporter module, price negotiation, content, AI crop disease analysis and admin.

Note on sources: about 17 search/fetch calls. Many figures come from news outlets (TechCabal, Inc42, Entrackr, DealStreetAsia, AgFunder, Sifted, Bloomberg via syndication) and law-firm summaries. Primary filings were not retrieved. The GSMA "Five key lessons" page returned HTTP 403, so GSMA findings are from search snippets only.

## 1. Revenue models: how these platforms make money (take rates, subscriptions, logistics, inputs, credit, data/ads, SaaS)

### Takeaway
A pure transaction commission on produce is thin (roughly 1-5% for B2B trading, up to 5-15% in some African models) and is hard to collect from smallholders. The platforms that survive layer extra revenue on top: input sales, embedded credit, logistics/fulfilment fees, and B2B/SaaS charges to offtakers, FPOs or agribusinesses. In practice the farmer is rarely the main payer.

### Cited Findings
- B2B agri trading is a low-margin business, with about 10% gross margin, and marketplace take rates can be lower still, at about 1-5%. So a platform needs very large GMV to earn meaningful revenue. — [Aarushi Sharma, Substack (blog)](https://aarushisharma.substack.com/p/how-your-plate-is-being-innovated)
- An African marketplace commentary says commissions are typically 5-15% of the sale price. It argues the buyer usually pays, and gives an example split of buyer $100, farmer $88, platform $12. — [Olaniyi, "Digital Marketplaces: Cutting Out the Middleman Fairly"](https://amb-abiodunolaniyi.com.ng/digital-marketplaces-cutting-out-the-middleman-fairly/)
- Benchmark: The Nile (South Africa) reportedly charged farmers about half the 12-15% commission taken at traditional fresh-produce markets. — [Ventureburn, 2021](https://ventureburn.com/2021/01/sa-agritech-unlocks-wider-revenue-stream-for-farmers/)
- Quick-commerce players (Blinkit, Swiggy, Zepto) reportedly charge commissions above 20%. Government-run e-NAM charges less but still carries intermediary costs. — [IJRPR student paper (low-quality source)](https://ijrpr.com/uploads/V6ISSUE5/IJRPR45789.pdf)
- GSMA: earning money directly from smallholders is hard because of limited digital literacy, internet access, ability to pay, and how farmers perceive the services. Winich Farms (Nigeria) took commissions on sales to offtakers and planned commissions on loans and digital payments. — [GSMA AgriTech Accelerator lessons (via search snippet)](https://www.gsma.com/solutions-and-impact/connectivity-for-good/mobile-for-development/programme/agritech/five-key-lessons-from-scaling-digital-agriculture-services/)
- GSMA: the smart-farming services that reached the most scale use pay-as-you-go (PAYG) or "farming-as-a-service" models, which lower the entry barrier for smallholders. — [GSMA](https://www.gsma.com/solutions-and-impact/connectivity-for-good/mobile-for-development/gsma_resources/agritech-accelerator-lessons-from-scaling-digital-agriculture-services/)
- GSMA names embedded finance as one of five agri digital financial services (DFS) business models. It is built on mobile money, alternative data, APIs and remote locking. — [GSMA, Unlocking agri DFS](https://www.gsma.com/solutions-and-impact/connectivity-for-good/mobile-for-development/programme/agritech/unlocking-agri-dfs-new-business-models-addressing-the-financing-gap/)
- Embedded credit example, Apollo Agriculture (Kenya). It sells bundled credit plus input packages through agro-dealers and earns interest and fees. Maize loans run about KSh 15,000-24,000, repaid over 8 months with a large final payment after harvest. It uses AI credit scoring and risk-based pricing, and started with "lend-to-learn" (lending to all applicants to build repayment data). — [GSMA on Apollo](https://www.gsma.com/solutions-and-impact/connectivity-for-good/mobile-for-development/programme/agritech/ai-driven-smallholder-farmer-lending-in-africa-insights-from-apollo-agriculture/); [FAO Agritech Observatory](https://agritechobservatory.review.fao.org/fr/apollo-agriculture)
- In 2026 Apollo securitised smallholder loans, raising KSh 276m (about US$2.5m). This turns expected farmer repayments into immediate working capital. — [Food Business MEA](https://www.foodbusinessmea.com/apollo-agriculture-secures-smallholder-loans-in-kenyas-us2-5m-pioneering-deal/)
- DeHaat (India, a full-stack inputs plus output-linkage model) had FY25 revenue of about INR 3,010 Cr, up 11-12.5%. Its EBITDA margin was -5.78%. The headline INR 369 Cr profit came from a non-cash fair-value gain of INR 576 Cr; without it, the company would have lost about INR 207 Cr. It claims EBITDA breakeven in Q1 FY26. — [Inc42](https://inc42.com/buzz/dehaat-posts-inr-369-cr-profit-in-fy25-on-back-of-non-cash-gains); [Entrackr](https://entrackr.com/fintrackr/dehaat-cuts-losses-by-15-to-rs-207-cr-in-fy25-10504383); [Inc42 Q1 FY26](https://inc42.com/buzz/dehaat-turns-profitable-in-q1-fy26-eyes-full-year-profitability/)
- BigHaat (India, agri-inputs e-commerce) reportedly passed INR 1,100 Cr revenue in FY25 and turned EBITDA-positive. — [Entrackr](https://entrackr.com/exclusive/exclusive-bighaat-crosses-rs-1100-cr-revenue-in-fy25-turns-ebitda-profitable-9755082)
- Ninjacart (India) lost INR 256 Cr in FY25. Operating revenue fell 19% to INR 1,634 Cr after it dropped low-margin segments. Its fulfilment platform for retailers and quick-commerce grew more than 100% and is operationally profitable. It targets overall profit in 2026-27. — [Free Press Journal](https://www.freepressjournal.in/business/ninjacart-battles-256-crore-loss-eyes-2026-27-profit-breakthrough); [AgroSpectrum](https://agrospectrumindia.com/index.php/news/24/33159/ninjacarts-pivot-mirrors-broader-shake-up-in-indian-agritech.html)
- Pivot to SaaS: after shutting its consumer marketplace in 2016, Farmigo (US) kept going as a software provider for CSA farms. — [TechCrunch 2016](https://techcrunch.com/2016/07/13/farmigo-shuts-down-its-online-farmers-market/)
- Pivot to a logistics marketplace: Twiga dropped in-house delivery and introduced a logistics marketplace (third-party transporters), which is asset-light. — [TechCrunch](https://techcrunch.com/?p=2585261)
- Data/insight subscription model: Gro Intelligence (agri data and AI subscriptions) shut down in 2024 after failing to raise financing. This shows that "data as product" alone is a fragile model. — [Semafor](https://www.semafor.com/article/06/04/2024/kenyan-ai-data-gro-intelligence-startup-shuts-down)

### Inferences
- Agriplex should not rely on a single produce commission. A realistic stack would be: (a) a small, buyer-side transaction or escrow fee (about 1-5% B2B); (b) a margin or fee on the transporter module (logistics is where Ninjacart found operating profit); (c) inputs or affiliate commissions; (d) credit or insurance referral fees through licensed partners; (e) paid tiers or SaaS for FPOs, cooperatives, traders and agribusiness buyers; (f) sponsored content and ads from input companies alongside the content/AI disease module.
- The AI crop disease tool fits best as a free acquisition and engagement hook that leads to input sales or advisory, not as a paid product for smallholders (in line with GSMA on willingness to pay).
- Inventory-led players (DeHaat, Ninjacart) report large revenue but thin or negative EBITDA. Revenue figures for inventory-led and pure-marketplace models are not comparable, because one counts goods sold and the other counts fees.

### Gaps
- No primary, audited take-rate data was found for specific agri marketplaces (for example AgroStar, Agrofy, Kisan Network). The 1-5% and 5-15% ranges come from blogs.
- No reliable figures were found on data or advertising revenue share at agri marketplaces.

## 2. Unit economics problems: thin margins, perishability, logistics, inventory-led vs marketplace, disintermediation

### Takeaway
Fresh produce combines low ticket margins, spoilage, high last-mile and working-capital costs, and strong reasons for buyers and sellers to trade off-platform once they know each other. Startups that held inventory and ran their own fleets (Twiga, Kobo360's model of prepaying drivers) burned cash. Pure marketplaces struggle to stay relevant unless they keep adding value through payments, credit, logistics and quality assurance.

### Cited Findings
- Commentary on Twiga says the "unit economics never worked as planned". Some blame a flawed core model; others blame investors who treated physical supply chains like asset-light software. FMO's Maurice Scheepens criticised the focus on top-line growth over margins. — [AgFunder News](https://agfundernews.com/twigas-demise-underscores-the-need-for-new-financing-models-in-african-agrifoodtech)
- Twiga said its platform cut post-harvest losses from about 30% to 4% for produce it handled. This is a company claim and was not audited. Reducing losses did not save the business. — [Search summary citing How We Made It In Africa](https://www.howwemadeitinafrica.com/how-twiga-foods-reduces-the-price-of-food-in-nairobi-using-technology/68379)
- Kobo360 (a freight marketplace) paid truck drivers upfront but waited 30-90 days for payment from shippers. A bank partner cut its credit line, a planned $50m round failed in 2021, and by December 2024 it had all but shut down. It reportedly left about ₦10bn in bank debt. — [Brandspur, Jul 2026](https://brandspurng.com/2026/07/20/kobo360s-rise-and-fall-how-a-30-million-startup-ended-up-owing-%E2%82%A610-billion/); [TechCabal Mar 2025](https://techcabal.com/2025/03/04/kobo360-investors-sell-equity/)
- Disintermediation needs feet on the ground. Someone has to check, grade, load and carry the risk. Working-capital needs create extra layers: 3 intermediaries can become 4-5, because large players are needed at several stages to absorb working-capital risk. — [Aarushi Sharma, Substack](https://aarushisharma.substack.com/p/how-your-plate-is-being-innovated)
- Full disintermediation rarely works, because farmers need aggregation, transport, grading and risk-taking. — [Olaniyi](https://amb-abiodunolaniyi.com.ng/digital-marketplaces-cutting-out-the-middleman-fairly/)
- US local food e-commerce: Good Eggs closed every city except San Francisco in 2015 and laid off about 140 staff. Farmigo shut its consumer marketplace in 2016. Analysts said both took a "software-first" approach and underestimated how hard it is to scale perishable distribution and physical infrastructure. — [AgFunder News](https://agfundernews.com/farmigo-shut-operations-food-e-commerce-continues-attract-investment); [TechCrunch](https://techcrunch.com/2016/07/13/farmigo-shuts-down-its-online-farmers-market/); [HuffPost](https://www.huffpost.com/entry/slow-food-slow-growth-emo_b_11306234)
- UK direct-to-consumer: Farmdrop failed and left farmers owed large sums. Its suppliers later formed a collective. — [Farmers Weekly](https://www.fwi.co.uk/business/farmers-owed-large-sums-in-failure-of-food-retailer-farmdrop); [Wicked Leeks](https://wickedleeks.riverford.co.uk/news/ethical-business-farming-environment-ethics/farmdrop-suppliers-form-new-collective-after)
- Ninjacart's cutting of low-margin segments, and the profitability of its fulfilment unit, show that margins sit in particular service layers, not in raw produce trading. — [AgroSpectrum](https://agrospectrumindia.com/index.php/news/24/33159/ninjacarts-pivot-mirrors-broader-shake-up-in-indian-agritech.html)

### Inferences
- Disintermediation is the main structural risk for a listings-plus-negotiation design like Agriplex. Once a buyer and farmer have negotiated and met, the platform has to give a reason to come back. Defences: escrow and guaranteed payment, transport booking, quality and dispute resolution, credit or trade finance tied to on-platform transactions, reputation scores, and invoicing and record-keeping that FPOs need.
- Agriplex should stay asset-light (no inventory, no owned fleet). The transporter module should be a marketplace. It should not prepay transporters on credit terms the platform finances itself, which is the Kobo360 trap.
- Working capital is the hidden cost. If Agriplex offers "pay farmer immediately", it needs a balance-sheet partner such as an NBFC/bank or a securitisation route like Apollo's.

### Gaps
- No primary per-transaction unit economics (contribution margin per order, spoilage cost per kg, CAC/LTV) were found for any agri marketplace.
- No quantified study of off-platform leakage rates in agri marketplaces was found.

## 3. Case studies of failures and struggles: root causes

### Takeaway
The failures cluster into five causes: (1) growth funded by VC ahead of unit economics, with heavy assets (Twiga, Good Eggs); (2) working-capital mismatch (Kobo360); (3) weak monetisation of a large free farmer user base (WeFarm); (4) loss of focus, governance problems and the 2022-24 funding crunch (Gro Intelligence, Indigo); (5) outright fraud hidden by vanity metrics (eFishery). Regulatory shocks killed crowdfunding models (Farmcrowdy).

### Cited Findings
**Twiga Foods (Kenya, B2B fresh produce/FMCG to informal retailers)**
- Raised about $185m. Layoffs: about 1/3 of 850 permanent staff in 2023, 59 in 2024, and 300+ in May 2025 under "Project Easter". It shifted to an asset-light hybrid model, acquired distributors, and paused Nairobi operations for two months in June 2025. — [TechCabal May 2025](https://techcabal.com/2025/05/24/twiga-foods-creates-holdco-lays-off-over-300-staff/); [TechCabal 2023](https://techcabal.com/2023/08/20/twiga-foods-lays-off-283-employees/); [Khusoko](https://khusoko.com/2025/06/13/twiga-foods-pauses-nairobi-operations-amid-major-restructuring/)
- Former employees said the model did not prove scalable in Kenya and cited mismanagement in logistics and supply chain. — [TechCabal](https://techcabal.com/2025/05/24/twiga-foods-creates-holdco-lays-off-over-300-staff/)
- In 2026 its operating company (GT Flow, formerly Twiga Foods One) was placed under administration on about 17 August 2026, and the parent (Templar Field, formerly Twiga Foods Ltd) followed in September 2026. A creditor had petitioned in January 2026 to liquidate Twiga Tatu SEZ. Administration is not liquidation, and the outcome is not yet known. — [NextBillion](https://nextbillion.net/news/twiga-foods-enters-administration-after-years-of-financial-pressure/); [Tech-ish, 15 Sep 2026](https://tech-ish.com/2026/09/15/twiga-foods-templar-field-administration/); [Launch Base Africa, 14 Sep 2026](https://launchbaseafrica.com/2026/09/14/kenyan-agritech-giant-twiga-enters-statutory-administration-after-creditor-battles/)

**eFishery (Indonesia, aquaculture feeders plus feed/fish marketplace, unicorn)**
- A draft forensic report by FTI Consulting alleged revenue was inflated by about $600m in the nine months to September 2024, roughly 5x for three subsidiaries. The company claimed 400,000+ feeders; investigators reportedly believe the real number is about 24,000. Inflated records were allegedly kept in separate spreadsheets from about 2018, while the ERP showed actual figures. The co-founders were removed. — [DealStreetAsia](https://media.dealstreetasia.com/stories/efishery-forensic-audit-inflated-revenue-427198); [SCMP](https://www.scmp.com/news/asia/southeast-asia/article/3295771/indonesias-us14-billion-fish-start-faked-most-sales-report-claims); [Wikipedia](https://en.wikipedia.org/wiki/EFishery)
- Indonesian police separately named five suspects over fictitious supplier transactions, with losses of about IDR 39bn. — [DealStreetAsia](https://www.dealstreetasia.com/stories/efisherys-vendor-fraud-case-investigation-446411)

**WeFarm (Kenya/UK, SMS farmer Q&A network plus WeFarm Shop marketplace)**
- Raised about $30m and employed 120 people. The founder closed the company after investors would not back a fifth round (Sifted, June 2023). Wikipedia dates the closure to 2022, so sources conflict on the date. — [Sifted](https://sifted.eu/articles/how-to-close-a-company); [Wikipedia](https://www.wikipedia.org/wiki/WeFarm)
- The WeFarm Shop marketplace closed barely a year after launch. — [CIO Africa](https://cioafrica.co/agritech-start-up-wefarm-shop-closes-down)

**Gro Intelligence (Kenya/US, agri data and AI)**
- Shut down in mid-2024 after failing to secure financing; March 2024 emergency funds were not enough. The board replaced founder-CEO Sara Menker, senior executives left, and staff filed a WARN-Act lawsuit. Analysts point to a drift into bespoke consulting and no focused niche. — [Semafor](https://www.semafor.com/article/06/04/2024/kenyan-ai-data-gro-intelligence-startup-shuts-down); [AgFunder](https://agfundernews.com/breaking-ag-insights-platform-gro-intelligence-is-closing-down); [WeeTracker](https://weetracker.com/2024/06/02/why-gro-intelligence-shutdown)

**Kobo360 (Nigeria, freight/haulage marketplace including agri cargo)**
- Covered in section 2. Leadership churn: CEO Ciku Mugambi resigned in November 2024. Investors sold their stakes to co-founder Obi Ozor in 2025; IFC disputes that it sold. — [TechCabal Nov 2024](https://techcabal.com/2024/11/04/breaking-kobo360-ceo-ciku-mugambi-resigns-one-year-after-taking-the-reins/); [Daba Finance](https://dabafinance.com/en/news/kobo360-investors-exit-as-ex-ceo-buys-back-struggling-startup)

**Farmcrowdy (Nigeria, farm crowdfunding)**
- Left crowdfunding in March 2021 after regulatory pressure and market instability, and repositioned as a food value-chain and logistics business. African crowdfunding agritech problems continued with the collapse of a leading South African platform in 2026. — [WeeTracker May 2026](https://weetracker.com/2026/05/29/crowdfunding-agritech-collapses-africa/)

**India (Ninjacart, DeHaat)**
- Both cut loss-making segments. DeHaat's operating loss was about INR 207 Cr in FY25, and Ninjacart's was INR 256 Cr (see section 1). I found no reliable 2025-26 layoff figures in this search.

**Indigo Ag and Farmers Edge (US/Canada)**
- Indigo (grain marketplace and carbon) cut jobs and shrank after operational and technology mistakes, repeated strategy changes and rapid expansion. Farmers Edge was taken private at a small fraction of its IPO price. Cargill and ADM built their own online grain-marketing venues. Global agrifoodtech funding was US$15.6bn in 2023, about 50% lower year on year. — [Bloomberg, Jun 2024](https://www.bloomberg.com/news/articles/2024-06-12/farm-startups-bent-on-shaking-up-cargill-and-adm-are-floundering); [Farms.com](https://www.farms.com/news/how-a-billion-dollar-farm-tech-startup-stumbled-then-revamped-170787.aspx); [Bloomberg Línea](https://www.bloomberglinea.com/2024/06/13/startups-agricolas-empenadas-en-sacudir-a-cargill-y-adm-enfrentan-dificultades/)
- About 10 or more Kenya-based ventures have shut down since 2021, including WeFarm. iProcure was flagged as at risk. — [ImpactAlpha](https://impactalpha.com/kenyas-iprocure-used-by-1-million-farmers-may-be-next-african-startup-casualty-amid-funding-crunch/)

### Inferences
- Lesson from eFishery for Agriplex: build auditable GMV and active-user metrics from day one, reconcile them to payments data, and do not report registered farmers as active users.
- Lesson from WeFarm: a large free farmer community (similar to Agriplex's content and Q&A) does not on its own produce revenue. Monetisation has to be designed into the transaction and input flows early.
- Lesson from Gro: avoid drifting into custom consulting. Keep the AI/data features tied to the core transaction loop.

### Gaps
- I did not retrieve detailed founder post-mortems (for example Luni Libes on Twiga) or The Ken / Rest of World long-reads, which are paywalled or were not searched.
- No 2025-26 layoff figures for DeHaat or Ninjacart were found in this search.

## 4. Success factors: trust, payments/escrow, grading, offline agents, cooperatives, WhatsApp/USSD/vernacular UX, credit linkage

### Takeaway
What has worked is "phygital": digital rails combined with physical field networks (agro-dealers, village agents, DeHaat-style centres), money flows the platform controls (escrow, guaranteed payment, credit tied to the season), quality assurance, and UX built for the channels farmers already use (SMS, USSD, voice, WhatsApp, local language). Working through aggregators (FPOs, cooperatives) cuts acquisition and trust costs.

### Cited Findings
- Apollo serves farmers cheaply across the customer lifecycle through agro-dealer partners for last-mile delivery, AI underwriting, deposits used as commitment devices, and repayment timed to harvest. — [GSMA](https://www.gsma.com/solutions-and-impact/connectivity-for-good/mobile-for-development/programme/agritech/ai-driven-smallholder-farmer-lending-in-africa-insights-from-apollo-agriculture/); [FAO](https://agritechobservatory.review.fao.org/fr/apollo-agriculture)
- GSMA: PAYG and farming-as-a-service lower entry barriers and were the models that scaled. Digitising value-chain payments, as MTN and Tigo did for farmer payments in Ghana, creates a revenue line and transaction data. — [GSMA AgriTech Accelerator](https://www.gsma.com/solutions-and-impact/connectivity-for-good/mobile-for-development/gsma_resources/agritech-accelerator-lessons-from-scaling-digital-agriculture-services/); [GSMA Ghana report](https://www.gsma.com/subsaharanafrica/wp-content/uploads/2018/11/Opportunities-in-agricultural-value-chain-digitisation-Learnings-from-Ghana.pdf)
- A cooperative CEO quoted by Bloomberg said ideas need someone to carry them out on the farm. In other words, execution on the ground decides outcomes. — [Yahoo/Bloomberg](https://uk.finance.yahoo.com/news/farm-startups-bent-shaking-cargill-130000911.html)
- Twiga's 2025 model is "decentralised in operations … centralised in tech, BI and support". It relies on independent sales contractors and third-party logistics instead of in-house teams. — [TechCabal](https://techcabal.com/2025/05/24/twiga-foods-creates-holdco-lays-off-over-300-staff/)
- After Farmigo, its Bay Area operation was sold to a company using volunteer-managed pickup points. That is a community-hub model with low fixed costs. — [The Counter](https://thecounter.org/?p=3404)
- Farmdrop suppliers formed their own collective after the failure, a sign that producer groups can be the durable unit. — [Wicked Leeks](https://wickedleeks.riverford.co.uk/news/ethical-business-farming-environment-ethics/farmdrop-suppliers-form-new-collective-after)
- India: 4,724 FPOs and 2.73 lakh traders are registered on e-NAM, which makes FPOs a ready aggregation channel. — [PIB / e-NAM figures via search](https://pib.gov.in/PressReleasePage.aspx?PRID=2112409)

### Inferences
- Agriplex priorities: (1) escrow or guaranteed settlement through a licensed payment aggregator; (2) a simple grading standard with photo evidence, using the same computer-vision stack as the disease AI, plus dispute resolution; (3) onboarding led by FPOs and agents, with commissions for village agents; (4) WhatsApp/voice/vernacular interfaces and offline-tolerant app design; (5) credit linkage through partners tied to on-platform sales history.
- Ratings and reputation for farmers, buyers and transporters, along with transaction records, are the main defence against leakage.

### Gaps
- No rigorous academic studies quantifying the effect of WhatsApp/USSD channels on marketplace conversion or retention were retrieved.
- No specific escrow adoption data for agri marketplaces was found.

## 5. Adoption barriers among smallholder farmers

### Takeaway
The main barriers are low digital literacy, patchy rural connectivity, low trust in digital tools and counterparties, limited ability or willingness to pay, a preference for cash, and dependence on traders who supply credit. Even government platforms such as India's e-NAM see little use beyond local trade, because of procedural complexity and resistance from traders and commission agents.

### Cited Findings
- GSMA lists the barriers to direct monetisation and adoption as limited digital literacy, internet access, ability to pay, and how farmers perceive digital services. It also cites unreliable rural connectivity, low trust and awareness, and high B2P transaction fees. Low uptake of insurance was tied to weak value propositions. — [GSMA (search snippet)](https://www.gsma.com/solutions-and-impact/connectivity-for-good/mobile-for-development/programme/agritech/five-key-lessons-from-scaling-digital-agriculture-services/); [GSMA Field Focus Week '22](https://www.gsma.com/mobilefordevelopment/programme/agritech/field-focus-week-22-mitigating-barriers-to-scaling-key-agriculture-digitisation-use-cases/)
- e-NAM: farmers at the APMCs studied found the e-NAM trading method complicated and time-consuming, and traders and commission agents resisted the reforms. — [AgEcon Search (Venkatesh)](https://ageconsearch.umn.edu/record/320462/files/08-P%20Venkatesh.pdf); [AgEcon (Kaur et al.)](https://ageconsearch.umn.edu/record/358136/files/sciencedomain%2C%2BKaur39112021AJAEES74610.pdf)
- Traditional intermediaries persist largely because they provide working capital and credit. — [Aarushi Sharma, Substack](https://aarushisharma.substack.com/p/how-your-plate-is-being-innovated)
- RBI rules bar escrow accounts from being used for cash-on-delivery, so cash-based trades cannot pass through regulated escrow. — [Inc42](https://inc42.com/buzz/rbi-issues-new-master-directions-for-payment-aggregators)

### Inferences
- Agriplex must replace the credit and relationship role of the trader (or partner with traders as "power users") instead of assuming farmers will switch. Assisted onboarding by agents and FPOs matters more than self-serve app installs.

### Gaps
- No recent (2025-26) quantitative survey data on smartphone penetration or digital payment use among smallholders was retrieved in this search.

## 6. Regulatory considerations (India APMC/e-NAM, data protection, payments licensing)

### Takeaway
In India, agri marketing is a state subject. APMC rules, trader licensing and inter-state trade vary by state, and e-NAM inter-state trade is tiny. A private marketplace has to work with mandi and licence rules state by state. Since September 2025, RBI's Payment Aggregator Master Directions govern escrow and marketplace settlement. The DPDP Rules (notified 13 November 2025) bring full data-protection duties into force by about 13 May 2027.

### Cited Findings
- Agricultural marketing is a state subject; trading licences and inter-state trade are liberalised by state governments. As of February 2025, eight states had enabling provisions in their APMC Acts, and Tamil Nadu, Chhattisgarh and Andhra Pradesh do not prohibit inter-state trade. — [PIB](https://pib.gov.in/PressReleasePage.aspx?PRID=2112409)
- Inter-state trade on e-NAM reportedly fell 50% in FY25 to ₹21 Cr, from ₹42 Cr. The government cited logistics problems and launched e-NAM 2.0 to onboard logistics providers. — [Financial Express via Magzter](https://www.magzter.com/es/stories/newspaper/Financial-Express-Hyderabad/ENAM-REMAINS-LOCAL-INTERSTATE-TRADE-MINIMAL); [PIB](https://pib.gov.in/PressReleasePage.aspx?PRID=2112409)
- RBI Payment Aggregator Master Directions (15 September 2025) set three categories (PA-O, PA-P, PA-CB). Non-bank PAs had to apply by 31 December 2025 or wind down by 28 February 2026. Funds must sit in an escrow at a scheduled bank, generally settled T+1, and escrow cannot be used for COD. A "marketplace" is defined, and split settlement (commission to the marketplace, the rest to sellers) remains allowed only for selected merchants and cases. — [RBI Master Direction](https://www.rbi.org.in/Scripts/NotificationUser.aspx?Id=12896&Mode=0); [Inc42](https://inc42.com/buzz/rbi-issues-new-master-directions-for-payment-aggregators); [Mondaq](https://www.mondaq.com/india/financial-services/1681402/rbi-rewrites-the-payment-aggregator-rulebook)
- DPDP Rules 2025 were notified on 13 November 2025. Data Protection Board rules applied immediately, Consent Manager rules from about 13 November 2026, and core duties (notice, consent, data-principal rights, security, breach reporting) from about 13 May 2027. Sources disagree on whether the SPDI Rules 2011 continue in the meantime. — [YourStory](https://yourstory.com/2025/11/digital-personal-data-protection-dpdp-rules-2025-rollout-over-18-months); [Bar & Bench](https://www.barandbench.com/view-point/meity-notifies-final-digital-personal-data-protection-rules-2025); [Grant Thornton](https://www.grantthornton.in/en/insights/articles/dpdp-act-businesses-should-prepare-now-for-phased-obligations/)
- Crowdfunding/investment models face securities-regulator risk. Farmcrowdy left crowdfunding in 2021 under regulatory pressure. — [WeeTracker](https://weetracker.com/2026/05/29/crowdfunding-agritech-collapses-africa/)

### Inferences
- Agriplex should not hold buyer funds itself. It should use an RBI-authorised PA's escrow and split-settlement product, or a bank nodal account. Any credit has to come through RBI-regulated lenders (NBFC/bank) under digital lending norms.
- Farmer data (location, crop, income, photos for disease AI) is personal data under DPDP. Agriplex needs consent flows in local languages and purpose limitation by May 2027, and any data-monetisation plan must be consent-based.
- For produce trade, check state APMC rules on private markets and trader licences before onboarding buyers in each state. Integrating with e-NAM or ONDC could be an option.

### Gaps
- Not researched in depth: RBI Digital Lending Directions as they apply to agri credit referral, ONDC agri rules, and non-Indian regimes such as Kenya's Data Protection Act and CBK rules, and Nigeria's NDPA and CBN PSP licensing.
- No source clarified whether farmer payouts from a marketplace to unbanked or UPI-only farmers raise special PA compliance issues.
