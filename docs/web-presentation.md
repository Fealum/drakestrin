# Web presentation

Blade provides the document order and the controls for the active Laravel site. Keep navigation, data, and form actions usable in that order. Use the existing button, icon, avatar, and disclosure components for repeated patterns. Style the component class and use `data-*` for script-specific lookup. Keep IDs used by links, labels, HTMX, and JavaScript stable while migrating their consumers.

## Migration inventory

| Area | Presentation sources | Behaviour and compatibility |
| --- | --- | --- |
| Site shell | Main Blade layout, shared typography, header photos, site logo, ornament, breadcrumb and button styles | `#nav`, `#nav-open`, `#sidebar`, `#userbar`, keyboard focus, login field names, SEO metadata, HTMX CSRF |
| Reading and profiles | Home, encyclopedia, dictionary, user, character and register modules | Stored HTML and BBCode, translations, linked avatars, character selection, registration and password forms |
| Forum | Board, thread and forum post rules, action crests | Filter URLs, both paginations, `#post…`, `#post-composer`, quote action and HTMX form replacement |
| Composer | Thread styles, reusable picker, toolbar, button and disclosure components | `#newpost`, form `intent` and `elements` names, Alpine refs, HTMX responses, ordinary submissions |
| Kontor | Company, inventory and shared controls, SVG symbols | `#site-…`, company dialog and form IDs, selected tab and no-script fragment navigation |
| Atlas | Territory styles, D3-generated SVG and coat-of-arms images | GeoJSON routes, links to provinces and towns, underlying server-rendered list |

## Visual reference

Use the isolated testing database and the existing composer and company fixtures. With `test-web` running, run `tests/Browser/presentation.mjs` in the same Chromium container as the composer and company regressions. Use `--reference` on the original code. The scripts use the same test data, a fixed banner photo, and loaded fonts at 1440, 768, 390, and 320 px. Compare `presentation-before` and `presentation-after` under `storage/app/testing`. The separate `design/probe-v0.1` remains a reference for a future design.

## CSS order

`public/css/site.css` declares the cascade order. `drachenstein.css` sets the current typography, colours and decorative assets. `base.css` styles HTML elements, `layout.css` defines the shared page frame, and the component styles cover shared controls. A `css` key on the Blade layout adds a page stylesheet in the `pages` layer. Kontor's generated fragment-to-tab rules share that layer and derive their appearance from its theme variables.
