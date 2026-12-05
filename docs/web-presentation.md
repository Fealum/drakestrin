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

Use the isolated testing database and the existing composer and company fixtures. With `test-web` running, run `tests/Browser/presentation.mjs` in the same Chromium container as the composer and company regressions. Use `--reference` on the original code. The scripts use the same test data, a fixed banner photo, and loaded fonts at 1440, 960, 830, 768, 390, and 320 px. Compare `presentation-before` and `presentation-after` under `storage/app/testing`. The separate `design/probe-v0.1` remains a reference for a future design.

## CSS order

`public/css/site.css` declares the cascade order. `drachenstein.css` sets the current typography, colours and decorative assets. `base.css` styles HTML elements, `layout.css` defines the shared page frame, and the component styles cover shared controls. A `css` key on the Blade layout adds a page stylesheet in the `pages` layer. Kontor's generated fragment-to-tab rules share that layer and derive their appearance from its theme variables.

## Pagination

Use `x-pagination` for numbered result pages. Give each navigation landmark a distinct label when it appears twice on a page. Keep ordinary links, identify the current page with `aria-current`, and show the first, last and neighbouring pages in long lists. [GOV.UK pagination guidance](https://design-system.service.gov.uk/components/pagination/)

Pass the existing base URL for path-based pagination and the first-page override where needed. For query-string pagination, use the paginator's URLs so its filters, page parameter name and any history snapshot are retained. The composer location picker uses submit buttons for its form action.

Pass the same paginator to `x-main-layout` to identify subsequent pages in the document title. Keep descriptive accessible names on the previous and next arrow links.

## Page grid

`--content-width` caps the shared frame and `--page-gutter` sets the minimum space at each edge. The desktop navigation, banner link and main content share those edges. The home cards and forum search use `--column-gap` within the frame. Encyclopedia articles and published post text are capped at `--reading-width`.

## Container queries

The forum search and topic list share a row when the content frame is wider than `58rem`. Posts and the composer use their own width and switch to their compact layouts at `46rem`. The portrait sits beside the post text in the wide layout and above it in the compact layout. These thresholds account for the two `1rem` page gutters at the former viewport breakpoints.

The character background fieldsets show choices and descriptions side by side above `36rem` of inner width. The compact layout puts a description directly below the selected choice.

Use named `inline-size` containers for layouts that depend on the space their parent provides. Keep viewport queries for changes to the site frame, such as the mobile main navigation. Check container layouts by changing the available content width at a fixed viewport size. [web.dev on container queries](https://web.dev/learn/css/container-queries)

## Inventory rows and poll styles

The wide company inventory uses a row subgrid so its headings, descriptions and lists share three tracks. The narrow layout stacks the sections in document order. [web.dev on subgrid](https://web.dev/articles/css-subgrid)

The composer poll has scoped rules for its editor and preview. General form rules provide the basic layout in browsers without `@scope`. The poll sets the shared fieldset margin because its grid already provides the spacing. [Chrome Developers on scope and specificity](https://developer.chrome.com/docs/css-ui/at-scope#scope_and_specificity)

## Typography checklist

- Keep font sizes relative to the user's settings. The site name and page title use `clamp()` with `rem` bounds and a small viewport contribution. Check that the text still grows as the effective viewport shrinks during zoom. [web.dev on fluid type](https://web.dev/articles/baseline-in-action-fluid-type)
- Review long headings with the site's fonts loaded. Allow the banner to grow with its text and balance the line breaks of short headings. Check that titles wrap beside their actions and that the reading column stays comfortable. [web.dev on typography](https://web.dev/learn/design/typography)
- Check new CSS against the browser support it needs. Treat balanced line breaks as a progressive enhancement. [web.dev Baseline](https://web.dev/baseline)
