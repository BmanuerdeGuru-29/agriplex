# 3D Elements in Modern Web UI (2025-2026): Techniques, Costs, Accessibility, Fit for Agriplex

Research date: 2026-11-27. Context: server-rendered PHP/HTML/CSS marketplace for Zimbabwean farmers on budget Android phones with expensive mobile data.

Note on sizes: bundlephobia figures below were fetched on 2026-11-27 from the bundlephobia API (`/api/size?package=...`). Bundlephobia reports the package's own minified + gzipped size and **excludes peer dependencies**, so "add-on" libraries (R3F, model-viewer) understate the true cost when three.js/React must also ship.

## CSS-only 3D (preserve-3d, perspective, rotateX/Y, card tilts, layered parallax, isometric)

### Takeaway
CSS 3D transforms cost zero download bytes and are long-supported, but performance depends on compositing: each promoted layer costs GPU memory, and overuse of `will-change` (or many 3D-transformed layers) can cause "layer explosion" that hurts exactly the low-memory phones Agriplex targets. Small, static or hover-only depth effects (shadows, slight tilt, isometric illustrations as images) are the safest form of 3D.

### Cited Findings
- web.dev guidance: animate only compositor-only properties (`transform`, `opacity`); every promoted layer "requires memory and management", so do not over-promote; on low-memory devices the cost of a layer can outweigh its benefit — [web.dev, Stick to compositor-only properties and manage layer count](https://web.dev/articles/stick-to-compositor-only-properties-and-manage-layer-count)
- MDN: `will-change` should be a last resort; excessive use "will result in excessive memory use" — [MDN will-change](https://developer.mozilla.org/en-US/docs/Web/CSS/will-change)
- W3C spec: a browser may decline to promote elements with `will-change: transform` when too many elements request it, to avoid exhausting GPU memory; a small number of persistent UI elements (e.g. a sidebar) is the appropriate use case — [W3C CSS Will Change Module Level 1](https://www.w3.org/TR/css-will-change/)
- Layer explosion is commonly caused by blanket selectors (e.g. `* { will-change: transform }`), with the browser keeping those layers resident in GPU memory — [loke.dev, The layer explosion & GPU memory](https://loke-dev-lokedevs-projects.vercel.app/blog/the-layer-explosion-gpu-memory)
- Case study: a small promoted element forced a larger overlapping neighbour into its own layer ("implicit compositing via overlap"); a ~600 KB hint cost ~5 MB of layer memory, visible only in DevTools' Layers panel — [DEV Community, "The will-change tax"](https://dev.to/ouvarov/the-will-change-tax-how-a-600-kb-transform-hint-cost-me-5-mb-n26)
- WCAG treats parallax scrolling as a typical non-essential animation that should be disableable — [W3C Understanding SC 2.3.3](https://www.w3.org/WAI/WCAG21/Understanding/animation-from-interactions)

### Inferences
- CSS 3D transforms (`perspective`, `transform-style: preserve-3d`, `rotateX/Y`) are baseline-supported in all evergreen browsers (long-standing; not re-verified on caniuse this session) — so browser support is not the constraint; GPU memory and jank on low-end phones are.
- JS-driven "3D tilt on mousemove" card effects have no hover on touch phones; on Android they either do nothing or must be wired to device orientation (extra JS, permission prompts, battery). For a phone-first farmer marketplace, a static CSS depth treatment (layered `box-shadow`, subtle gradient, `:active` press-down `translateY`) gives the "depth" look for ~0 bytes and no ongoing CPU.
- Isometric illustrations are best shipped as static SVG/WebP images rather than built from CSS 3D boxes (fewer layers, simpler DOM).
- Rule of thumb: apply `will-change` only immediately before an animation and remove it after; never on lists of product cards.

### Gaps
- No source found quantifying specifically how `transform-style: preserve-3d` affects layer count/memory vs. 2D transforms; would need DevTools Layers testing on a real budget Android device.
- caniuse/MDN support tables for 3D transforms not re-fetched this session.

## WebGL / Three.js / React Three Fiber / WebGPU (2025-2026)

### Takeaway
Real-time 3D is expensive for this audience: three.js alone is ~186 KB gzipped (v0.187.0, Nov 2026), before any models, textures, or React; R3F adds ~58 KB on top of three + React. WebGPU now ships in all four major engines (Nov 2025), but on Android only Chrome 121+ on Android 12+ with Qualcomm/ARM GPUs — so WebGL fallback remains mandatory and many budget phones get neither good WebGPU nor smooth WebGL.

### Cited Findings
- three.js v0.187.0: 742,263 bytes minified, **185,679 bytes gzipped** (~181 KiB) — [bundlephobia API, fetched 2026-11-27](https://bundlephobia.com/package/three)
- A single release (0.181.0) added ~8 KB gzipped; forum consensus is that three.js tree-shakes poorly, so bundle size depends heavily on the bundler — [three.js Discourse, 8kb gzipped size increase in 0.181.0](https://discourse.threejs.org/t/8kb-gzipped-size-increase-in-0-181-0-recommendation-on-tooling-to-analyze-package-size/87880); [three.js Discourse, What is the state of tree-shaking?](https://discourse.threejs.org/t/what-is-the-state-of-tree-shaking/33168)
- A 2026 agency comparison cites ~168 kB gzipped for three.js (methodology unverified; lower than bundlephobia's figure for 0.187.0) — [Utsubo, Three.js vs Babylon.js vs PlayCanvas (2026)](https://www.utsubo.com/blog/threejs-vs-babylonjs-vs-playcanvas-comparison)
- @react-three/fiber v9.8.2: 182,891 bytes minified, **57,672 bytes gzipped**, excluding peer deps (react, react-dom, three) — [bundlephobia API, fetched 2026-11-27](https://bundlephobia.com/package/@react-three/fiber)
- WebGPU status (web.dev, published 2025-11-25): Chrome/Edge since 113 on Windows/macOS/ChromeOS; **Android since Chrome 121, requires Android 12+ and Qualcomm or ARM GPUs**; Linux in progress. Firefox 141 on Windows, Firefox 145 on macOS Tahoe 26 ARM64; Firefox Linux, **Android** and Intel Macs "in progress". Safari 26 on macOS/iOS/iPadOS/visionOS 26. WebGPU is not simply a WebGL replacement — [web.dev, WebGPU is now supported in major browsers](https://web.dev/blog/webgpu-supported-major-browsers)
- TechSpot (c. Dec 2025) claimed all major browsers support WebGPU on Windows, Mac and Android — conflicts with web.dev on Firefox Android; web.dev is the more authoritative — [TechSpot](https://www.techspot.com/community/topics/webgpu-now-works-across-all-major-browsers-bringing-desktop-class-graphics-to-the-web.295622/)
- Performance-budget context: Alex Russell's 2024 baseline (P75 device + network) allows ~1.3 MiB compressed total for interactivity in 5 s, or **~730 KiB total with ≤365 KiB compressed JS for a 3 s target**; the gap between high-end and budget devices grew faster (252 points) than low-end chips improved (174 points) — [Infrequently Noted, The Performance Inequality Gap, 2024](https://infrequently.org/2024/01/performance-inequality-gap-2024/) (quoted via search summary; direct fetch failed this session); 2023 edition suggested ~150 KiB HTML/CSS/fonts + ~300-350 KiB JS — [Infrequently Noted, 2023](https://infrequently.org/2022/12/performance-baseline-2023)

### Inferences
- three.js alone (~181 KiB gz) consumes roughly half of Russell's 3-second-target JS budget (365 KiB) before any app code, models or textures; three + React (~45 KB gz for react-dom, not measured here) + R3F would approach or exceed it. For a server-rendered PHP site with little JS today, adding WebGL is a step change in page weight and main-thread parse/compile time.
- Many budget Android phones in Zimbabwe likely run Android versions/GPUs (e.g. older Mali/PowerVR/Unisoc) outside Chrome's WebGPU allowlist, so WebGPU should be treated as progressive enhancement only; three.js's WebGPURenderer is designed to fall back to WebGL 2 (behaviour not re-verified this session).
- Fallback strategy for any WebGL feature: render a static poster image server-side, load the 3D script only on explicit user tap ("View in 3D"), feature-detect WebGL/WebGPU, and skip entirely when `navigator.connection.saveData` is true or `prefers-reduced-motion: reduce` is set.
- Continuous render loops (requestAnimationFrame at 60 fps) keep the GPU busy and drain battery; render-on-demand (only when the camera/model changes) is the standard mitigation.

### Gaps
- No 2025-2026 measured data found on WebGL frame rates or battery drain on specific low-end Android devices (e.g. Android Go / 2-3 GB RAM phones common in Southern Africa).
- No updated 2025/2026 edition of the Performance Inequality Gap located; 2024 numbers used.
- three.js WebGPURenderer fallback behaviour and size not verified this session.

## Spline embeds and runtime; Google `<model-viewer>`

### Takeaway
Spline is the heaviest option: `@splinetool/runtime` is ~282 KB gzipped (v2.0.224) plus the `.splinecode` scene file, and it has a reputation for hurting PageSpeed unless lazy-loaded. `<model-viewer>` is the most "web-native" real-time option (poster images, lazy reveal, AR), at ~73 KB gzipped for the package itself (three.js is a separate dependency in current versions, so real cost is larger), with Draco (>100 KB decoder) or meshopt compression for models.

### Cited Findings
- @splinetool/runtime v2.0.224: 1,002,854 bytes minified, **282,192 bytes gzipped** — [bundlephobia API, fetched 2026-11-27](https://bundlephobia.com/package/@splinetool/runtime)
- Spline exports need both `runtime.js` and a `scene.splinecode` file — [Envato Tuts+, How to optimize Spline 3D scenes for speed and Core Web Vitals](https://webdesign.tutsplus.com/how-to-optimize-spline-3d-scenes-for-speed-and-core-web-vitals--cms-108749a)
- Spline's own docs: use the Performance Panel (export size, loading score), compress textures (sometimes "4x smaller" files), reduce objects/materials, animate Scale rather than Size, use "Performance" geometry quality, and keep to **one or two embeds per page** — [Spline Docs, How to optimize your scene](https://docs.spline.design/doc/how-to-optimize-your-scene/doczPMIye7Ko)
- Spline changelog (2025) reports loading-speed and scene-performance improvements for exports — [Spline updates, Performance optimization update](https://updates.spline.design/changelog/performance-optimization-update)
- Case study: a site with Spline scenes had >6 s initial load; the fix was lazy-loading with static placeholders and reserved container height (to avoid CLS); Lighthouse went from ~30 to ~90 — [DEV Community, lazy loading Spline assets](https://dev.to/tolumen/optimizing-web-performance-how-lazy-loading-spline-assets-took-our-build-from-30-to-90-in-4ne2)
- Webflow users report the Spline element hangs page load and hurts PageSpeed; Safari noticeably slower than Chromium/Firefox in one user's tests — [Webflow forum, Spline has a bad effect on pagespeed](https://discourse.webflow.com/t/spline-has-a-bad-effect-on-pagespeed-issue/259849/1)
- @google/model-viewer v4.4.0: 236,979 bytes minified, **73,409 bytes gzipped** (bundlephobia excludes peer deps; three.js is a dependency, so total is higher) — [bundlephobia API, fetched 2026-11-27](https://bundlephobia.com/package/@google/model-viewer)
- model-viewer docs: Draco decoder is "pretty large (more than 100KB)", so only use Draco when the model savings exceed the decoder size; it loads on demand from a Google CDN by default. Meshopt requires an opt-in decoder (`meshoptDecoderLocation`) — [modelviewer.dev, Loading examples](https://modelviewer.dev/examples/loading/)
- model-viewer `loading` attribute: `auto` = `lazy` (load when near viewport); `reveal="interaction"` keeps the poster until the user interacts — [model-viewer source, loading.ts](https://cdn.jsdelivr.net/npm/model-viewer-module@1.12.1/src/features/loading.ts)
- model-viewer Lighthouse examples: loading `model-viewer.min.js` immediately hurts Lighthouse scores because the JS takes time to parse; recommended pattern is a poster image shown first and the library lazy-loaded — [modelviewer.dev Lighthouse example](https://modelviewer.dev/examples/lighthouse.html); [modelviewer.dev Lighthouse example 2](https://modelviewer.dev/examples/lighthouse2.html)
- Cloud Four's `<lite-model-viewer>` (~1.4 KB compressed) shows a poster and injects the full `<model-viewer>` only on click — [npm @cloudfour/lite-model-viewer](https://www.npmjs.com/package/@cloudfour/lite-model-viewer); [Cloud Four, How to embed 3D models on the web](https://cloudfour.com/thinks/how-to-embed-3d-models-on-the-web/)
- Meshopt example (different viewer, egjs-view3d): 30.1 MB model reduced to 3.5 MB — [egjs-view3d Meshopt docs](https://naver.github.io/egjs-view3d/docs/tutorials/Compression/Meshopt)
- web.dev overview of `<model-viewer>` (glTF/GLB display, AR) — [web.dev, The model-viewer web component](https://web.dev/model-viewer/)

### Inferences
- For Agriplex, if 3D is ever used (e.g. a tractor/equipment listing), the only defensible pattern is the "facade": a static WebP/AVIF poster rendered server-side, with a "View in 3D / AR" button that injects model-viewer on tap. Users who never tap pay ~1.4 KB.
- Spline's ~282 KB gz runtime plus scene file makes it unsuitable as a decorative hero for this audience; its value is design speed, not runtime efficiency.
- Model optimisation stack: glTF/GLB + meshopt (smaller decoder than Draco) + KTX2/Basis or WebP textures; keep model files in the low hundreds of KB.

### Gaps
- modelviewer.dev loading page fetch failed this session; AR modes (`ar-modes="webxr scene-viewer quick-look"`) and exact decoder sizes for meshopt/KTX2 not verified here.
- Exact total transfer for a minimal model-viewer page (including three.js) not measured.

## Lightweight alternatives (pre-rendered images/video, Lottie, SVG depth, "3D icon" styles)

### Takeaway
Pre-rendered 3D (a WebP/AVIF still or 3D-style icon) delivers the visual "3D look" for a few KB to tens of KB with no runtime JS; Lottie costs ~77 KB gz for the lottie-web player plus JSON per animation; short video loops are byte-heavy and should be avoided on metered data.

### Cited Findings
- lottie-web v5.13.0: 305,885 bytes minified, **76,789 bytes gzipped** (player only; each animation JSON is extra) — [bundlephobia API, fetched 2026-11-27](https://bundlephobia.com/package/lottie-web)
- Guidance for JS animations (GSAP, Framer Motion, Lottie): check `window.matchMedia('(prefers-reduced-motion: reduce)')` and skip or replace with an instant state change; gate autoplay background video on `prefers-reduced-motion: no-preference` or ship a static poster by default — summarised from accessibility guides in [specification.website, Reduced motion](https://specification.website/spec/accessibility/reduced-motion/)

### Inferences
- Byte-cost ladder (approximate, per page, first view): CSS shadows/gradients ≈ 0 KB → inline SVG icon with depth gradients ≈ 1-5 KB → 3D-rendered icon as WebP/AVIF ≈ 5-30 KB each → Lottie ≈ 77 KB player + 10-100 KB JSON → model-viewer + three.js ≈ 250 KB+ JS plus model → Spline ≈ 282 KB runtime plus scene. (Image/SVG/JSON ranges are typical estimates, not sourced measurements.)
- "3D icon" / claymorphism illustration styles (rendered in Blender/Spline, exported as stills) give the modern 2025-2026 look at image cost; a single sprite or a few small AVIFs with WebP fallback via `<picture>` fit a server-rendered PHP stack with no build step.
- SVG `feDropShadow`/layered shapes add depth cheaply, but SVG filters can be costly to repaint when animated; keep them static.

### Gaps
- No authoritative 2025-2026 benchmark found comparing bytes/CPU of pre-rendered 3D images vs. real-time 3D for the same asset.
- Did not find data on AVIF decode support/cost on older Android WebView versions (WebP is the safer universal fallback; not verified this session).

## Accessibility (motion, reduced motion, keyboard/screen-reader access to canvas)

### Takeaway
3D motion (parallax, auto-rotation, tilt) is a vestibular trigger; honour `prefers-reduced-motion`, avoid auto-rotating content, and remember `<canvas>`/WebGL content is opaque to screen readers, so every 3D view needs a text/image equivalent and keyboard-operable controls.

### Cited Findings
- WCAG 2.1+ SC 2.3.3 Animation from Interactions (Level AAA): motion triggered by interaction must be disableable unless essential; vestibular reactions include distraction, dizziness, headaches and nausea; parallax is cited as typically non-essential — [W3C Understanding SC 2.3.3](https://www.w3.org/WAI/WCAG21/Understanding/animation-from-interactions)
- W3C Technique C39: using the CSS `prefers-reduced-motion` media query is a sufficient technique — [W3C WCAG 2.2 Technique C39](https://www.w3.org/WAI/WCAG22/Techniques/css/C39)
- Deque recommends an on-page toggle to disable parallax in addition to the media query — [Deque University, 2.3.3](https://dequeuniversity.com/resources/wcag2.1/2.3.3-animations-from-interactions)
- NHS checklist treats "animation respects reduce-motion settings" as a required check — [NHS accessibility checklist 2.3.3](https://nhsuk.github.io/accessibility-checklist/pages/2.3.3-animation-respects-reduce-motion-settings)

### Inferences
- For WebGL/Spline canvases: provide `alt`-like text (e.g. model-viewer's `alt` attribute; `role="img"` + `aria-label` on a canvas wrapper), a static image fallback, and the key product facts in HTML text — the 3D view must never be the only source of information (price, condition, dimensions).
- Low-literacy and older users (relevant to rural farmers) generally benefit from predictable, static UI; motion-heavy 3D adds cognitive load. (Inference; no farmer-specific study found.)
- Low-cost pattern: wrap all transitions in `@media (prefers-reduced-motion: no-preference) { ... }` so motion is opt-in by default.

### Gaps
- No 2025-2026 source found testing screen-reader behaviour of Spline embeds specifically.
- WCAG 2.3.3 is AAA; no source found on legal requirements in Zimbabwe.

## When 3D adds value vs. hurts; emerging-markets (Zimbabwe) constraints

### Takeaway
3D earns its cost for product visualisation where shape/size matters and users opt in (equipment, machinery), not for decoration in task-focused flows. Zimbabwe has among the world's most expensive mobile data (Cable.co.uk-based figure: US$43.75/GB, ranked most expensive of 237 territories, reported Oct 2026; regulator disputes with ~US$3.21/GB), so every 100 KB of 3D runtime is a real cost to users.

### Cited Findings
- Cable.co.uk Worldwide Mobile Data Pricing (as reported Oct 2026): Zimbabwe **US$43.75 per GB**, #1 most expensive of 237 territories; South Africa $1.81/GB; Zambia $8.01/GB; sub-Saharan average $3.31/GB; most Zimbabweans buy ~$1 daily bundles, which inflate per-GB cost; attributed to hyperinflation/USD pricing — [Les Afriques, The real price of data in Africa (2 Oct 2026)](https://lesafriques.com/en/2026/10/the-real-price-of-data-in-africa-ranking-of-53-countries-0-38-to-43-75-per-gb/) (secondary source; Cable.co.uk edition year not named)
- Cable.co.uk 2023: Zimbabwe highest average 1 GB price at US$75.20 — [ITWeb Africa, Zimbabwe the most expensive for mobile data](https://itweb.africa/article/zimbabwe-the-most-expensive-for-mobile-data/kYbe97XD3jo7AWpG)
- POTRAZ (regulator) disputed Cable's findings, citing an average ~US$3.21/GB; Econet raised data prices ~100% (late 2023), with 1 GB averaging ~$3.54 — figures from search summaries of [Context News, Zimbabwe's surging internet costs](https://www.context.news/digital-divides/zimbabwes-surging-internet-costs-wreak-havoc-on-small-businesses) and [ITWeb Africa](https://itweb.africa/content/G98Yd7LYbYEMX2PD) (methods differ; not directly comparable)
- A4AI affordability target: 1 GB should cost ≤2% of average monthly income — [MISA Zimbabwe, Affordability test](https://zimbabwe.misa.org/2018/07/02/affordability-test-internet-access-zimbabwe)
- Performance budget for P75 devices/networks: ≤~730 KiB total, ≤365 KiB compressed JS for 3 s interactivity (2024) — [Infrequently Noted, 2024](https://infrequently.org/2024/01/performance-inequality-gap-2024/)
- Spline docs themselves recommend limiting to one or two embeds per page — [Spline Docs](https://docs.spline.design/doc/how-to-optimize-your-scene/doczPMIye7Ko)

### Inferences
- Rough cost to user: at the disputed range of US$3.21-43.75/GB, three.js alone (~0.18 MB) costs ~US$0.0006-0.008 per uncached load; a Spline runtime + 1-2 MB scene ≈ US$0.004-0.10 per view. Small per view, but repeated across sessions and against ~$1/day bundles it is material, and it is pure overhead for a farmer trying to list maize or check prices.
- Adds value: optional "View in 3D/AR" for high-value equipment listings (tractors, irrigation pumps) where buyers cannot inspect in person; onboarding/marketing landing page viewed once on Wi-Fi.
- Hurts: listing/search/checkout/messaging flows (task-focused), any auto-loading hero, pages used on 2G/3G or with Data Saver on, devices with ≤3 GB RAM.
- Recommended for Agriplex: (1) CSS-only depth (shadows, layered cards, subtle press states) everywhere; (2) pre-rendered 3D-style icons/illustrations as small WebP/AVIF/SVG; (3) real-time 3D only behind an explicit tap, via a lite facade, skipped under Save-Data and reduced-motion; (4) no Spline/three.js on core pages.

### Gaps
- No primary 2025-2026 Cable.co.uk page for Zimbabwe fetched; figures above are secondary reports and conflict with the regulator.
- No GSMA/A4AI 2025-2026 data found on device classes (RAM, Android version, GPU) in Zimbabwe specifically, nor CrUX/Core Web Vitals data for Zimbabwean users.
- No case study found of a 3D feature on an African agri/e-commerce marketplace.
