# Portal Landing Page Redesign Plan

## Goal

Apply the supplied reference to phone layouts only. Preserve the existing desktop homepage, including its classroom background, learner progress hero, audience strip, detailed portal cards, and feature illustration. On phones, present the portal intro, softened classroom wash, “Find your portal” panel, four cards in a 2-by-2 grid, role chips, and a simplified navy feature section. The reference is visual guidance; the phone frame, status bar, and home indicator are mockup chrome and are not part of the website.

The latest reference uses a 2-by-2 mobile card grid. That replaces the compact three-card row from the previous mobile layout direction.

## What the reference is doing

1. **Header:** A solid white bar keeps the DepEd seal and wordmark prominent. The wordmark uses navy with a red “Portal” accent; the small division tagline sits underneath. A hamburger and dark navy “Get started” button complete the row.
2. **Soft classroom backdrop:** A classroom photo sits behind the page content at low contrast. A white veil washes it out so it suggests a school setting without competing with text.
3. **Portal introduction:** A small uppercase eyebrow, large navy heading, and short muted-blue description establish the section before the cards.
4. **Portal panel:** A pale blue-white rounded container groups the “Find your portal” heading, one-line helper text, mascot, cards, and role chips into one clear unit.
5. **Mascot:** A friendly learner illustration sits at the panel’s upper-right edge. It adds warmth while staying outside the text and card reading paths.
6. **Role cards:** Four cards use a 2-by-2 grid. Each has a role-colored icon badge, a top-right circular arrow control, a bold title, and a short two-line description. Soft tints distinguish learner, teacher, coordinator, and school-head roles. The active learner card has a clear blue outline and slightly stronger shadow.
7. **Role chips:** Four pill controls sit below the cards. The active chip is gold; the others are white with light shadows. Their state matches the highlighted card.
8. **Feature band:** A full-width navy section follows the portal panel. It uses a small uppercase kicker, a large two-line heading with a gold phrase, readable white copy, and a gold text link. It avoids a second competing illustration.
9. **Visual system:** Rounded corners, ample spacing, restrained shadows, navy/red/gold accents, and Manrope/DM Sans typography make the page feel consistent and touch-friendly.

## Implementation mapping

- `pages/public/index.php` keeps the original desktop sections and adds mobile-specific helper text, concise card descriptions, and role chips.
- `assets/css/public-home.css` scopes the refreshed portal presentation and simplified feature band to phone widths and lowers the classroom background opacity on phones; desktop rendering stays with the existing shared styles.
- `assets/js/public-portals.js` synchronizes each role chip’s pressed state with the selected card.
- `assets/css/brand.css` and `assets/css/style.css` remain the shared style layers; the new landing-page rules are isolated in the dedicated public-home stylesheet.
- `includes/header.php` provides the white branded header and guest/signed-in actions.
- `assets/images/home-teacher-classroom.png` is the existing classroom photograph for the faded background.
- `assets/images/depedmascot-wave.png` is an existing transparent learner illustration that closely matches the reference mascot.

## Implementation sequence

### 1. Preserve desktop and adapt the phone layout

- Keep the original hero progress illustration, audience trust strip, detailed portal cards, and feature illustration on desktop.
- On phones, hide the bulky hero and trust strip so the role heading and portal cards lead the page. Restore the classroom wash and compact “Find your portal” panel for that viewport.
- Keep the existing signed-in behavior: authenticated users see “My dashboard”; guests see the appropriate sign-in or account path.

### 2. Build the softly washed classroom background

- Preserve the existing `home-teacher-classroom.png` backdrop on desktop and phones; do not add another background asset.
- Replace the current plain image-opacity treatment with a layered white gradient over the image. Tune the image to roughly 10–14% visual strength, adjusting after a phone-size preview.
- Keep the header solid white and the text/card surfaces mostly opaque so contrast remains dependable.
- Scope the background to the public landing page and prevent horizontal overflow from the background layer.

### 3. Rebuild the portal panel and role cards

- Wrap the portal title, helper text, mascot, cards, and role chips in one pale blue-white panel with a large radius and consistent inner spacing.
- Add the short red vertical marker beside “Find your portal”; keep the subtitle directly below it.
- Place `depedmascot-wave.png` at the panel’s upper-right edge, sized and clipped so it does not overlap the heading or cards. Give it concise alt text if it conveys meaning; otherwise mark it decorative.
- Replace the narrow mobile row with a 2-column by 2-row grid. Preserve four columns on wide screens and use two columns on tablet and phone widths.
- Give each role card a light role tint, generous padding, 20–24px corners, a thin neutral border, and a soft shadow. Use larger colored icon badges and circular arrow controls with at least 44px touch targets.
- Keep titles and descriptions readable at phone widths. Use concise descriptions so each card stays balanced without truncating its text.
- Highlight the selected card with a blue border and subtle focus ring; use the learner card as the initial selection shown in the reference.
- Make each card’s destination clear and preserve the current guest and signed-in destinations. Keep keyboard focus visible and give arrow-only controls accessible names.

### 4. Add synchronized role chips

- Add Learners, Teachers, Subject Coordinators, and School Heads chips below the grid.
- Implement them as accessible buttons with an explicit selected state. Selecting a chip highlights its matching card; all four cards stay visible.
- Keep all four chips visible on standard phones with compact horizontal spacing. On narrow phones, wrap the chips into two rows instead of clipping a label. Keep each button large enough to tap.
- Support keyboard activation and expose selection through `aria-pressed` or an equivalent tab pattern.

### 5. Simplify the lower feature section on phones

- Restyle the feature band to the reference’s navy treatment on phones, with white heading text, gold emphasis, concise white copy, and a gold link.
- Hide the browser-window metrics mockup and floating note on phones; retain both on desktop.
- Retain the remaining lower-page content after this section only if it does not repeat the same portal call to action.

### 6. Tune the header and responsive behavior

- Keep the division seal, navy/red wordmark, and tagline. Match the reference’s compact mobile spacing and navy hamburger strokes.
- Use a dark navy rounded “Get started” action for guests. Keep the signed-in “My dashboard” action and sign-out behavior intact.
- Check the layout at narrow phone, standard phone, tablet, and desktop widths. Keep desktop sections unchanged; prevent title wrapping, clipped card copy, chip overflow, and mascot overlap on phones.
- Respect reduced-motion preferences and provide a visible focus style for cards and chips.

## Files expected to change

- `pages/public/index.php` — preserve desktop sections and add mobile-specific portal descriptions and controls.
- `assets/css/public-home.css` — mobile classroom wash, portal panel/cards/chips, and feature-band refinements.
- `assets/js/public-portals.js` — synchronized chip and selected-card behavior.
- `includes/header.php` — conditional loading of public-home assets; current guest/signed-in routing is preserved.

## Review checklist

- At phone width, the portal intro, 2-by-2 role cards, and role chips lead into the navy feature band.
- The classroom remains recognizable but faint; headings and card copy remain easy to read over it.
- Each card’s role, description, and destination remain understandable and operable by touch and keyboard.
- Selected chip and selected card always agree.
- Desktop retains the existing hero, trust strip, detailed portal cards, and feature illustration.
- Guest and signed-in dashboard links continue to use the current tab/session context.
