# GOHEC Inventory Pages — Frontend Guide (Maps & Tables)

Developer documentation for the two public inventory pages on
[highered-change.org](https://highered-change.org):

| Page | Public URL | WordPress editor | Embed source file |
|------|-----------|------------------|-------------------|
| Research centers | [view](https://highered-change.org/index.php/inventory-he-centers/) | [post 154](https://highered-change.org/wp-admin/post.php?post=154&action=edit) | `frontend-embeds/he-research-centers.html` |
| Academic programs | [view](https://highered-change.org/index.php/inventory-he-academic-programs/) | [post 640](https://highered-change.org/wp-admin/post.php?post=640&action=edit) | `frontend-embeds/he-academic-programs.html` |

Each page is a single self-contained block (HTML + CSS + JS) pasted into a
WordPress **Custom HTML** block. There are **no iframes** — the map and table are
rendered directly in the page.

The `frontend-embeds/*.html` files are the **version-controlled source of truth**.
To change a page: edit the matching `.html` file here, then copy its contents into the
Custom HTML block of the corresponding WordPress post (154 or 640) and update the post.

> Related docs:
> - Plugin that produces the data files → [`WP_PLUGIN.md`](WP_PLUGIN.md)
> - Non-technical data update steps → [`DATA-UPDATE-GUIDE.md`](DATA-UPDATE-GUIDE.md)

---

## 1. How the pages get their data

Both pages read **static files** written by the `he-maps-data-sync` WordPress
plugin into `wp-content/uploads/json_and_csv/`:

| Page | Map source (JSON) | Table source (CSV) |
|------|-------------------|--------------------|
| Research centers | `he_research_centers.json` | `he_research_centers.csv` |
| Academic programs | `he_academic.json` | `he_academic.csv` |

```
Google Sheets ──(plugin: Tools → HE maps data)──► uploads/json_and_csv/*.json|csv
                                                          │
                                       fetch() JSON ──────┼────── Papa.parse() CSV
                                                          ▼              ▼
                                                   Leaflet map      DataTables table
```

The frontend never talks to Google directly. To change what appears on the map or
table, you update the Google Sheet and re-run the plugin sync (see the data guide).
Files are requested with a `?v=<timestamp>` query string to bypass browser/CDN cache.

---

## 2. Page layout (DOM)

Both embeds share the same structure and element ids (the academic page reuses the
`he-centers-*` ids on purpose so the CSS/JS stays identical):

- Intro paragraphs (static text, citation, license, "Download Excel", contact).
- `.map-container` → `#he-centers-map` — Leaflet map mount point.
- `.table-container`
  - `.table-header-row` → heading + `#clear-he-filters` button.
  - `.table-scroll` → `#he-centers-table` with **two header rows**:
    - Row 1: column titles (used for sorting).
    - Row 2: one `<input>` per column (per-column filters).
- `.cta-section` → external "Add / edit" form link.
- `#centers-panel` / `#programs-panel` — optional, only used if a tabbed layout is enabled.

The two header rows + `orderCellsTop: true` is what lets sorting stay on the title
row while the second row holds live filter inputs.

---

## 3. JavaScript flow

All code runs inside an IIFE. Entry point is `boot()`:

1. `unwrapWpBlockCover()` — removes theme `.wp-block-cover` wrappers that break layout.
2. `initTabsIfPresent()` — wires tab buttons only if both tabs + panels exist.
3. `loadCentersMarkers()` — fetch JSON → add Leaflet markers.
4. `initCentersTable()` — fetch CSV → build DataTables table + filters.
5. `invalidateMapSizeSoon()` — force Leaflet to recompute size once visible.

### Map

- `initCentersMap()` creates the Leaflet map once and caches it on `window.heCentersMap`.
  - World is locked to a single copy: `worldCopyJump:false`, `maxBounds`, `noWrap:true`.
- `loadCentersMarkers()` reads the JSON array. Each item must have `lat`, `lon`,
  `name`, and (optionally) `description`. Rows with non-numeric coordinates are skipped.
- Popup HTML is passed through `sanitizePopupHtml()` (tag whitelist) before display.

### Table

- `Papa.parse()` downloads and parses the CSV using the header row as object keys —
  **the JS column keys must match the CSV headers exactly** (see §4).
- Rows are built as HTML strings, then DataTables is initialized.
- The **Website** column shows a short "Website" link, but the raw URL is also placed
  in a hidden `<span class="table-search-hidden">` so column search still matches URLs.
- Default sort: Country, then the first text column. `pageLength: 50`.

### Filters, deep-linking & URL sync

This is the most intricate part and behaves the same on both pages, except for which
columns map to the URL parameters:

| Page | URL params | Mapped columns |
|------|------------|----------------|
| Research centers | `?center=…&country=…` | col 0 (Research center), col 2 (Country) |
| Academic programs | `?university=…&country=…` | col 1 (University), col 2 (Country) |

- Typing in a per-column input filters that column and calls `syncUrlWith…()` which
  writes `center/university` + `country` into the URL (and `#he-centers-table` anchor)
  via `history.replaceState`.
- `installFilterLinksHandler()` intercepts clicks on same-page links that carry these
  params (e.g. map popup links, or the cross-links generated inside the sheet's
  `JS array of objects`) and applies them as filters with `history.pushState` instead
  of reloading. Browser back/forward (`popstate`) restores the matching filter state.
- `applyFiltersFromCurrentUrl()` runs on load so a shared/bookmarked link opens with
  filters already applied and scrolls to the table.
- `#clear-he-filters` (shown only when a filter is active) resets everything.

### Academic-only: Description column

The academic table has a **Description** column rendered with a 3-line CSS clamp:

- `formatTextWithBreaks()` escapes text and converts newlines to `<br>`.
- `refreshDescriptionToggles()` measures each cell and shows a **Show more / Show less**
  button only when the text actually overflows. It must run after every DataTables
  `draw` (paging/sort/filter) and on `resize`, because clamp height changes.

---

## 4. Required CSV columns (must match exactly)

The frontend reads columns by name. Header text and spelling must match, or cells
render empty. Column **order** in the table is fixed by the `<thead>` and the row
build order in `initCentersTable()`.

**Research centers** (`he_research_centers.csv`):

```
Research center | Host organization | Country | Website | Focus areas
```

**Academic programs** (`he_academic.csv`):

```
Program | University | Country | Website | Level | Description
```

JSON for the maps is an array of objects with `name`, `lat`, `lon`, `description`.
For research centers `name` is built inside the sheet's `JS array of objects` column;
for academic the universities tab provides one marker object per university.

> Where these columns come from in Google Sheets and how the plugin transforms them
> is documented in [`WP_PLUGIN.md`](WP_PLUGIN.md).

---

## 5. Maintenance & common changes

**The map/table is empty or stale**
1. Confirm the data files exist and are recent: `wp-content/uploads/json_and_csv/`.
2. Re-run the plugin sync (Tools → HE maps data). See [`DATA-UPDATE-GUIDE.md`](DATA-UPDATE-GUIDE.md).
3. Hard-refresh the page (the `?v=` cache-buster usually handles this, but a CDN may cache).
4. Open the browser console — `JSON load error` / `CSV parse error` point to the failing file.

**A column shows blank for every row**
- The CSV header name changed in the sheet and no longer matches the JS key. Fix the
  sheet header back to the exact name in §4 (do **not** rename headers).

**Markers are missing for some rows**
- Those rows have empty or non-numeric `lat`/`lon`. Check coordinates in the sheet.
  Coordinates in both sheets must use a **dot** decimal separator (e.g. `52.3702`).

**Change the default sort, page size, or column filters**
- Edit the `DataTable({ order, pageLength, lengthMenu })` options in the embed.

**Add/remove a table column**
- Update three places consistently: the two `<thead>` rows, the row-building block in
  `initCentersTable()`, and (if it affects deep-link columns) the `eq(n)` indexes in
  the `syncUrlWith…` / `applyFilters` functions. Also update the CSV columns produced
  by the plugin (`WP_PLUGIN.md`).

**Restyle**
- All styles are in the `<style>` block at the top of each embed (no external CSS).

**Upgrade libraries**
- Versions are pinned in the CDN `<link>`/`<script>` tags (jQuery 3.6.0,
  DataTables 1.11.5, Leaflet latest, PapaParse 5.3.2). Test filtering, sorting, the
  description toggle, and the map after any bump.

---

## 6. Security notes

- All sheet-provided text is escaped via `escapeHtml()` before entering the DOM.
- Map popups allow only a small tag whitelist via `sanitizePopupHtml()`.
- Website links are validated by `safeUrl()` (http/https only) and rendered with
  `rel="noopener" target="_blank"`.
- Because authors can put `<a>`/`<b>` markup in the sheet (names/descriptions), keep
  the sanitizer in place — do not switch to raw `innerHTML` of unfiltered values.
