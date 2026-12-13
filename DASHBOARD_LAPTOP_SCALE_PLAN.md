# Dashboard desktop scale plan

## Goal

Make desktop dashboards render at the visual size of 67% browser zoom while the browser remains at 100%. Keep the learner dashboard's mobile layout (up to 980px) and the gate guard's mobile layout (up to 820px) unchanged.

## Implementation

1. Apply a 67% CSS zoom to laptop-style landscape viewports and expand the layout width and height by the inverse factor so the scaled shell still fills the laptop viewport. Use the same viewport conditions as the homepage: widths from 981px through 1799px, or wider high-density / short-height screens.
2. Recalculate the shared teacher, school-head, subject-coordinator, and learner content columns using the expanded viewport width. Include the division banner, sidebar, footer, and collapsed-sidebar state.
3. Keep the standalone administrator and guard portals in their own desktop breakpoints, and restore desktop grid rules where 100% browser-width media queries would otherwise switch them to a narrower layout.
4. Leave learner viewports at 980px and below and guard viewports at 820px and below outside the scale rules.

## Applied

- Added the shared desktop scaling stylesheet and loaded it after each dashboard shell's existing CSS.
- Added viewport-compensated content widths for the shared dashboard shell and expanded the administrator and guard shell widths to prevent the content from bunching at the left.
- Added desktop breakpoint corrections for the shared shell, administrator panels, and guard attendance filters.
- A typical 1920×1080, standard-density monitor stays at its normal size. The CSS scale is active only for the laptop-style landscape viewport conditions above; physical monitor size cannot be detected from CSS.
- The browser zoom setting itself is not changed.
