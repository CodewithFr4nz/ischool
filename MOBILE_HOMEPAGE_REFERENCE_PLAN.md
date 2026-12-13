# Mobile Homepage Reference Recreation Plan

Recreate the mobile homepage from [the supplied reference](docs/design-references/deped-ischool-mobile-homepage-reference.png), matching its composition, text, card placement, illustrations, blue waves, and surface treatments. This plan supersedes the mobile design in `PORTAL_LANDING_PAGE_REDESIGN_PLAN.md`. The desktop homepage keeps its existing design.

The reference is a flattened **852 × 1846 px** image. Use **426 × 923 CSS px at 2× capture scale** as the initial comparison canvas; that is a chosen working baseline, not confirmed original device metadata. Match this baseline first, then adapt to other phone widths.

A literal 100% match cannot be guaranteed from a flattened image: the original font, source artwork, gradient stops, and layer opacities are unavailable. The target is a close, measured recreation, with any remaining differences explicitly reviewed against the reference.

**Implementation status (2026-11-26):** the mobile homepage composition is implemented in `pages/public/index.php` and scoped to phone widths. The existing desktop homepage remains in place above the 760 px breakpoint. The generated school hero and student/teacher QR artwork are local project assets. The reference image remains the visual comparison target; fine geometry should be reviewed on actual iOS and Android devices.

## 1. Page composition and scope

Build these sections in the same order:

1. Transparent header with the official seal, **DepEd iSchool** wordmark, small tagline, and frosted hamburger button.
2. Pale blue school-photo hero with the **iSchool Portal** pill, headline, description, flag, and building.
3. Layered curved transition from the hero to **Choose Your Portal**.
4. Four cards in a two-column, two-row grid.
5. Four compact benefit icons and captions in one row.
6. A deep blue wave banner with the **Built for a Smarter School.** message and angled phone artwork.

The old mobile role-selection chips, selected-card outline, progress-board illustration, audience strip, extra about block, repeated CTA, and large footer are absent from this composition. Replace or hide those mobile homepage elements. Keep useful sign-in and privacy links in the hamburger menu. Scope changes to the public homepage; scanner and dashboard pages use their existing layouts.

The white bar at the bottom of the reference represents a phone home indicator. Use the browser's safe-area spacing; do not draw a second OS gesture bar in the webpage.

## 2. Reference measurements

These are approximate landmarks measured in the supplied image. Values are starting targets for overlay comparison, not recovered design-source values.

| Element | Reference pixels | Initial 426 px CSS target |
| --- | --- | --- |
| Header seal | x 42, y 40; about 75 × 75 | x 21, y 20; about 37.5 × 37.5 |
| Wordmark | x 137, y 47 | x 68.5, y 23.5 |
| Hamburger surface | x 740, y 42; about 80 × 72 | x 370, y 21; about 40 × 36 |
| Hero pill | x 46, y 186; about 188 × 43 | x 23, y 93; about 94 × 21.5 |
| Hero headline | x 46, y 253; two lines ending near y 351 | x 23, y 126.5; two lines |
| Hero description | x 48, y 378; two lines ending near y 425 | x 24, y 189 |
| Hero wave transition | approximately y 443–568 | approximately y 221.5–284 |
| Portal heading | x 50, y 589 | x 25, y 294.5 |
| Portal description | x 51, y 642 | x 25.5, y 321 |
| First card row | x 34 and 439; y 694; about 380 × 290 each | x 17 and 219.5; y 347; about 190 × 145 |
| Second card row | x 35 and 439; y 1006; about 380 × 290 each | y 503; about 190 × 145 |
| Card gaps | about 25 horizontal; 22 vertical | about 12.5 horizontal; 11 vertical |
| Card corners | about 36–40 radius | about 18–20 radius |
| Student artwork | approximately x 254–389, y 705–881 | about 68 × 88 visible artwork |
| Teacher artwork | approximately x 647–792, y 702–881 | about 73 × 90 visible artwork |
| Card arrow circles | about 56–60 diameter | about 28–30 visible diameter |
| Benefits strip | approximately y 1338–1434 | approximately y 669–717 |
| Lower pale waves | approximately y 1443–1535 | approximately y 721.5–767.5 |
| Main blue banner wave | approximately y 1494–1558 | approximately y 747–779 |
| Banner text | starts near x 49, y 1559 | starts near x 24.5, y 779.5 |
| Phone artwork | approximately x 492–823, y 1483–1846 | visible region about 166 × 182 |

Implement the content with normal document flow and CSS Grid. Reserve positioning for decorative artwork and waves. Do not position every text block using screenshot coordinates or scale the entire page with a transform.

