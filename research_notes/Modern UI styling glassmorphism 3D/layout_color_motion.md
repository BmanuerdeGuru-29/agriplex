# Modern Web UI Layout, Colour and Motion Techniques (2025-2026)

Research date: 2026-11-27. Context: server-rendered PHP multi-page marketplace, Zimbabwean farmers, budget Android phones, expensive mobile data. Many caniuse snapshots seen during research were stale or contradicted vendor posts. Where they disagree, both are cited. Recheck caniuse or MDN before shipping.

## 1. Bento grid layouts (CSS Grid, subgrid, container queries)

### Takeaway
A bento grid is a plain CSS Grid pattern: tiles of mixed size, built with `grid-template-areas` or span rules. Subgrid and size container queries let tiles line up and adapt to their own width with no JS. Both have been Baseline since 2023, so they are safe for a progressive-enhancement build. The main risks are reading order and accessibility, and layouts that "look great on desktop" but break on phones. On small screens the grid should collapse to a single column in source order.

### Cited Findings
- Subgrid (Baseline 2023) lets nested grids reuse the parent grid's tracks. The Baseline 2023 post cites Chrome 117 as the last engine to ship it. — [web.dev Baseline 2023](https://web.dev/blog/baseline2023)
- Size container queries (Baseline 2023) let you style a component by its own size instead of the viewport. A 2026 roundup gives Chrome 105, Safari 16 and Firefox 110, and says the feature has been Baseline Widely available since August 2025. — [web.dev Baseline 2023](https://web.dev/blog/baseline2023); [flaviocopes, 12 CSS features you can use today](https://flaviocopes.com/modern-css-features/)
- The same roundup says subgrid became Baseline Widely available in June 2026. I couldn't confirm this date elsewhere (see Inferences). — [flaviocopes](https://flaviocopes.com/modern-css-features/)
- State of CSS 2025: subgrid is the 2nd most-loved CSS feature, and `:has()` is both the most used and the most loved, with 80% of respondents having used it. — [State of CSS 2025, features](https://2025.stateofcss.com/en-US/features/)
- Container style queries (`@container style(...)`) are an Interop 2026 focus area, which means cross-browser style-query support was still being finished in 2026. — [web.dev Interop 2026, Feb 12 2026](https://web.dev/blog/interop-2026)
- Critiques:
  - A commenter calls screen-reader navigation of non-linear tile layouts the biggest pitfall: "If done right, it's fine; if done poorly, it's an A11y nightmare." — [WebDesignerDepot, Bento UI](https://webdesignerdepot.com/what-is-the-bento-ui-trend-and-how-can-you-get-started)
  - Many experts argue the bento trend has already peaked. — [WebDesignerDepot](https://webdesignerdepot.com/what-is-the-bento-ui-trend-and-how-can-you-get-started)
  - A vendor guide offers tips to keep bento layouts from looking "like a dashboard". — [B12 guide](https://www.b12.io/resource-center/website-design/web-design-guide-bento-grids-and-kinetic-typography/)
  - Another warns that a grid that looks great on desktop can be a "hot mess on a phone". — [LogRocket, bento grids UX](https://blog.logrocket.com/ux-design/bento-grids-ux/)
- Supporters' case: each message gets one tile and white space carries the hierarchy, and tiles map well onto component libraries. Most such sources are vendor or trend blogs, and one "42% adoption" statistic had no verifiable methodology. — [freeCodeCamp, bento grids](https://www.freecodecamp.org/news/bento-grids-in-web-design/); [Netguru trends 2026](https://www.netguru.com/blog/top-web-design-trends)

### Inferences
- Recommended zero-JS pattern (standard CSS, not from a single source):
  - Mobile-first single-column grid in DOM order.
  - At a min-width media query or `@container`, switch to `grid-template-columns: repeat(auto-fit, minmax(…, 1fr))` or named `grid-template-areas`, with featured tiles spanning 2 columns or rows.
  - Use `subgrid` inside tiles so headings, prices and buttons line up across cards. Older browsers get a working stacked layout.
- Never reorder visually with `order` or areas in ways that differ from DOM order. This keeps keyboard and screen-reader order intact.
- Subgrid timing: Chrome 117 shipped in September 2023, so the usual 30-month Baseline rule puts "widely available" around March 2026. That makes the June 2026 date from the roundup questionable. Either way, by late 2026 subgrid is safe with a fallback.
- For a marketplace, bento suits a home or dashboard page (categories, prices, weather, orders). Product listing pages should stay uniform, scannable grids or lists.

### Gaps
- I found no reliable usage data for bento layouts in African or low-end-device markets.
- I did not find a primary source giving subgrid's exact "Widely available" date.

## 2. Aurora / mesh gradients (radial/conic gradients, blur, @property, color-mix, OKLCH)

### Takeaway
Aurora and mesh backgrounds can be done in a few hundred bytes of CSS: stacked `radial-gradient()`s, an optional `conic-gradient()`, OKLCH stops, and `color-mix()`. That is far smaller than a hero image. `@property` makes the gradient positions or colours animatable, and has been Baseline since July 2024. The cost is at runtime rather than in bytes:
- animating gradient custom properties repaints every frame;
- big `filter: blur()` layers scale in cost with radius and layer size.

On budget phones, use static gradients, or animate only `transform` or `opacity` on a pre-blurred layer, and disable motion under reduced-motion.

### Cited Findings
- `@property` became Baseline Newly available on July 9, 2024, when Firefox 128 shipped it (post dated July 12, 2024). Registering a typed custom property lets it be animated inside gradients. web.dev's demo is a card with two radial gradients shifting colour on different timelines. — [web.dev @property baseline](https://web.dev/blog/at-property-baseline); [MDN @property](https://developer.mozilla.org/docs/Web/CSS/Reference/At-rules/@property)
- Colour functions:
  - `oklch()` and the other CSS Color 4 functions are Baseline 2023, with Chrome 111, Edge 111, Firefox 113 and Safari 15 listed. — [web.dev Baseline 2023](https://web.dev/blog/baseline2023)
  - `color-mix()` mixes colours in any colour space. web.dev gives "Newly available April 2023 / Widely available October 2025". — [web.dev Baseline 2023](https://web.dev/blog/baseline2023); [web.dev What's new IO 2024](https://web.dev/blog/new-in-the-web-io2024)
  - A 2026 roundup says both `oklch()` and `color-mix()` have been Widely available since November 2025, and that `color-mix()` needs Safari 16.2. This conflicts slightly with the October 2025 date. — [flaviocopes](https://flaviocopes.com/modern-css-features/)
- `light-dark()` had the largest year-over-year awareness increase in State of CSS 2025. This is useful for theming gradients in dark mode. — [State of CSS 2025](https://2025.stateofcss.com/en-US/features/)
- `contrast-color()`, which picks a colour with guaranteed contrast against a given colour, is an Interop 2026 focus area. Treat it as not yet dependable. — [web.dev Interop 2026](https://web.dev/blog/interop-2026)
- Blur cost: blur filters are hardware accelerated "but not free". Their cost rises with blur radius and layer size. — [Motion, web animation performance tier list](https://motion.dev/blog/web-animation-performance-tier-list) (third-party library vendor)
- Paint cost: web.dev's guidance is to animate only `opacity` and `transform` where possible, so the work stays in the compositing stage. Animating other properties triggers layout and/or paint. — [web.dev, How to create high-performance CSS animations](https://web.dev/articles/animations-guide); [web.dev Animations and performance](https://web.dev/articles/animations-and-performance)

### Inferences
- Byte cost: a 3–4 layer `radial-gradient` background is about 200–500 bytes of CSS, compressible and cacheable with the stylesheet. Even a well-compressed hero WebP or AVIF image typically weighs tens of KB. This is a strong win for data-sensitive users. (Estimate from general knowledge, not measured here.)
- Animating a `@property`-registered colour or angle inside a gradient forces a repaint of the gradient's area every frame. It is not compositor-only. Avoid it on large backgrounds on low-end Android.
- Cheaper alternative for movement:
  - Put the gradient on an oversized pseudo-element and animate its `transform` (translate or rotate) slowly.
  - Or crossfade two static gradient layers with `opacity`.
- Pre-blur rather than live-blur. Soft radial gradients with transparent stops already look "blurred" without `filter: blur()`. If you do use blur, apply it to a small, static, non-animated layer.
- Wrap any gradient animation in `@media (prefers-reduced-motion: no-preference)`. Consider also pausing it for `prefers-reduced-data` where supported (support for that is limited; not verified here).
- OKLCH gives perceptually even gradients without the muddy mid-tones of sRGB. Use `linear-gradient(in oklch, …)` interpolation. Old browsers ignore the declaration, so give an sRGB fallback declaration first.

### Gaps
- I found no measured benchmark of animated mesh gradients on specific budget Android SoCs (for example Unisoc or low-end MediaTek).
- Support for `prefers-reduced-data` was not verified in this pass.

## 3. Depth and layering (elevation, shadows, stacking, borders)

### Takeaway
Modern elevation uses a small, fixed set of levels. In light mode, each level is drawn with layered, slightly tinted box-shadows. In dark mode, depth comes from tonal surface colour, because shadows are nearly invisible there. Material 3 formalises this with tone-based surface containers. Linear- and Vercel-style UIs lean on 1px low-contrast borders plus very subtle shadows. Static shadows are cheap enough. Animating `box-shadow` is not: animate the `opacity` of a pseudo-element that carries the shadow instead.

### Cited Findings
- Material 3 tone-based surfaces: surface at elevation +1 maps to Surface Container Low, +2 to Surface Container, and +3 to Surface Container High. Depth is expressed through colour tone, not only shadow. — [Material Design blog, Tone-based surface color in M3, Mar 23 2023](https://material.io/blog/tone-based-surface-color-m3)
- Material's elevation system is "deliberately limited to just a handful of levels". — [Material Web elevation docs](https://github.com/material-components/material-web/blob/main/docs/components/elevation.md)
- A third-party Compose reference says M3 uses six tokens, level0 (0dp) to level5 (12dp), each mapping to a shadow plus a tonal overlay. This is secondary; confirm against m3.material.io. — [Elevation Tokens wiki](https://skill-wiki.github.io/atom/android-compose/rule-elevation-tokens)
- Shadows convey surface edges, overlap and degree of elevation. Surface colour differences convey edges and overlap, but not the degree of elevation. (Material 2-era guidance, older, ~2018-2021.) — [Material 2 elevation](https://m2.material.io/go/design-elevation)
- Layered shadows technique: stack several shadows with increasing offset and blur, and decrease alpha per layer, for smoother, more realistic shadows. — [Tobias Ahlin, Smoother & sharper shadows](https://tobiasahlin.com/blog/layered-smooth-box-shadows/)
- Josh Comeau's companion approach (article Sept 2021, updated April 2026):
  - Keep a consistent light source, so offsets point the same way at every elevation.
  - Tint shadows with the background hue.
  - His Shadow Palette Generator outputs CSS variables for low, medium and high elevation.
  — [Josh Comeau, Designing Beautiful Shadows](https://www.joshwcomeau.com/css/designing-shadows); [Shadow Palette Generator](https://www.joshwcomeau.com/css/introducing-shadow-palette-generator/)
- Shadow animation cost: `box-shadow` animation skips layout but needs potentially expensive paint each frame. Blur-based effects like shadows take longer to paint. — [web.dev Animations and performance](https://web.dev/articles/animations-and-performance); [Motion performance docs](https://motion.dev/docs/performance)
- `filter: drop-shadow()` can be composited in Chrome and Firefox. The Motion library recommends animating it instead of `box-shadow`, but acceleration varies by browser. web.dev's own guide only endorses `transform` and `opacity`. — [Motion docs](https://motion.dev/docs/performance)

### Inferences
- Recommended token set: 3–4 levels as CSS custom properties, for example `--shadow-1`, `--shadow-2`, `--shadow-3`. Each is 2–3 layered shadows tinted from the brand hue with `color-mix(in oklch, var(--brand) 20%, transparent)`.
- Pair each level with a surface colour token so dark mode can drop the shadows and lift surfaces with `light-dark()`.
- "Linear/Vercel-style" depth means:
  - `border: 1px solid` in a low-alpha foreground colour;
  - near-flat backgrounds;
  - shadow used only for overlays (menus, dialogs).

  This is the cheapest and most legible style for low-end devices and bright outdoor sunlight. (Inference from common practice. No primary Linear or Vercel design-system doc was fetched.)
- Stacking:
  - Popovers and `<dialog>` render in the browser top layer, which removes most z-index wars.
  - Keep a small z-index scale (base, sticky header, overlay) for everything else.
  - Note that `transform`, `opacity < 1`, `filter` and `isolation: isolate` create new stacking contexts.
- Hover lift: put the larger shadow on `::after` with `opacity: 0`, and transition `opacity` together with `transform: translateY(-2px)`. Do not transition `box-shadow` directly.

### Gaps
- I could not fetch the official m3.material.io elevation page; the dp values above are from a secondary source.
- I found no primary Apple HIG, Linear or Vercel (Geist) elevation documentation in this pass.

## 4. Micro-interactions (:has(), transitions, popover, anchor positioning, @starting-style)

### Takeaway
Most micro-interactions can now be built zero-JS:
- `:hover`, `:active` and `:focus-visible` states;
- `:has()` for parent or sibling-aware styling (form validation, selected cards);
- the declarative `popover` attribute for menus and tooltips;
- `@starting-style` plus `transition-behavior: allow-discrete` for animating entry from `display: none`.

`:has()`, popover and `@starting-style` are all Baseline. Anchor positioning reached all engines in early 2026 but still has edge-case gaps (Interop 2026), so use it with a fallback position.

### Cited Findings
- `@starting-style` and `transition-behavior: allow-discrete` became Baseline Newly available with Firefox 129 (post Aug 8, 2024). Support: Chrome 117, Edge 117, Firefox 129, Safari 17.4. — [web.dev, Now in Baseline: animating entry effects](https://web.dev/blog/baseline-entry-animations); [MDN @starting-style](https://developer.mozilla.org/docs/Web/CSS/Reference/At-rules/@starting-style)
- Popovers start from `display: none`. Entry transitions need a starting state in `@starting-style`, plus `display` and `overlay` listed in the transition with `allow-discrete`. `::backdrop` needs its own `@starting-style` block. — [MDN transition-behavior](https://developer.mozilla.org/docs/Web/CSS/transition-behavior)
- Write `transition-behavior: allow-discrete` after the `transition` shorthand, or the shorthand resets it. Chrome also suggests disabling transforms and shortening durations under `prefers-reduced-motion`. — [Chrome, Animate elements to and from top layer](https://developer.chrome.com/docs/modern-web-guidance/guides/ui-behaviors/animate-to-from-top-layer)
- Anchor positioning support:
  - Firefox 147 (January 2026) made it Baseline Newly available. web.dev lists Chrome 125, Edge 125, Firefox 147 and Safari 26. — [web.dev New to the web platform in January 2026](https://web.dev/blog/web-platform-01-2026)
  - Caniuse lists Firefox 147–150 and Safari 26.0–26.6 as only partial. — [caniuse anchor positioning](https://caniuse.com/css-anchor-positioning)
  - Adobe's tracker still called it "Limited" in its tracking. — [Adobe shadow-dom-css](https://shadow-dom-css.adobe.com/features/anchor-positioning)
- Anchor positioning is an Interop 2026 focus area, but only with the 2025 test set. Mozilla says the 2026 work targets edge cases. — [web.dev Interop 2026](https://web.dev/blog/interop-2026); [Mozilla Hacks, Launching Interop 2026](https://hacks.mozilla.org/2026/02/launching-interop-2026/)
- State of CSS 2025:
  - Anchor positioning showed a −12% drop-off, which the survey suggests may mean the API is less user-friendly than expected.
  - `:has()` is the most used and most loved feature.
  - Browser support remains the top pain point.
  — [State of CSS 2025](https://2025.stateofcss.com/en-US/features/)
- "Dialogs and popovers" is an Interop 2026 area. It covers `<dialog closedby>`, the `:open` pseudo-class and `popover="hint"`. Those sub-features are newer and less reliable than the base `popover` attribute. — [web.dev Interop 2026](https://web.dev/blog/interop-2026)
- Transitions should stick to `transform` and `opacity` to stay on the compositor. — [web.dev animations guide](https://web.dev/articles/animations-guide)

### Inferences
- Zero-JS patterns for a PHP marketplace:
  - `<button popovertarget="m">` with `<div id="m" popover>` for filter or sort menus.
  - `.card:has(input:checked)` for selectable product or option cards.
  - `form:has(:user-invalid)` to show error summaries.
  - `details/summary` for accordions.
  - Press feedback: `:active { transform: scale(.97) }` with a ~100ms transition.
- Without anchor positioning, a popover is still usable because UA default styles centre it. So `position-anchor` and `position-area` are pure enhancement. Also add `position-try-fallbacks` so menus flip near screen edges.
- Use `:focus-visible` rather than `:focus` for rings, so taps do not show rings but keyboard and switch users always do.
- Keep micro-interaction durations at about 100–200ms. On touch devices, wrap `:hover` effects in `@media (hover: hover)` to avoid sticky hover states on Android.

### Gaps
- I did not verify `:has()` invalidation performance on huge DOMs. Reports suggest broad `:has()` selectors on large pages can be costly, but I found no primary 2025-26 measurement.
- I did not check Samsung Internet's version mapping for these features.

## 5. Scroll-driven animations (animation-timeline: scroll() / view())

### Takeaway
As of late 2026 all three engines ship CSS scroll-driven animations:
- Chrome and Edge 115 (2023);
- Safari 26 (2025);
- Firefox 159, on by default (October 2026).

That makes them Baseline Newly available in October 2026. They run with minimal main-thread involvement and stay smooth under JS load, provided only compositor-friendly properties are animated. Anyone on an older browser simply sees static content, so always build with `@supports (animation-timeline: view())` and reduced-motion guards.

### Cited Findings
- Firefox 159 enabled scroll-driven animations by default. With Chrome and Safari already supporting them, they are now Baseline Newly available (post Oct 29, 2026). — [web.dev, New to the web platform in October 2026](https://web.dev/blog/web-platform-10-2026)
- Mozilla's intent-to-ship says the feature is on by default on all platforms as of Fx159. — [Mozilla dev-platform, Intent to Ship: Scroll-driven Animations](https://groups.google.com/a/mozilla.org/g/dev-platform/c/uLZPrpA5Ic0)
- Safari supports them from Safari 26 onward. Caniuse snapshots seen during research still showed Firefox as unsupported, which conflicts with the Firefox 159 announcement; those snapshots appear stale. — [caniuse scroll-driven animations](https://caniuse.com/wf-scroll-driven-animations)
- Scroll-driven animations are an Interop 2026 focus area, covering `animation-timeline`, `scroll-timeline` and `view-timeline`. Cross-browser interop work was ongoing through 2026. — [web.dev Interop 2026](https://web.dev/blog/interop-2026)
- Performance:
  - The classic approach handles scroll events on the main thread, which arrive asynchronously and jank under load.
  - In Chrome's case study, adding heavy main-thread work made the JS version janky while the CSS scroll-driven version stayed responsive.
  - The API is designed to use as few main-thread resources as possible.
  — [Chrome, A case study on scroll-driven animations performance](https://developer.chrome.com/blog/scroll-animation-performance-case-study)
- Chrome's docs animate `transform: scaleX()` for a progress bar instead of `width`, to stay composited. — [Chrome, Animate elements on scroll](https://developer.chrome.com/docs/css-ui/scroll-driven-animations)
- A separate "scroll-triggered animations" feature, which fires a time-based animation on crossing a scroll point, is newer and listed separately on caniuse. — [caniuse scroll-triggered animations](https://caniuse.com/wf-scroll-triggered-animations)

### Inferences
- Safe pattern: put the animation inside both `@supports (animation-timeline: view())` and `@media (prefers-reduced-motion: no-preference)`. A typical reveal looks like this:

  ```css
  .reveal {
    animation: fade-in linear both;
    animation-timeline: view();
    animation-range: entry 0% entry 40%;
  }
  ```

- Default styles must be the final, visible state, so unsupported browsers and reduced-motion users never get invisible content.
- No JS polyfill is needed for an enhancement-only use. A polyfill exists but costs bytes and main-thread time, so skip it for this audience.
- Scroll-reveal "fade in everything" is a common critique pattern: it delays content and hurts perceived speed. For a marketplace, use it sparingly, for example a reading-progress bar, a sticky header shrink, or image parallax on a single hero.
- Animating opacity on content that starts at `opacity: 0` can delay LCP if applied to the hero element. Never apply view-timeline reveals to above-the-fold LCP candidates. (Inference based on how LCP treats invisible elements; not verified in a primary source here.)

### Gaps
- Not verified: Samsung Internet support and exact Chrome-for-Android coverage on Android Go devices.
- Not verified: whether Firefox 159's implementation runs the animations off the main thread (compositor) as Chrome's does.

## 6. View Transitions API (same-document and cross-document @view-transition)

### Takeaway
Cross-document (MPA) view transitions are the most relevant motion feature for a server-rendered PHP site. They are zero-JS: add `@view-transition { navigation: auto; }` to the CSS of both pages, and same-origin link navigations crossfade, or morph named elements. Support:
- Chrome and Edge 126+, Safari 18.2+, about 88% global support per caniuse;
- Firefox ships same-document transitions (144+) but only partial cross-document support as of late 2026.

Unsupported browsers just navigate normally. This is ideal progressive enhancement.

### Cited Findings
- Same-document view transitions became Baseline Newly available on Oct 16, 2025, with Firefox 144. Firefox's initial implementation lacked view-transition types. — [web.dev, Same-document view transitions are now Baseline Newly available](https://web.dev/blog/same-document-view-transitions-are-now-baseline-newly-available)
- Cross-document support per caniuse (fetched Nov 2026):
  - Chrome 126+, Edge 126+, Safari 18.2+ (iOS 18.2+), Opera 112+, Chrome for Android supported.
  - Firefox 144–163 partial; Samsung Internet up to 31 not supported; Opera Mini never.
  - Global: 87.73% full + 1.87% partial.
  — [caniuse cross-document view transitions](https://caniuse.com/cross-document-view-transitions)
- A Mozilla bug noted SPA (same-document) support was complete but MPA/cross-document was not yet supported. — [Bugzilla 2001878](https://bugzilla.mozilla.org/show_bug.cgi?id=2001878)
- How it works:
  - **Opt-in:** both pages need `@view-transition { navigation: auto; }`.
  - **Same-origin only:** scheme, host and port must match, and there can be no cross-origin redirects.
  - **Triggers:** `auto` covers traverse, push and replace navigations not started from browser UI. URL-bar navigations, bookmarks and reloads are excluded.
  - **Timeout:** Chrome skips the transition with a TimeoutError if navigation takes more than 4 seconds.
  - **Main frame only:** in Chrome 126, transitions apply to main-frame navigations only.

  — [Chrome, Cross-document view transitions for MPAs](https://developer.chrome.com/docs/web-platform/view-transitions/cross-document)
- Events and render blocking:
  - `pageswap` (old page) and `pagereveal` (new page) let JS set `view-transition-name` just in time or skip the transition. Supported in Chrome 124 and Safari 18.2.
  - `<link rel="expect" blocking="render" href="#id">` delays first render until an element exists.
  - Chrome discourages render-blocking by default and says to measure its Core Web Vitals impact.
  - Transitions work best with fast pages, and Chrome suggests prerendering via Speculation Rules.

  — [Chrome cross-document docs](https://developer.chrome.com/docs/web-platform/view-transitions/cross-document)
- View transition types: set them with `@view-transition { types: … }` or in events, and style them with `:active-view-transition-type()`. — [Chrome cross-document docs](https://developer.chrome.com/docs/web-platform/view-transitions/cross-document)
- View transitions are an Interop 2026 focus area, covering cross-document transitions, `blocking="render"`, `<link rel="expect">` and `:active-view-transition-type()`. Firefox's full cross-document support was targeted during 2026. — [web.dev Interop 2026](https://web.dev/blog/interop-2026); [Mozilla Hacks Interop 2026](https://hacks.mozilla.org/2026/02/launching-interop-2026/)
- 2025 feature updates (e.g. view-transition-class, types) are summarised by Chrome. — [Chrome, What's new in view transitions (2025 update)](https://developer.chrome.com/blog/view-transitions-in-2025)

### Inferences
- PHP implementation:
  - Add the `@view-transition` rule to the shared stylesheet.
  - Give persistent elements a stable name in the server-rendered HTML: `header { view-transition-name: site-header; }`, plus the product image on list and detail pages, for example `style="view-transition-name: p-<?= $id ?>"`.
  - Names must be unique per page.
- Put the rule inside `@media (prefers-reduced-motion: no-preference) { @view-transition { navigation: auto; } }` so reduced-motion users get instant navigation. This is a common recommended pattern; Chrome's cross-doc page itself gave no reduced-motion guidance.
- On slow Zimbabwean mobile networks, many navigations may exceed Chrome's 4-second timeout, so transitions will silently skip. That costs nothing, but the visual payoff is mainly on fast or cached navigations.
- Don't add `blocking="render"`: it can worsen LCP on slow connections.
- Speculation Rules prerender would make transitions smooth but spends mobile data on pages the user may never open. For this audience, prefer `prefetch` with `eagerness: "conservative"` (on pointer down), or skip it.
- The transition snapshot animates as composited images, so the default crossfade is cheap. Morphing many named elements, or large images, uses more GPU memory on low-RAM phones. Limit named elements to a few per page.

### Gaps
- Caniuse doesn't say what Firefox's "partial" cross-document support covers.
- Samsung Internet's cross-document status was listed as unsupported up to v31. It is unclear whether newer Samsung releases (Chromium-based) have since enabled it.
- I found no measured data on view transition memory or jank on 2–3 GB RAM Android devices.

## 7. Accessibility (prefers-reduced-motion, focus visibility, WCAG 2.2)

### Takeaway
WCAG 2.2 adds focus-visibility criteria:
- 2.4.11 Focus Not Obscured (Minimum), AA: sticky headers and footers must not fully hide the focused element;
- 2.4.12 Focus Not Obscured (Enhanced), AAA;
- 2.4.13 Focus Appearance, AAA: an indicator of at least a 2px perimeter with 3:1 contrast.

Motion is governed by 2.3.3 Animation from Interactions (AAA) and the long-standing 2.2.2 Pause, Stop, Hide (A). In practice, every animation in this document should be opt-in via `prefers-reduced-motion: no-preference`.

### Cited Findings
- WCAG 2.2 new criteria include 2.4.11 Focus Not Obscured (Minimum, AA), 2.4.12 (Enhanced, AAA) and 2.4.13 Focus Appearance (AAA). — [W3C, What's New in WCAG 2.2](https://w3.org/WAI/standards-guidelines/wcag/new-in-22/)
- 2.4.11 requires that a focused component is not entirely hidden by author content such as sticky headers. — [WebAIM WCAG 2.2](https://webaim.org/standards/wcag/wcag22); [Deque WCAG 2.2](https://dequeuniversity.com/resources/wcag-2.2)
- 2.4.13 requires a focus indicator at least as large as a 2 CSS px perimeter, with 3:1 contrast between focused and unfocused states. — [Deque WCAG 2.2](https://dequeuniversity.com/resources/wcag-2.2)
- Draft-era sources numbered Focus Appearance as 2.4.11 (AA). The final 2.2 numbering is 2.4.13, Level AAA. — [W3C What's New](https://w3.org/WAI/standards-guidelines/wcag/new-in-22/)
- 2.3.3 Animation from Interactions is AAA (checklist). — [HK Digital Policy AAA checklist](https://www.digitalpolicy.gov.hk/en/our_work/digital_government/digital_inclusion/accessibility/promulgating_resources/handbook/appendix_b/b3_level_aaa_checklist.html)
- Chrome's top-layer animation guide recommends removing transforms and shortening durations under `prefers-reduced-motion`. — [Chrome guide](https://developer.chrome.com/docs/modern-web-guidance/guides/ui-behaviors/animate-to-from-top-layer)

### Inferences
- The full text of 2.3.3 was not fetched. From general knowledge, it says motion animation triggered by interaction can be disabled unless essential. Contrast criteria 1.4.3 (4.5:1 text, AA) and 1.4.11 (3:1 non-text and UI, AA) also apply to text placed over aurora gradients and to subtle 1px borders.
- Pattern: write motion as enhancement inside `@media (prefers-reduced-motion: no-preference) { … }` rather than removing it under `reduce`. Browsers or users with no preference signal then still get it, and the default code path is motionless.
- Text over gradients:
  - Test contrast at the gradient's lightest point.
  - Add a solid or semi-opaque scrim behind text. Never rely on `backdrop-filter` alone, which is also expensive.
- Sticky headers on small screens: add `scroll-padding-top` equal to the header height so focused elements and anchor targets aren't hidden (2.4.11).
- Focus ring: `:focus-visible { outline: 3px solid var(--focus); outline-offset: 2px; }`. Outlines survive Windows High Contrast / forced-colors, whereas box-shadow rings vanish.
- Subtle 1px borders in Linear-style UIs often fail 3:1 when they are the only boundary of an input. Inputs need a 3:1 border or another visible boundary.
- Bright outdoor sunlight (farm use) argues for higher contrast than the minimums. This is an inference; no source fetched.

### Gaps
- I did not fetch the W3C Understanding 2.3.3 document or NN/g articles on animation usability.
- I did not verify the status of WCAG 3.0 drafts in 2026.

## 8. Performance on budget Android phones and slow networks

### Takeaway
The cheapest effects are static CSS: gradients, borders, static shadows, and `transform` or `opacity` animations, which run on the compositor. Expensive effects:
- animated `box-shadow`, gradient custom properties, and `width`/`height`/`top`, which paint or lay out every frame;
- large `filter: blur()` and `backdrop-filter` layers, whose GPU cost scales with radius times area;
- JS scroll handlers.

The CSS-native features (scroll-driven animations, view transitions, popover) remove JS from the critical path, which helps INP. Entry animations and reveals must never shift layout (CLS) or hide LCP content.

### Cited Findings
- Animate only `transform` and `opacity` where possible. Other properties trigger layout or paint, which are main-thread work. — [web.dev, How to create high-performance CSS animations](https://web.dev/articles/animations-guide)
- Blur-based effects such as shadows take longer to paint. — [web.dev, Animations and performance](https://web.dev/articles/animations-and-performance)
- `box-shadow` animation requires a potentially expensive paint per frame. `filter` can be composited in Chrome and Firefox, but blur cost scales with radius and layer size, and acceleration varies by browser. — [Motion performance](https://motion.dev/docs/performance); [Motion tier list](https://motion.dev/blog/web-animation-performance-tier-list)
- CSS scroll-driven animations stay smooth when the main thread is saturated, whereas JS scroll listeners jank. — [Chrome case study](https://developer.chrome.com/blog/scroll-animation-performance-case-study)
- For view transitions, Chrome discourages render-blocking unless it is measured against Core Web Vitals. It skips transitions on navigations over 4 seconds. — [Chrome cross-document docs](https://developer.chrome.com/docs/web-platform/view-transitions/cross-document)
- JPEG XL shipped in Chrome 155 and Firefox 158 (October 2026), but not in Edge. It is not Baseline, so AVIF or WebP remain the safe image formats for background textures. — [web.dev October 2026](https://web.dev/blog/web-platform-10-2026)

### Inferences
- Budget for this audience:
  - Prefer zero animated backgrounds.
  - At most one `backdrop-filter` element (for example a sticky header) with a small blur radius (≤ 8px). Provide a solid `@supports not (backdrop-filter: blur())` fallback, and consider removing it entirely on small screens.
  - Many entry-level Android phones (Android Go, 2–3 GB RAM, Mali or PowerVR GPUs) throttle under sustained GPU work, so continuously running ambient animations drain battery and heat devices. (Inference; no device benchmark found.)
- INP: popover, `details`, `:has()` and CSS transitions need no JS event handlers, so tap responses aren't blocked by script. Keep hover and press transitions on `transform` and `opacity`, so the next frame after a tap is cheap.
- CLS:
  - Animate with `transform`, not `top` or `margin`.
  - Reserve space for images with `width`/`height` or `aspect-ratio`. aspect-ratio is the #2 most used feature in State of CSS 2025. — [State of CSS 2025](https://2025.stateofcss.com/en-US/features/)
  - `@starting-style` entries on overlays (top layer) don't shift layout.
- Data cost:
  - Every technique here is CSS-only, adding about 1–3 KB in total, versus image-based gradients or JS animation libraries (tens of KB or more).
  - Inline critical CSS and cache the rest with long `Cache-Control` and versioned filenames, which works well with a PHP MPA.
  - Avoid web-font-heavy "kinetic typography".
- Use Chrome DevTools' Performance panel with 4x/6x CPU throttling, plus "Rendering → Paint flashing / Layer borders", to verify which effects repaint.

### Gaps
- I found no web.dev article specific to 2025-26 low-end Android GPU budgets.
- I found no field data (CrUX) on the INP impact of view transitions.
- `backdrop-filter` cost was not specifically measured in any source I found.

## 9. 2025-2026 trend context: mainstream vs fading, critiques

### Takeaway
By late 2026 the platform side has matured. View transitions, scroll-driven animations, `:has()`, `@starting-style`, popover, `@property`, OKLCH, subgrid and container queries are all Baseline. Anchor positioning and container style queries are still being polished (Interop 2026). On the design side:
- bento grids are mainstream but widely called "peaked";
- aurora and mesh gradients remain common in SaaS marketing;
- subtle-border, low-shadow UIs (Linear/Vercel style) are the dominant product aesthetic.

Critiques focus on accessibility, sameness, and performance and motion overuse.

### Cited Findings
- State of CSS 2025:
  - `:has()` is the most used (80%) and most loved feature, and subgrid is #2 most loved.
  - `text-wrap: pretty` had the biggest usage increase, and `light-dark()` the biggest awareness increase.
  - Anchor positioning dropped 12%.
  - Browser support remains the top pain point, and satisfaction with CSS is trending up.

  — [State of CSS 2025](https://2025.stateofcss.com/en-US/features/); [DEV recap](https://dev.to/adam/state-of-css-2025-has-takes-the-crown-3600)
- Interop 2026 (Feb 12, 2026) has 20 focus areas, including anchor positioning, container style queries, dialogs and popovers, scroll-driven animations, view transitions, `attr()`, `contrast-color()`, scroll snap, `shape()` and `zoom`. Igalia counted 19 focus areas plus cleanup and investigation areas, a source discrepancy. — [web.dev Interop 2026](https://web.dev/blog/interop-2026); [WebKit, Announcing Interop 2026](https://webkit.org/blog/17818/announcing-interop-2026); [Igalia](https://igalia.com/news/interop-2026.html)
- Bento critique: "already at peak popularity, and the only way is down", plus accessibility pitfalls of non-linear tiles. — [WebDesignerDepot](https://webdesignerdepot.com/what-is-the-bento-ui-trend-and-how-can-you-get-started)
- Trend roundups for 2026 frame trends as "adopt, test or skip", with bento and functional minimalism still listed. These are agency or vendor blogs of moderate reliability. — [Netguru 2026](https://www.netguru.com/blog/top-web-design-trends); [Bubble 2026](https://bubble.io/blog/web-design-trends/); [Tilda anti-trends](https://blog-en.tilda.cc/tpost/p515npkuk1-web-design-anti-trends-that-should-be-l)
- New in 2026: CSS `random()` shipped in Chrome and Edge 156 (Oct 2026), not Baseline. — [web.dev October 2026](https://web.dev/blog/web-platform-10-2026)

### Inferences
- Mainstream and durable, and worth adopting for Agriplex:
  - CSS Grid card layouts with container queries;
  - restrained elevation tokens;
  - `:has()`/`popover`/`details` micro-interactions;
  - cross-document view transitions as an enhancement;
  - OKLCH colour tokens with `light-dark()`.
- Use sparingly: aurora gradients (static only, one hero area), and scroll-driven reveals (progress bar or header only).
- Likely fading or risky for this audience:
  - heavy glassmorphism and backdrop blur;
  - animated mesh backgrounds;
  - scroll-jacking or parallax-heavy storytelling;
  - "everything fades in on scroll".
- Bento is best used for a seller dashboard or home overview, not for product search results.

### Gaps
- I found no Nielsen Norman Group 2025-26 article in this pass critiquing bento, aurora or scroll animation; NN/g has older animation-usability pieces that were not fetched.
- I found no Smashing Magazine or CSS-Tricks 2026 trend critique in this pass.
- I found no quantitative trend-adoption data (e.g. HTTP Archive Web Almanac 2025 CSS chapter usage of view transitions or scroll timelines). This would be a valuable follow-up.
