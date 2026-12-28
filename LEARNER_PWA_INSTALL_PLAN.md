# iSchool installation from the shared mobile homepage

## Placement and entry flow

Place **Install iSchool App** in the upper-left space marked in the reference, aligned with the theme switch and above the school division logo. Match Light Mode's rounded pill, gray gradient, inset shadow and raised circular icon. Use a download icon and a 44 CSS pixel touch height. At widths of 360 CSS pixels or less, shorten the visible label to **Install App** and retain **Install iSchool App** as its accessible name. **Get Started** stays in its existing position below the artwork.

This screen appears before iSchool knows the visitor’s role. Installation opens the shared homepage. Get Started opens the existing sign-in form, and the authenticated account determines the destination.

## Implementation

1. Add the install control to `pages/public/index.php` immediately before the theme toggle. In `assets/css/homepage-signin.css`, use the existing mobile breakpoint and align the two controls on the same row. Account for device safe areas and provide visible keyboard focus in both themes. Hide Install while `.homepage-mobile-login-active` is present and re-evaluate eligibility on Back.
2. Link the manifest and Apple touch icon in the homepage’s own head. Use an app-base-relative stable ID, scope and start URL pointing to the shared homepage. Include the app name, standalone display, theme colors, 192 px and 512 px icons, and a maskable icon. Verify resolution at the deployed root and at XAMPP’s `/ischool/`. Keep tab IDs, QR flow parameters, credentials and role hints out of the launch URL.
3. Capture a supported browser’s install event early. Reveal the button when the prompt is available. A tap consumes the saved event once. Handle dismissal, rejection, and rapid taps without navigating or opening sign-in. Hide the control in standalone mode and on installation. [Browser install UI guidance](https://developer.mozilla.org/en-US/docs/Web/Progressive_web_apps/How_to/Trigger_install_prompt)
4. In iPhone Safari, the same button opens instructions for Share → Add to Home Screen → Open as Web App, if shown → Add. Restore focus to Install on close. Other unsupported browsers retain the existing Get Started action. [Apple’s iPhone guide](https://support.apple.com/guide/iphone/iphea86e5236/ios)
5. Keep this release online. Account pages, grades and QR cards continue through the existing session checks. Leave the existing teacher presentation worker registration in place. A learner install must never replace its registration or cache authenticated responses.

## Release checks

| Scenario | Pass condition |
| --- | --- |
| Public homepage, signed out | A first-time visitor on a supported phone can install before entering credentials. Tapping Install never opens or submits the form. |
| Mobile sign-in and browser history | Get Started opens the existing form once, focuses the identifier and hides the hero actions. Back returns to the hero. Validation, password recovery and the teacher QR deep link still work. |
| Android Chrome and iPhone Safari | Test on physical devices over HTTPS. Dismiss and retry the available install flow. Accept, launch the icon and verify that standalone opens the shared homepage. Sign in with a learner account and reach the learner dashboard. |
| Shared device and other roles | After logout, another account reaches only its authorized pages. Staff sign-in follows the existing role routing. Teacher slide generation still works. |
| Responsive layout | At widths of 320, 360, 390 and 440 CSS pixels, check that Install and the theme switch remain side by side above the division logo. Check both themes with larger text, keyboard focus and a screen reader. Get Started continues to open sign-in. |
| Missing prompt or network failure | No empty install slot or dead button. A prompt failure leaves Get Started usable. Offline launch cannot expose a previous user’s data. |
| Deployment and removal | Check manifest MIME type, icons and launch URL on local and preview hosts. If installation fails, withdraw the install action while preserving the shared homepage and launch URLs for existing installations. |