At the baseline, reproduce the reference's line breaks and section heights. On narrower screens, allow text and card heights to grow instead of clipping labels or shrinking the whole interface.

## 3. Exact visible copy

Use editable HTML text rather than an image of the page. The line breaks below are the intended baseline appearance.

| Area | Exact wording |
| --- | --- |
| Brand | **DepEd iSchool** |
| Tagline | **SCHOOL INFORMATION SYSTEM** |
| Hero pill | **iSchool Portal** |
| Main heading | **One Portal for** / **Our School Community** |
| Hero description | A unified and accessible platform for learners, / educators, coordinators, and school leaders. |
| Portal heading | **Choose Your Portal** |
| Portal description | Select your role to access the right tools and services. |
| Student title | **Student Portal** |
| Student badge | **Mobile Ready** |
| Student description | Access your classes, activities, / and scan your QR attendance. |
| Teacher title | **Teacher QR** / **Attendance** |
| Teacher badge | **Mobile Ready** |
| Teacher description | Scan, record, and manage / attendance on the go. |
| Coordinator title | **Subject** / **Coordinator Portal** |
| Coordinator badge | **Desktop Only** |
| Coordinator description | Oversee subjects, monitor / progress, and consolidate reports. |
| School-head title | **School Head Portal** |
| School-head badge | **Desktop Only** |
| School-head description | Monitor school operations, / records, and performance. |
| Benefits | **Secure & Reliable**; **Fast Access**; **Mobile Optimized**; **Centralized Records** |
| Banner heading | **Built for a** / **Smarter School.** |
| Banner description | A modern, unified system that makes / school operations simpler, faster, / and more connected. |
| Phone screen | Official seal, **DepEd iSchool**, and **SCHOOL INFORMATION SYSTEM** |

Treat slashes in this table as intended visual line breaks, not printed characters. At narrow widths, permit natural reflow.

## 4. Typography

Compare the currently loaded **Manrope** and **DM Sans** against the reference first. The screenshot does not identify its font. Match letter shapes, weight, text width, line height, and spacing before adding another family.

| Text style | Reference estimate | CSS starting size at 426 px |
| --- | --- | --- |
| Wordmark | 34–36 px, bold | 17–18 px, 800 |
| Brand tagline | 14–15 px, widely tracked | 7–7.5 px; tune tracking to reference width |
| Hero pill | 22 px, bold | 11 px, 700 |
| Main heading | 48–50 px, heavy | 24–25 px, 800–900; line height about 1.12 |
| Hero description | 22–24 px | 11–12 px; line height about 1.35 |
| Portal heading | 38–40 px, heavy | 19–20 px, 800 |
| Portal description | 22 px | 11 px |
| Card titles | 26–28 px, heavy | 13–14 px, 800; line height about 1.05 |
| Readiness badges | 18–20 px | 9–10 px, 500–600 |
| Card descriptions | about 18 px | about 9–10 px; line height about 1.3 |
| Benefit captions | about 17–18 px | about 8.5–9 px |
| Banner heading | 44–48 px, heavy | 22–24 px, 800 |
| Banner paragraph | about 22 px | about 11 px; line height about 1.4 |

The reference uses small supporting copy. Avoid reducing it further on smaller phones; let the layout gain height. Preserve browser zoom and text enlargement. Use full-card links so the small drawn arrows do not become small tap targets.

## 5. Colors and surface treatments

The sampled colors below are flattened output colors. Other values are initial fitting choices, to be tuned during screenshot comparison.

| Purpose | Starting color | Basis |
| --- | --- | --- |
| Upper-left page background | `#F7F9FE` | Sampled at reference (10, 10) |
| Upper-right sky wash | `#C5DFFE` | Sampled at (690, 50) |
| Portal section background | `#ECF3FE` | Sampled at (430, 620) |
| Primary heading ink | `#030517` | Fitted to near-black heading pixels |
| Supporting copy | `#516281` | Sampled text color; local antialiasing varies |
| DepEd brand blue | `#0C5CB0` | Sampled within blue wordmark |
| Student card blue tint | `#D6E8FE` | Sampled at (228, 713) |
| Teacher card lavender tint | `#DEDDFD` | Sampled at (610, 714) |
| Coordinator cream tint | `#FBF8F6` | Sampled at (378, 1196) |
| School-head mint tint | `#F1FBFB` | Sampled at (785, 1196) |
| Lower banner deep blue | `#12549B` | Sampled at (50, 1635) |
| Lower banner medium blue | `#3578C2` | Sampled at (420, 1600) |
| Yellow headline accent | `#FFD817` | Sampled within yellow headline |
| Teacher icon and arrow | `#7556E8` to `#A894FF` | Fitted gradient |
| Coordinator icon and arrow | `#D38A17` to `#FFD985` | Fitted gradient |
| School-head icon and arrow | `#08A965` to `#67E5C1` | Fitted gradient |

