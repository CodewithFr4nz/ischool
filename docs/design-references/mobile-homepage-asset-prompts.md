# Mobile Homepage Asset Prompts

Reference: [DepEd iSchool mobile homepage](deped-ischool-mobile-homepage-reference.png).

Use the supplied image as the visual source. Produce separate assets for placement behind editable HTML and SVG elements. Keep original assets and create versioned outputs.

## Teacher mascot generated

- Tool: built-in `image_gen`, reference-guided generation with `transparent_background: true`.
- Saved asset: [home-teacher-qr-mascot-v1.png](../../assets/images/home-teacher-qr-mascot-v1.png).
- Output: 1254 × 1254 PNG, 32-bit RGBA. Corner alpha is 0.
- Intended placement: upper-right of the lavender Teacher QR Attendance card.
- This is a reference-guided recreation; the source character's original illustration file was not supplied.

Exact submitted prompt:

```text
Use case: background-extraction / identity-preserve.
Asset type: transparent teacher mascot for a mobile school portal card.
Input image: the provided full DepEd iSchool homepage is the visual reference. The ONLY subject to extract and faithfully recreate is the female teacher character inside the upper-right lavender Teacher QR Attendance card, approximately x=640..790, y=700..885 of the 852x1846 reference.
Primary request: produce that same teacher character alone at high resolution on a genuinely transparent background. Match the reference's face, large warm brown eyes, round thin dark glasses, dark brown side-parted hair tied into a low bun on the viewer's right, friendly small smile, cream-white short-sleeve collared teacher blouse, blue lanyard and small ID badge, dark waistband, and the hand on the viewer's left holding up a black smartphone with a small QR graphic toward the viewer. Match the original pose, body proportions, waist-up crop, head angle, hand placement, hairstyle silhouette, clothing folds, and warm polished chibi illustration style. Preserve the soft dimensional shading, smooth highlights, subtle linework and original colors. The phone is upright beside her face, with white screen, tiny blue header and black QR pattern.
Composition: one single waist-up teacher, front view with the reference's slight turn, centered, all hair, phone, fingers and shoulders fully included, generous 8% transparent padding. Crisp clean alpha edges suitable for compositing onto a lavender card. Target a square 1024px canvas.
Constraints: no card, background, text labels, typography, icons, arrows, logos, badge caption, watermark, floor or cast shadow. Do not include the male student, other homepage elements or extra characters. Do not redesign the character or invent accessories. The QR is decorative artwork, not a working attendance credential. Preserve actual transparency.
```

## Student mascot planned

```text
Use case: background-extraction / identity-preserve.
Asset type: transparent student mascot for the blue Student Portal card.
Input: the supplied DepEd iSchool mobile homepage, specifically the boy in the top-left blue portal card.
Recreate that same boy alone on a genuinely transparent background. Preserve the dark tousled hair, large brown eyes, cheerful smile, white collared school shirt, blue lanyard and badge, backpack straps, waist-up crop, head angle and raised black smartphone on the viewer's right. The phone faces the viewer and shows a decorative QR pattern on a white screen. Match the reference's friendly polished chibi illustration, soft dimensional shading and clean edges. Preserve the reference pose and visible proportions.
Center the complete waist-up figure with a small transparent margin. Keep the character, hand and phone fully visible.
Exclude the card, graduation cap icon, title, badge text, arrows, scenery, extra characters, shadows, watermark and logos. Use actual transparency. The QR is artwork, not a real student credential.
```

## School hero background planned

```text
Use case: background-extraction / precise-object-edit.
Asset type: school-photo hero background for a mobile homepage.
Input: the supplied DepEd iSchool mobile homepage, specifically its upper-right school-building and Philippine-flag scene.
Reconstruct the same visible modern white school facade, dark window bands, diagonal roof edge, silver flagpole, Philippine flag, trees, pale blue sky and soft clouds. Keep the building on the right and lower-right with open pale sky toward the left. Preserve the reference camera angle, building proportions, flag orientation, bright daylight and soft photographic rendering.
Remove all website headline text, portal label, menu, overlaid waves, cards and UI elements. Complete only the areas those overlays obscure. Do not add people, vehicles, new buildings or unrelated scenery. Keep the source building sign as faithful as possible; avoid adding invented writing.
Deliver the background scene as a clean high-resolution image. The webpage will add its own gradient masks and SVG waves so the fade remains adjustable.
```

## Angled phone artwork planned

```text
Use case: background-extraction / precise-object-edit.
Asset type: transparent phone frame for the lower blue homepage banner.
Input: the supplied DepEd iSchool mobile homepage, specifically the angled phone at the lower-right.
Recreate its dark metallic rounded frame, glass highlights, front camera notch, right-side buttons, perspective angle and lower edge extending beyond the reference crop. Keep the top leaning to the right and the lower portion extending leftward as in the reference. Use a simple pale blue-white screen with no seal, logo, letters or QR code; exact screen branding will be composited separately.
Return only the phone on a genuinely transparent background, with clean alpha edges, no environment, hand, headline, waves, floor or watermark. Match the reference's softly rendered product-photo style and lighting.
```

The phone screen will receive the existing official seal, accurately typeset DepEd iSchool wordmark and traced blue waves in a perspective-aligned overlay. Do not depend on generated lettering for exact branding.

## Asset finishing

Inspect each generated image before use. Check transparent edges over both white and the intended role tint. Align artwork by its visible bounds, retain its proportions, and prevent cropping of hair, phone or fingers. Keep headings, badges, arrows, gradients and waves outside the generated artwork.

