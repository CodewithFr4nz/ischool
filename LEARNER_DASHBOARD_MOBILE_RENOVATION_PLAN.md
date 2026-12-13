# Learner Dashboard Mobile Renovation Plan

## Goal

Make the learner dashboard comfortable to read and use from narrow phones through larger phones and small tablets, with an iOS-inspired sense of spacing, touch feedback, safe-area handling, and restrained motion. The website remains responsive web UI; the design borrows familiar interaction principles without pretending to be a native iOS app.

## Research notes

- Apple recommends adapting content to the available display area and respecting safe areas so controls remain clear of system UI: [Human Interface Guidelines: Layout](https://developer.apple.com/design/human-interface-guidelines/layout).
- Apple recommends touch targets of at least 44 × 44 points, clear press feedback, and concise button labels: [Human Interface Guidelines: Buttons](https://developer.apple.com/design/human-interface-guidelines/buttons).
- Apple describes tab bars as persistent navigation among top-level sections and notes that iPhone tab bars can float above content in the current design system: [Human Interface Guidelines: Tab bars](https://developer.apple.com/design/human-interface-guidelines/tab-bars).
- Apple recommends purposeful motion and avoiding animation that distracts or causes discomfort: [Human Interface Guidelines: Motion](https://developer.apple.com/design/human-interface-guidelines/motion).

## Current layout findings

- The learner shell already opts into `viewport-fit=cover`, has safe-area-aware drawer spacing, and provides an accessible navigation drawer.
- Several legacy mobile overrides set summary cards and quick links to two, three, or four columns at different breakpoints. This makes labels and touch targets shrink on narrower screens.
- The home dashboard repeats the desktop quick links on phones and has a search-heavy header, so phone navigation benefits from a compact, persistent primary bar while the existing drawer retains the complete page list.
- Subject cards contain longer descriptions and teacher names; a single-column list keeps those details readable without horizontal swiping.

## Responsive layout rules

| Available width | Layout behavior |
| --- | --- |
| 320–360 px | One-column quick-link cards; two metric cards per row with the progress card spanning the row; compact five-item navigation with full-width touch targets. |
| 361–760 px | Two-column quick links and summary metrics; progress spans both columns; subject cards stay in one readable column. |
| 761 px and wider | Retain the existing learner workspace and desktop navigation behavior. |

Use flexible gutters and font sizes, `min-width: 0` on grid children, line wrapping for long learner names and subjects, safe-area insets at the top and bottom, and no page-level horizontal scrolling.

## Renovation phases

1. **Responsive foundation — implemented.** Add a learner-only stylesheet after the shared dashboard styles, preserve the desktop view, and normalize small-phone and regular-phone spacing.
2. **Readable home cards — implemented.** Replace narrow three/four-column layouts with two-column metrics and quick links, reserve a full row for academic progress, and use a single-column subject list.
3. **Mobile navigation — implemented.** Add a floating five-item bar for Home, Subjects, Tasks, Grades, and More. More opens the existing accessible drawer, which still contains announcements, attendance, reports, resources, messages, and settings.
4. **iOS-inspired interaction — implemented.** Use the system font stack on phones, layered navigation, safe-area padding, visible focus, a brief press state, and reduced-motion support. Use the established navy, blue, red, and gold portal theme.
5. **Device review — planned.** Review the dashboard at 320, 360, 390, 430, and 760 CSS pixels, in portrait and landscape; confirm no horizontal overflow, safe-area overlap, clipped labels, or obscured footer content. Check keyboard focus, screen-reader labels, and reduced-motion behavior.

## Changed files

- `assets/css/learner-dashboard.css` — isolated responsive and iOS-inspired learner styles.
- `includes/learner_sidebar.php` — primary mobile tab bar using the existing learner routes.
- `assets/js/teacher-dashboard.js` — keep the header and bottom-bar More triggers in sync with the drawer’s accessible state and focus return.
- `includes/header.php` — load the learner-only stylesheet for learner pages.

## Header and theme correction

- Place the 44 px sidebar button immediately before the search input in the header's second row.
- Allow the outer header to grow to the height of both rows, counting the top safe area once.
- Measure header and banner heights when they resize so the banner follows the complete header with a 2 px gap.
- Leave 28 px between the banner and the greeting card.
- Use the existing shared theme variables and blue surface colors throughout the mobile cards and navigation.

## Scroll performance findings

- The shared dashboard stylesheet disables blur on the header with a comment about reducing scroll repaint work. The first learner mobile stylesheet added backdrop blur back to the sticky header and floating navigation. Both mobile blur effects have been removed in favor of opaque surfaces.
- The learner header and division banner were both sticky. The banner now scrolls in normal document flow while the search header stays pinned, avoiding a second sticky surface and ensuring the greeting does not scroll underneath the banner.
- The learner dashboard does not use the shared `.reveal` entrance animation. Its `ResizeObserver` updates offsets only when the header or banner changes size; it does not run on scroll. These were not the likely sources of the reported hitch.
- The code inspection identifies likely causes, but a device performance trace was not captured, so the exact frame-time impact has not been measured.

## Second-pass scroll diagnosis

- A second source audit found no continuous learner-page keyframe animation, `requestAnimationFrame` loop, or scroll-event handler in the shared dashboard scripts. The mascot panel has a brief open animation and the mascot image has a drop shadow, but neither runs continuously while scrolling.
- The learner header is still `position: sticky`; the banner is normal-flow only at widths of 760 CSS pixels and below. The mobile tab bar remains `position: fixed`. These are the remaining viewport-attached elements and are the most relevant CSS to test for the reported movement.
- The 760 px cutoff leaves widths from 761–980 on the tablet-style learner rules, where the masthead is still sticky. A phone in landscape can fall in this range, so the earlier banner change did not cover every mobile orientation.
- WebKit's public [iOS 26 scrolling issue](https://bugs.webkit.org/show_bug.cgi?id=297779) documents reports of fixed controls moving as scroll direction/browser chrome changes and sticky elements shifting after keyboard dismissal. This makes an iOS viewport/scrolling issue plausible, but it does not prove this dashboard is affected by that same bug: the issue has to be reproduced on the learner's actual iPhone and browser.
- Apple's [Safari viewport documentation](https://developer.apple.com/library/archive/documentation/AppleApplications/Reference/SafariWebContent/UsingtheViewport/UsingtheViewport.html) explains that the iOS layout viewport and visible area can differ. Desktop responsive emulation therefore cannot verify Safari's browser-chrome behavior or establish the cause of device-specific jank.
- The remaining `IntersectionObserver` only toggles `division-masthead-scrolled` when the banner crosses the viewport. Its styles reposition the navigation sidebar; it does not directly move the header or banner. It may cause a small one-time style recalculation at that threshold, but it is not a strong explanation for continuous freezing.
- Next verification should use an actual iPhone Safari recording and Safari Web Inspector timeline, both before and after opening/dismissing the keyboard. Record the iOS version and browser. This distinguishes browser viewport movement from main-thread layout/paint stalls before changing sticky behavior or removing persistent navigation.