Use separate gradient, tint, border, and shadow layers. Do not apply opacity to the entire card, which would fade its text and mascot.

Initial compositing settings:

- Card borders: approximately 1–1.5 CSS px, white at 85–100% alpha.
- Card surfaces: very pale role gradients with local white overlays around 65–90% alpha.
- Card shadows: blue-gray at roughly 8–14% alpha, softly blurred, with a small downward offset.
- Hamburger: white glass-like surface at roughly 55–75% alpha, white edge and a faint blue shadow.
- Hero image: retain the clear building/flag at the right; fade toward a mostly white left side using gradient masks.
- Back waves: begin around 18–35% alpha; tune each independently.
- Arrow controls: saturated role-color gradient, a white outer ring, and soft color-matched shadow.
- Badges: low-opacity role color on a softly rounded pill; darker matching text and device icon.

Exact original alpha cannot be recovered from the single flattened image. Judge the resulting composite against the reference rather than treating these starting percentages as measured facts.

## 6. Waves and background construction

### Hero

Use a base white-to-pale-blue gradient, then the school photo aligned to the upper-right. Match the Philippine flag position and the building's diagonal roof line. Keep the left side quiet behind the headline.

Trace the large pale-blue curve entering from the left near y 443, the softer rear curve, and the front divider near y 520–568 as separate SVG paths. The front curve passes below the building and connects smoothly to the portal background.

### Portal cards

Student and teacher cards use luminous blue and violet gradients. The lower two cards have large translucent curved patches behind their icons and text. Trace those patches as clipped SVG shapes or pseudo-elements with measured shapes; avoid arbitrary blobs.

### Lower banner

Create at least three independent SVG wave layers: pale background waves, the main saturated blue upper boundary, and lighter foreground waves near the bottom. Match the peaks and troughs from the reference rather than inserting a stock wave.

Use a consistent SVG coordinate system and scale it across the section. Overlap adjacent layers slightly to prevent one-pixel seams. Decorative waves must not intercept taps or create horizontal scrolling.

## 7. Artwork and icons

| Asset | Method | Status or target |
| --- | --- | --- |
| Official seal | Reuse the existing `assets/images/southern-leyte-division-seal.jpg`; compare its crop to the reference | Available; do not regenerate its lettering |
| Teacher holding a QR phone | Reference-guided generation with transparent background | **Generated:** `assets/images/home-teacher-qr-mascot-v1.png`, 1254 × 1254, RGBA with transparent corners |
| Student holding a QR phone | Reference-guided recreation of the boy in the blue card | Planned `home-student-qr-mascot-v1.png` |
| School building and Philippine flag | Reference-guided background extraction/reconstruction | Planned `home-school-building-v1.webp` |
| Angled phone | Reference-guided transparent phone frame, with deterministic screen branding | Planned `home-phone-frame-v1.png` |
| Portal icons | Hand-built SVG shapes, gradients and highlights matching the reference | Graduation cap, scan brackets, stacked layers, school building |
| Benefit icons | Consistent outlined SVG in blue on soft blue rounded tiles | Shield/check, lightning, phone, cloud |
| Badge and arrow icons | Small SVG shapes | Phone, monitor, right-pointing arrow |
| Waves | Traced SVG paths and CSS gradients | Hero, card accents, banner |

The existing girl-wave mascot is a schoolgirl with books and a bow. It is not the teacher shown in the reference and should not be substituted.

The generated teacher has the reference's dark bun, round glasses, cream blouse, blue lanyard, ID badge, raised phone, and waist-up pose. Size the **visible character bounds**, not just the square image canvas, when placing it in the card. Keep the teacher on the upper-right, with the phone beside her face, and preserve the silhouette above the description. This is a recreation, not the unavailable original source illustration.

The depicted phone QR is decorative artwork; it must not use an actual learner credential.

Keep the hero photo, characters, phone artwork, labels, icons, and waves in separate assets/layers. A full-page screenshot used as a background would not provide responsive text or real portal controls.

Generation prompts and the exact teacher prompt are saved in [the asset prompt file](docs/design-references/mobile-homepage-asset-prompts.md). Generate the remaining assets during implementation and inspect each against the source before layout tuning.

## 8. Card behavior and navigation

