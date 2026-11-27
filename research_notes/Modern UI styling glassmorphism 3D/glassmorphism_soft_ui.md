# Glassmorphism, Liquid Glass and Soft UI (Neumorphism / Claymorphism) for the Web, 2025-2026

Research date: 2026-11-27. Target context: Zimbabwean farmers on budget Android phones with slow or expensive mobile data.

## Glassmorphism: core CSS, prefixes, browser support, fallbacks

### Takeaway
Glassmorphism is a translucent background (for example `rgb(255 255 255 / 30%)`) plus `backdrop-filter: blur() saturate()`, a thin light border or highlight, and sits on top of a colourful or photographic layer. `backdrop-filter` became Baseline in September 2024 and has about 97% global support. Opera Mini and KaiOS still have no support, so a solid-colour fallback through `@supports` is required. Keep the `-webkit-` prefix alongside the standard property for older Safari.

### Cited Findings
- **Baseline status:** MDN lists `backdrop-filter` as "Baseline 2024, newly available", working across current browsers since September 2024 but possibly not on older devices. Spec: Filter Effects Module Level 2. — [MDN backdrop-filter](https://developer.mozilla.org/en-US/docs/Web/CSS/backdrop-filter) (accessed 2026-11)
- **Syntax:** The property accepts filter functions (`blur`, `brightness`, `contrast`, `saturate`, `drop-shadow`, `opacity` and others), an SVG `url()` reference, or a chain such as `url(filters.svg#f) blur(4px) saturate(150%)`. It is not inherited. — [MDN](https://developer.mozilla.org/en-US/docs/Web/CSS/backdrop-filter)
- **Transparency requirement:** The element's background must be transparent or partly transparent for the effect to show. MDN's example is `background-color: rgb(255 255 255 / 30%); backdrop-filter: blur(10px);`. web.dev notes that setting opacity to 1 removes the effect. — [MDN](https://developer.mozilla.org/en-US/docs/Web/CSS/backdrop-filter); [web.dev, Argyle & Medley](https://web.dev/articles/backdrop-filter)
- **The "backdrop root" pitfall:** The blur only reaches back to the nearest backdrop root. An ancestor becomes a backdrop root if it has any of: `filter`, `opacity` below 1, `mask`, `clip-path`, `backdrop-filter`, a `mix-blend-mode` other than normal, or `will-change` on any of these. For example, a parent with `opacity: 0.9` makes a child's blur appear to do nothing. MDN calls this a common source of confusion. — [MDN](https://developer.mozilla.org/en-US/docs/Web/CSS/backdrop-filter)
- **caniuse support (accessed 2026-11, about 97.25% global usage):**
  - Chrome 76+ (47-75 behind a flag); Edge 17-18 and 79+; Firefox 103+ (70-102 behind a flag); Safari 9+; iOS Safari 9+; Opera 64+.
  - Mobile: Chrome for Android (current) supported; Samsung Internet 12.0+ (5-11.2 behind a flag); Opera Mobile 80 supported; UC Browser for Android 15.5 supported; Firefox for Android supported.
  - **Not supported: Opera Mini (all versions), KaiOS Browser 2.5 and 3, IE, and QQ Browser 14.9.**
  - caniuse flags the feature "UNOFF" because the spec is an unofficial Level 2 draft.
  - Source: [caniuse css-backdrop-filter](https://caniuse.com/css-backdrop-filter)
- **The -webkit- prefix:** Safari required `-webkit-backdrop-filter` until Safari 18. WebKit's WWDC24 post says that starting in Safari 18 beta "you don't need the prefix", and the Safari 18 release notes list the unprefixed property (2024). — [WebKit WWDC24 post](https://webkit.org/blog/15443/news-from-wwdc24-webkit-in-safari-18-beta/); [Safari 18 release notes](https://developer.apple.com/documentation/safari-release-notes/safari-18-release-notes)
- **Caveats on unprefixing:** Commenters on WebKit bug 224899 disputed that unprefixed support worked without a flag. A later bug reports the unprefixed property failing in Safari 18.6 on macOS Sonoma. Another reports that from Safari 18.2 and iOS 18, `-webkit-backdrop-filter` is not applied when its value is a CSS custom property. All of these are bug-tracker reports, 2024-2025. — [WebKit bug 224899](https://bugs.webkit.org/show_bug.cgi?id=224899); [WebKit bug 297620](https://bugs.webkit.org/show_bug.cgi?id=297620); [WebKit bug 289149](https://bugs.webkit.org/show_bug.cgi?id=289149)
- **Fallbacks:** web.dev recommends wrapping the effect in `@supports (backdrop-filter: none)` and, in `@supports not (...)`, using a pre-blurred background image. It advises against a JavaScript polyfill for performance reasons, and warns: "`backdrop-filter` may harm performance. Test it before deploying." — [web.dev](https://web.dev/articles/backdrop-filter) (undated; the article dates from the Chrome 76 era, about 2019, so treat it as older guidance)
- **Multiple filters:** web.dev's example is `backdrop-filter: brightness(150%) saturate(150%) blur(1rem)`. It also shows `backdrop-filter: invert(1)` used to keep text contrast high over a changing background. — [web.dev](https://web.dev/articles/backdrop-filter)
- **Refined technique (Comeau, 2025):** Josh Comeau's "Next-Level Frosted Glass" argues that default implementations miss "crucial optimizations". His fix is to extend the backdrop element beyond its visible box so nearby content feeds into the blur, then crop it back with `mask-image`. He adds a separate "glass edge" layer and a gradient overlay. Hacker News commenters argued this is physically questionable. — [Josh Comeau](https://joshwcomeau.com/css/backdrop-filter); [HN discussion](https://news.ycombinator.com/item?id=44445238)
- **Common panel recipe:** One dev guide recommends `backdrop-filter: blur(12px)` with a semi-transparent background as the standard panel. — [camoa dev guide](https://camoa.github.io/dev-guides/css/css-craft/glassmorphism-and-frosted-glass)

### Inferences
- A robust recipe for this project:
  - Default (outside `@supports`): a solid or near-opaque background, for example `rgb(255 255 255 / 0.92)`.
  - Inside `@supports (backdrop-filter: blur(1px)) or (-webkit-backdrop-filter: blur(1px))`: lower the alpha and add `-webkit-backdrop-filter` plus `backdrop-filter`, using literal values, not custom properties, because of the Safari 18.2 bug.
  - Add a 1px border at `rgb(255 255 255 / 0.3-0.5)` as the edge highlight.
- Opera Mini (extreme/data-saving mode) never runs `backdrop-filter`. Because Opera Mini is historically popular in African markets for data saving, the solid fallback is effectively the primary design for part of the audience, not an edge case. I did not find a 2025-2026 Zimbabwe-specific browser share figure (see Gaps).
- The pre-blurred image fallback that web.dev suggests costs extra bytes. On expensive data, a flat colour fallback is better.

### Gaps
- No current Zimbabwe or Southern Africa browser-share data (Opera Mini, KaiOS, Samsung Internet, UC) was retrieved; StatCounter would be the source to check.
- The MDN compatibility table was not readable in the fetched extract. Exact per-version prefix requirements for Samsung Internet and old Android WebView were not confirmed.

## Apple "Liquid Glass" (WWDC 2025) and web imitations

### Takeaway
Liquid Glass, introduced in WWDC25 session 219, is a material that refracts ("lenses") and concentrates light rather than just scattering it (blurring), and it adapts its tint to what is behind it. Web clones use SVG `feDisplacementMap` chains applied through `backdrop-filter: url(#filter)`, which only works in Chromium. Safari and Firefox fall back to a plain blur. NN/g criticised legibility, and Apple responded with a Clear/Tinted setting in iOS 26.1 (October 2025) and a full transparency slider in iOS 27 (WWDC June 2026).

### Cited Findings
- **Apple's definition:**
  - Apple says lensing is the primary way Liquid Glass visually defines itself. The material "dynamically bends, shapes, and concentrates light in real time", whereas previous materials "scattered light".
  - Objects "materialize in and out by gradually modulating the light bending and lensing" rather than fading.
  - It is "adaptive to both its size and its environment… deferring to the content underneath". The regular variant flips its platter and symbols between light and dark based on background brightness, independent of light/dark mode.
  - Source: [WWDC25 session 219 "Meet Liquid Glass"](https://developer.apple.com/videos/play/wwdc2025/219/), June 2025
- **Web technique (LogRocket, Rahul Chhodde, 2025-12-08):**
  - The SVG filter pipeline is a small `feGaussianBlur`, then `feImage` loading a displacement map, then `feDisplacementMap` (R channel for x, G channel for y, scale 55), then `feColorMatrix saturate`.
  - A second `feImage` adds a specular rim (a gradient stroke, brighter top-left, about 50% opacity), followed by `feComposite` and `feBlend`.
  - The filter is applied as `backdrop-filter: url(#liquid-glass-button) brightness(150%)`.
  - Fixed element dimensions are used so the displacement map lines up with the element.
  - Source: [LogRocket](https://blog.logrocket.com/how-create-liquid-glass-effects-css-and-svg/)
- **Browser limitation:** Chromium browsers (Chrome, Edge, Brave) support SVG filters as `backdrop-filter` inputs. Safari and Firefox limit `backdrop-filter` to built-in CSS filter functions, so feature detection with a blur or solid fallback is needed. — [LogRocket](https://blog.logrocket.com/how-create-liquid-glass-effects-css-and-svg/); corroborated by [ekino/Medium](https://medium.com/ekino-france/liquid-glass-in-css-and-svg-839985fcb88d), [dev.to "6 ways"](https://dev.to/devyatov/liquid-glass-on-the-web-6-ways-to-build-it-with-css-and-svg-3m07) and [Tuts+](https://webdesign.tutsplus.com/liquid-glass-effect-svg-filters--cms-109200t)
- **Other reported limits:** Some Apple elements refract content beyond their own borders, which `backdrop-filter` alone cannot replicate. One write-up reports a Chromium flash of transparency when CSS references the SVG filter before the SVG node exists in the DOM. These are blog reports, 2025. — [search summary of ekino / dev.to articles](https://medium.com/ekino-france/liquid-glass-in-css-and-svg-839985fcb88d)
- **Performance of the SVG approach:** Each filter instance reserves GPU and compositing resources. Complex filters on large or many elements cause frame drops and scroll jank. The article advises limiting the effect to a few floating elements such as toolbars, modals, navigation bars and primary calls to action. — [LogRocket](https://blog.logrocket.com/how-create-liquid-glass-effects-css-and-svg/)
- **NN/g critique ("Liquid Glass Is Cracked, and Usability Suffers in iOS 26", Raluca Budiu, 2025-10-10):**
  - Translucent elements over busy backgrounds lose contrast: text over photos in Messages, overlapping text in Mail, floating controls in Safari and Maps blending into content.
  - Animation without purpose ("Motion for motion's sake is not usability").
  - Cramped tap targets and controls that appear or disappear unpredictably.
  - Verdict: Apple is "prioritizing spectacle over usability".
  - Source: [NN/g](https://www.nngroup.com/articles/liquid-glass/)
- **Broader reception:** Coverage in September 2025 reported complaints about readability, lag and lack of user control. — [MacRumors 2025-09-17](https://www.macrumors.com/2025/09/17/ios-26-liquid-glass-critiques/); [Wccftech](https://wccftech.com/ios-26-liquid-glass-design-criticism-performance/)
- **Apple adjustment 1, iOS 26.1 (beta 4 on 2025-10-20, released late October 2025):** A binary Clear/Tinted setting in Settings > Display & Brightness > Liquid Glass. Tinted raises opacity and adds contrast and applies system-wide, including in apps. TidBITS found Tinted improved Notification Center readability but made some buttons less readable. — [MacRumors](https://www.macrumors.com/2025/10/20/ios-26-1-transparency-option-liquid-glass/); [9to5Mac](https://9to5mac.com/2025/10/21/ios-26-1s-new-liquid-glass-setting-is-a-win-for-apple-and-users-alike/); [TidBITS](https://tidbits.com/?p=72096)
- **Adjustment 2, iOS 26.2:** A transparency slider for the Lock Screen clock. — [MacRumors 2026-06-10](https://www.macrumors.com/2026/06/10/how-liquid-glass-is-changing-in-ios-27/)
- **Adjustment 3, iOS 27 (WWDC June 2026):**
  - A system-wide slider from "ultra clear" to fully tinted, with defaults reportedly less transparent.
  - Changed rendering and stronger tint; apps gain the changes without recompiling.
  - TechCrunch framed this as Apple "tweaking its controversial Liquid Glass design".
  - Sources: [MacRumors 2026-06-10](https://www.macrumors.com/2026/06/10/how-liquid-glass-is-changing-in-ios-27/); [TechCrunch 2026-06-08](https://techcrunch.com/2026/06/08/apple-is-tweaking-its-controversial-liquid-glass-design); [TweakTown](https://www.tweaktown.com/news/112090/apple-is-adding-a-liquid-glass-slider-in-ios-27-after-a-year-of-user-complaints-about-readability/index.html)

### Inferences
- The trajectory from October 2025 to June 2026 is Apple itself retreating toward more opacity and user control. That is strong evidence that translucency should be tunable and should default to legible.
- Faithful Liquid Glass refraction on the web is Chromium-only. Most budget Android phones run Chromium-based browsers, so they would render it, but they are exactly the devices least able to afford the GPU cost. For this audience the imitation is high-cost and low-value.
- Displacement-map PNGs loaded through `feImage` add network bytes. A procedural `feTurbulence` map avoids the download but costs more GPU.

### Gaps
- No official Apple Human Interface Guidelines text on Liquid Glass was fetched. Apple's own published legibility rules for it are not quoted here.
- No measured frame-time data was found for SVG-displacement backdrop filters on low-end Android.

## Accessibility: contrast over blur, reduced transparency, prefers-contrast, forced colours

### Takeaway
WCAG contrast ratios (4.5:1 for body text, 3:1 for large text and UI boundaries) must hold against the worst-case background showing through the glass, not the average. `prefers-reduced-transparency` works in Chromium (Chrome and Edge 118+, Samsung Internet 25+, Opera 104+) but not in Safari, and Firefox has it only behind a flag, so the safe default is a legible, near-opaque surface. In forced-colours mode `box-shadow` is removed, so glass and soft-UI edges vanish unless real borders are present.

### Cited Findings
- **WCAG thresholds:** SC 1.4.3 Contrast (Minimum) requires 4.5:1 for normal text and 3:1 for large text. SC 1.4.11 Non-text Contrast requires 3:1 for UI component boundaries and graphical objects. Both are unchanged in WCAG 2.2 (2023). — [W3C Understanding 1.4.3](https://www.w3.org/WAI/WCAG22/Understanding/contrast-minimum.html); [W3C Understanding 1.4.11](https://www.w3.org/WAI/WCAG22/Understanding/non-text-contrast.html); 1.4.11 is also cited in the [Built In neumorphism article](https://builtin.com/design-ux/neumorphism-accessibility)
- **Glass legibility failures in practice:** NN/g documented text over translucent layers losing contrast over busy imagery in iOS 26. — [NN/g 2025-10-10](https://www.nngroup.com/articles/liquid-glass/)
- **`prefers-reduced-transparency`:**
  - Values are `no-preference` and `reduce`, mapped to OS settings: Windows "Transparency effects", macOS and iOS "Reduce transparency".
  - MDN marks it experimental with "Limited availability" (not Baseline).
  - MDN's example raises `opacity` from 0.4 to 0.8 under `reduce`.
  - Source: [MDN](https://developer.mozilla.org/en-US/docs/Web/CSS/@media/prefers-reduced-transparency)
- **Support (caniuse, accessed 2026-11, about 76% global):**
  - Supported: Chrome 118+, Edge 118+, Opera 104+, Chrome Android, Samsung Internet 25+.
  - Firefox 113+ disabled by default.
  - **Safari and iOS Safari not supported through version 27.x**, even though iOS has the OS setting.
  - Source: [caniuse](https://caniuse.com/mdn-css_at-rules_media_prefers-reduced-transparency)
- **Forced-colours mode:**
  - In forced-colours mode (Windows contrast themes), `box-shadow` is forced to `none`, and `text-shadow` and most `background-image` values are overridden by browser values. — [MDN forced-colors](https://developer.mozilla.org/en-US/docs/Web/CSS/@media/forced-colors)
  - Custom focus rings drawn with `box-shadow` disappear. Use `outline` (transparent outlines become visible in forced colours) or add borders inside `@media (forced-colors: active)`. — [Harvard Digital Accessibility, May 2026](https://accessibility.huit.harvard.edu/news/2026/05/deep-dive-contrast-themes); [Microsoft Edge blog 2020 (older)](https://blogs.windows.com/msedgedev/2020/09/17/styling-for-windows-high-contrast-with-new-standards-for-forced-colors/)
  - Avoid broad `forced-color-adjust: none`. — [MDN forced-color-adjust](https://developer.mozilla.org/docs/Web/CSS/forced-color-adjust)

### Inferences
- Design approach:
  - Give the glass surface enough opacity (often 0.7 or more for text panels) or a dark/light scrim that text contrast passes against both the lightest and darkest parts of the background image. Test with the actual imagery.
  - Use `prefers-reduced-transparency: reduce` and `prefers-contrast: more` only to become fully opaque.
- Because Android's own "reduce transparency" type settings and Android Chrome's mapping were not confirmed, and Safari lacks support, the media query cannot be the main protection. Opaque-by-default with glass as enhancement is safer.
- Neumorphic and glass components defined only by shadow fail in forced colours. Always include a real `border` (it can be transparent normally; it becomes visible in forced colours).
- The backdrop blur itself helps legibility by flattening high-frequency detail, but blur does not change luminance. Contrast still depends on the tint layer.

### Gaps
- The `prefers-contrast` support status was not fetched this session. My understanding is that it is broadly supported (Chrome 96+, Safari 14.1+, Firefox 101+), but this was not verified here.
- I found no source confirming whether `backdrop-filter` itself is suppressed in forced-colours mode.
- It is unconfirmed which Android OS setting, if any, maps to `prefers-reduced-transparency` in Chrome for Android.

## Performance: GPU and compositing cost, low-end Android

### Takeaway
`backdrop-filter` forces the browser to render what is behind the element into an offscreen texture and blur it every frame the backdrop changes. It defeats scroll and picture caching, so a fixed blurred header over scrolling content re-renders the page each frame. Real-world bug reports show severe stutter on older and mid-range Mobile GPUs (Adreno 330, Mali-G710), with one profile at about 24 ms of GPU time per frame with blur against about 2 ms without. Use it sparingly, with small radii, never animated, and test on a real budget phone.

### Cited Findings
- **Official guidance:** web.dev: "`backdrop-filter` may harm performance. Test it before deploying." It prefers a pre-blurred image over a polyfill. — [web.dev](https://web.dev/articles/backdrop-filter) (older, about 2019)
- **Measured stutter on Mali-G710 (Pixel 7):** Firefox's WebRender bug says the blur backdrop-filter "uses several intermediate render targets" and caused noticeable stutter on Twitter; the fix "massively improves" performance. A profile in that bug showed about 24 ms average GPU time with the filter against about 2 ms without, during gentle scrolling. The profiled device was not stated. — [Mozilla bug 1828248](https://bugzilla.mozilla.org/show_bug.cgi?id=1828248) (2023, older)
- **Adreno 330 (Nexus 5 class):** Twitter mobile stuttered until `backdrop-filter` was blocked with uBlock, after which it was smooth. — [Mozilla bugs via search](https://bugzilla.mozilla.org/show_bug.cgi?id=1732817) (2021-2023, older)
- **Caching defeated:** Firefox reports note that "picture caching doesn't work very well on this page due to the presence of a backdrop filter… the entire page is rendered for every scroll", and that backdrop filter "breaks our scroll root detection". Examples include apple.com and privacyguides.org. — [Mozilla bug 1732817](https://bugzilla.mozilla.org/show_bug.cgi?id=1732817); [Mozilla bug 1779085](https://bugzilla.mozilla.org/show_bug.cgi?id=1779085)
- **Software rendering:** With no GPU acceleration (for example remote desktop), blur makes scrolling extremely laggy in Firefox, while Chromium coped better. — [Mozilla bugzilla search results](https://bugzilla.mozilla.org/show_bug.cgi?id=1826576)
- **SVG-filter glass:** Liquid Glass-style SVG filters reserve GPU and compositing resources per instance. Many or large instances cause frame drops and jank. — [LogRocket 2025-12](https://blog.logrocket.com/how-create-liquid-glass-effects-css-and-svg/)
- **Unmeasured opinion:** One blog claims blur can triple compositor workload on mid-tier Android. It is unmeasured; treat as opinion only. — [loke.dev blog](https://loke-dev-lokedevs-projects.vercel.app/blog/css-filter-blur-performance-bottlenecks)
- **iOS 26:** Users reported lag attributed to Liquid Glass. These are anecdotal press reports. — [Wccftech 2025](https://wccftech.com/ios-26-liquid-glass-design-criticism-performance/)

### Inferences
- Blur cost scales with blurred area and blur radius, and with how often the backdrop changes. The worst case is a full-width sticky header or bottom nav over a scrolling feed on a budget Mali or PowerVR GPU. Best case: a static modal over a static or dimmed page.
- Practical rules:
  - Small radius (4-12px).
  - Few instances, and no nested backdrop filters.
  - Never animate the blur radius or move blurred elements continuously.
  - Avoid on scroll containers.
  - Consider gating with a capability check such as `navigator.deviceMemory` or `hardwareConcurrency` (Chromium-only hints), or offering a "lite mode" that drops glass.
- Battery and heat matter for users who charge infrequently. Constant GPU compositing increases drain (inference; no measurement found).
- `backdrop-filter` costs no network bytes. Displacement-map images and pre-blurred fallback images do.

### Gaps
- I found no recent (2025-2026) Chrome team or web.dev measurement of `backdrop-filter` cost on low-end Android Chrome specifically. Most hard data is from Firefox/WebRender bug reports, mostly 2021-2023.
- No benchmarks were found for typical sub-US$150 Android devices common in Zimbabwe (for example Tecno, Itel, Infinix, Samsung Galaxy A0x).

## Neumorphism and claymorphism

### Takeaway
Neumorphism uses paired light and dark `box-shadow`s, outer for raised and `inset` for pressed, on an element the same colour as its background. Its edges come only from shadows derived from the background, so it structurally fails WCAG 1.4.11's 3:1 boundary contrast and gives weak affordances. Claymorphism (about 2022) adds two inner shadows plus an outer drop shadow, large radii and saturated colours. Both are CSS-only and cheap on bytes. Neumorphism is widely described as a faded "zombie" trend, around 2020-2021.

### Cited Findings
- **Root problem:** Neumorphism's main accessibility issue is low contrast. The boundary is drawn only by shadows derived from the background colour, which caps how different it can be. WCAG 1.4.11 requires 3:1 for active UI components. — [Built In](https://builtin.com/design-ux/neumorphism-accessibility); [uxdesign.cc](https://uxdesign.cc/the-challenge-of-digital-accessibility-in-user-interfaces-the-example-of-neumorphism-ac9815ae3b86)
- **Other problems:** Missing icon labels, unclear which objects are clickable, and focus styles needing custom high-contrast treatment. — [Built In](https://builtin.com/design-ux/neumorphism-accessibility); [BOIA](https://boia.org/blog/how-soft-user-interface-designs-impact-accessibility)
- **Mitigations:** Add contrast between element edges and background, add labels, and add clear borders and focus states. — [Axess Lab](https://axesslab.com/neumorphism/); [Webflow blog "Neumorphism: Its rise and fall"](https://webflow.com/blog/neumorphism); [Tuts+](https://webdesign.tutsplus.com/keep-neumorphism-accessible-in-ui-design--cms-107614a)
- **Trend status:** Commentators frame it as having risen and fallen, calling it a "zombie trend". — [Webflow](https://webflow.com/blog/neumorphism); [uxdesign.cc "zombie trend"](https://uxdesign.cc/neumorphism-the-zombie-trend-88cff23de46b) (dates about 2020-2021, older)
- **Claymorphism build:**
  - Two inset shadows (one dark, one light) plus one outer shadow. A Smashing-derived example is `8px 8px 16px` outer, `inset -8px -8px 12px` dark, `inset 8px 8px 12px` light.
  - Uses big border-radius.
  - The `inset` keyword makes an inner shadow, and the first shadow listed paints on top.
  - LogRocket suggests `filter: drop-shadow()` for irregular shapes.
  - Sources: [Hype4 Academy](https://hype4.academy/articles/coding/how-to-create-claymorphism-using-css); [LogRocket](https://blog.logrocket.com/implementing-claymorphism-css); [The Plus Addons](https://theplusaddons.com/blog/claymorphism/); [chrislemke example](https://chrislemke.github.io/website_designs/examples/Claymorphism.html)
- **Claymorphism contrast:** One overview claims claymorphism has good contrast. This was not verified against WCAG by any source found. — [The Plus Addons](https://theplusaddons.com/blog/claymorphism/)
- **Forced colours:** `box-shadow` is forced to `none` in forced-colours mode, so neumorphic and claymorphic depth disappears entirely. — [MDN forced-colors](https://developer.mozilla.org/en-US/docs/Web/CSS/@media/forced-colors)

### Inferences
- Claymorphism usually places coloured elements on a contrasting background, so it can pass 1.4.11 more easily than neumorphism. Text contrast on pastel clay colours still needs checking.
- Compared with `backdrop-filter`, multi-layer `box-shadow` is generally cheaper, but large blurred shadows on many list items, or animated shadows, still cost paint time on low-end devices (inference; not measured here).
- A raised-card look with one clear border and one modest shadow gives most of the "soft" feel while keeping affordance and forced-colours resilience.

### Gaps
- No 2025-2026 trend data (for example usage surveys) was found for neumorphism or claymorphism.
- No performance measurements of multi-shadow stacks on mobile were found.

## Concrete do's and don'ts

### Takeaway
Use glass sparingly for transient or floating layers over imagery: modals, sheets, nav bars over a hero photo, toasts. Always back it with enough tint for 4.5:1 text and an opaque fallback. Avoid it for dense data, forms, long reading, scrolling regions and anything that must work on Opera Mini, KaiOS, forced colours or weak GPUs.

### Cited Findings
- **Restrict to a few floating elements:** LogRocket advises limiting liquid/glass effects to toolbars, modals, navigation bars and primary calls to action because of GPU cost. — [LogRocket 2025-12](https://blog.logrocket.com/how-create-liquid-glass-effects-css-and-svg/)
- **Overlays and modals:** web.dev's canonical uses are overlays and modals (a semi-transparent background plus blur "to make text readable while blending with the page"). — [web.dev](https://web.dev/articles/backdrop-filter)
- **Avoid text over busy content and unpredictable chrome:** NN/g's implied guidance is to avoid text over images or other text, keep controls consistent in place and appearance, make floating controls clearly stand out, and reserve animation for aiding understanding. — [NN/g 2025-10-10](https://www.nngroup.com/articles/liquid-glass/)
- **Make the effect user-adjustable and legible by default:** Apple added Tinted (iOS 26.1) and a slider (iOS 27). — [MacRumors](https://www.macrumors.com/2026/06/10/how-liquid-glass-is-changing-in-ios-27/)
- **Don't let shadow alone define boundaries or focus:** — [MDN forced-colors](https://developer.mozilla.org/en-US/docs/Web/CSS/@media/forced-colors); [Built In](https://builtin.com/design-ux/neumorphism-accessibility)
- **Fallback with `@supports`, and test performance before deploying:** — [web.dev](https://web.dev/articles/backdrop-filter)

### Inferences
- **DO for this project:**
  - Use opaque or near-opaque surfaces by default.
  - Optionally use glass on one or two static layers, such as a modal scrim or a top bar over a crop photo, with blur 8px or less and tint of at least 0.7.
  - Use `@supports` gating.
  - Make the surface fully opaque under `prefers-reduced-transparency` and `prefers-contrast: more`.
  - Keep real borders and outlines.
  - Offer a "lite/data saver" mode.
  - Test on the cheapest target phone in sunlight; outdoor glare further erodes low-contrast translucent UI (inference).
- **DON'T:**
  - Put glass behind forms, price tables, weather or market data, or long text.
  - Blur scrolling lists or full-screen sticky bars over feeds.
  - Animate blur.
  - Use Liquid Glass SVG displacement, which is Chromium-only, GPU-heavy and adds image bytes.
  - Use neumorphic buttons for primary actions.
  - Rely on pre-blurred image fallbacks that add download weight.

### Gaps
- No user research was found on glass or soft-UI with low-literacy or rural agricultural users, or on outdoor-sunlight legibility of translucent UI.
