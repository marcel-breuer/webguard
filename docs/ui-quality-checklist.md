# WebGuard UI quality checklist

Apply this checklist to every user-facing change in navigation, dashboards,
monitoring list/detail pages, monitoring forms, status pages, and incident workbenches.

## Structure and interaction

- [ ] Automated axe-core scan passes WCAG 2.0, 2.1, and 2.2 A/AA rules; existing findings are tracked in the shrinking baseline.

- [ ] The primary task and next action are visible in the first viewport.
- [ ] Heading levels describe the page hierarchy and do not skip levels.
- [ ] Every interactive control has a visible label or accessible name.
- [ ] Disclosure controls are keyboard accessible and expose their expanded state.
- [ ] Keyboard focus is visible, follows a logical order, and never becomes trapped.
- [ ] Destructive actions are separated from primary actions and require confirmation.

## States and semantics

- [ ] Loading, empty, validation-error, and request-error states are present where async or conditional content exists.
- [ ] Status is communicated with text or an accessible label in addition to color.
- [ ] External links identify their destination and use safe target behavior.
- [ ] Internal/private content is never rendered in public pages or public API responses.
- [ ] English, German, French, Spanish, Italian, and Brazilian Portuguese copy remain understandable with longer translated labels.

## Responsive and visual quality

- [ ] The page has no horizontal overflow at 320px, 375px, and 390px widths.
- [ ] Primary controls remain touch-friendly and wrap without overlapping.
- [ ] Dark mode preserves readable contrast, focus visibility, and status meaning.
- [ ] `bun run frontend:contrast` passes for light, dark, status, focus, and glass token pairs.
- [ ] Reduced transparency and increased contrast produce solid, clearly separated surfaces; reduced motion removes nonessential animation.
- [ ] Tooltips and popovers remain readable, keyboard reachable, and persistent while hovered or focused.
- [ ] Spacing, button hierarchy, badges, and disclosure patterns reuse existing components.
- [ ] Reduced-motion preferences do not make the workflow unusable.

## Required smoke checks

## Keyboard and focus checklist

| Check | Code audit | Manual / axe |
| --- | --- | --- |
| Skip link targets the focusable `main#main-content` landmark | Verified | Still required |
| Dialog, sheet, popover and menu keyboard behavior follows the shared primitives | Verified in source; browser focus restoration and Escape behavior need runtime confirmation | Still required |
| SPA navigation updates the document title and announces it while moving focus to main | Verified in source | Still required |
| Focus visibility and sticky-header scroll clearance | Global focus outline and scroll padding present in source | Contrast and obscuration need manual/axe confirmation |
| All controls, drag/hover interactions, focus order and trap behavior | Partial source audit only | Full keyboard, VoiceOver and axe pass still required |

Run `bun run --cwd frontend a11y` and review the committed baseline at
`frontend/tests/a11y/baseline.json`. The baseline may only shrink. Automated
checks cover WCAG 2.0, 2.1, and 2.2 A/AA rules; manual keyboard and screen
reader review is still required.

For affected surfaces, run the relevant browser checks at 1280px and 390px:

- navigate to the page and verify the primary action;
- tab through navigation, filters/forms, disclosures, and the primary action;
- verify no console errors and no horizontal overflow;
- repeat the visible-content check in English, German, French, Spanish, Italian, and Brazilian Portuguese;
- verify public status pages do not expose internal incident metadata.

Record any skipped check and create a follow-up issue for unresolved accessibility,
responsive, contrast, localization, or console regressions.