| Card or control | Destination or behavior |
| --- | --- |
| Student Portal | Existing `login.php` with the normal learner sign-in flow |
| Teacher QR Attendance | `teacher_qr_scanner.php`; signed-out teachers reach the existing scanner-specific sign-in |
| Subject Coordinator Portal | Existing `login.php`; show the reference's Desktop Only badge |
| School Head Portal | Existing `login.php`; show the reference's Desktop Only badge |
| Hamburger | Open accessible mobile navigation containing portal links, regular sign-in, teacher desktop access, and privacy information |
| Full teacher dashboard access | Keep available through regular sign-in in the menu; the teacher card specifically opens QR attendance |

Preserve tab-aware URLs using `tab_url()`. Do not create new credentials, alternate attendance tables, or a second teacher account.

Use one meaningful link per card with the whole surface tappable. Treat the visible arrow as part of that link. Keep at least a 44 CSS px interaction area for the hamburger and other independent controls even when their drawn surface is smaller.

Support keyboard focus, Escape to close the menu, accurate `aria-expanded`, focus return, and links that work without animation. Desktop Only badges describe the intended interface; they do not change account authorization.

## 9. Implementation file map

| File | Planned work |
| --- | --- |
| `pages/public/index.php` | Contains the separate mobile composition; the existing desktop composition is retained |
| `includes/header.php` | Adds mobile wordmark, responsive menu links, and the mobile-only style/script references |
| `assets/css/public-home-mobile-reference.css` | Adds mobile geometry, text styling, portal cards, waves, safe-area spacing, and the 760 px breakpoint |
| `assets/js/public-home-mobile-reference.js` | Adds Escape-to-close and focus return for the mobile navigation |
| `assets/images/home-school-hero-v1.png` | Generated school exterior and Philippine flag background |
| `assets/images/home-student-qr-mascot-v1.png` | Generated student QR mascot |
| `assets/images/home-teacher-qr-mascot-v1.png` | Generated teacher QR mascot |
| `assets/css/public-home.css` | Existing rules remain for the desktop homepage and are overridden only by the new mobile stylesheet |
| `assets/images/homepage/` | Optional dedicated folder for traced wave and icon SVG assets |

Use `body.public-home` and a dedicated mobile homepage wrapper for styling. Existing mobile rules live at **max-width: 760px**; retain that boundary initially. Remove conflicting mobile overrides instead of stacking new rules indefinitely.

Shared `brand.css` currently provides a classroom-photo backdrop and role-card styles. Override them only within the new mobile homepage scope. Preserve desktop appearance and unrelated login/dashboard headers.

## 10. Build order

1. **Reference and assets:** complete. The supplied reference is preserved; generated school, student, and teacher assets are stored locally.
2. **Layout and copy:** complete. A separate mobile header, hero, two-by-two portal card grid, benefits row, and blue phone banner are in the homepage.
3. **Navigation:** complete. Portal cards use existing sign-in/scanner routes; the menu includes account links, privacy notice, and Escape handling.
4. **Responsive comparison:** pending device review. The local Apache homepage responds and emits the new mobile markup and stylesheet, but a browser screenshot comparison has not been completed in this session.
5. **Asset finishing:** generated PNG assets are stored at their generated dimensions. Further compression can be done after visual review if page transfer size needs to be reduced.

No image-generation requests should run from the live homepage. All finished assets must be served from local project files.

## 11. Visual acceptance checks for implementation

- Capture the baseline at 426 × 923 CSS px with device scale 2 after fonts and images load.
- Overlay the capture on the reference at 50% opacity and use a difference image to locate geometry errors.
- Compare in order: section positions, grid edges, line wraps, image bounds, wave curves, colors, then shadows and highlights.
- Aim for section and card boundaries within approximately **2 CSS px** of the baseline reference; tune visible differences beyond that.
- Keep all reference text and intended baseline line breaks; no old mobile copy, role chips, or unrequested CTA remains in the comparison.
- Check 360, 375, 390, 393, 414, 426 and 430 CSS px widths, plus 320 px and text enlargement for overflow behavior.
- At narrow sizes, allow content height to grow. No overlap among mascot, title, badge, description and arrow.
- Verify the card destinations, teacher scanner login, session context, menu opening/closing and keyboard focus.
- Check iOS Safari and Android Chrome for wave seams, image crops, font wrapping and safe-area spacing.
- Compare desktop at 1024 and 1440 px to confirm that the mobile redesign has not restyled the desktop homepage.
- Review all artwork for incorrect logos, unintended text, opaque backgrounds, missing fingers, distorted phones, or edge halos.
- Confirm that decorative elements have no meaningful screen-reader noise and that no duplicate mobile/desktop headings are exposed simultaneously.

The implementation is ready for mobile review. Compare a capture at 426 Ã— 923 CSS px with the reference, then inspect narrower widths and a desktop width. A visual overlay supports review; it is not proof of exact original font or layer recovery.

