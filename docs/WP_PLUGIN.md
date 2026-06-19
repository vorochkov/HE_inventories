# HE Maps Data Sync — Developer Guide

WordPress plugin that pulls data from public Google Sheets and writes JSON/CSV files used by HE maps and online tables on the site.

**Single source file:** `he-maps-data-sync.php`  
**Admin location:** Tools → HE maps data  
**Output directory:** `wp-content/uploads/json_and_csv/`

> Related documentation:
> - Non-technical data update steps (start here for editors) → [`docs/DATA-UPDATE-GUIDE.md`](docs/DATA-UPDATE-GUIDE.md)
> - Website pages that render the maps/tables → [`docs/FRONTEND.md`](docs/FRONTEND.md)
> - Frontend embed source → `frontend-embeds/he-research-centers.html`, `frontend-embeds/he-academic-programs.html`

---

## Purpose

The site frontend (maps and HTML tables) reads static files from `uploads/json_and_csv/`:

| Output file | Used for |
|-------------|----------|
| `he_research_centers.json` | Map markers for research centers |
| `he_research_centers.csv` | Online table for research centers |
| `he_academic.json` | Map markers for universities (academic programs) |
| `he_academic.csv` | Online table for academic programs |

This plugin replaces the manual workflow of running local Python scripts and uploading files. The transformation logic is ported from:

- `maps_he_centers/to_json.py` and `prepare_html.py` (research centers)
- `maps_he_centers/Academ programs/to_json.py` and `prepare_csv.py` (academic programs)

---

## High-level flow

```
Google Sheets (public CSV export URL)
        │
        ▼
  wp_remote_get()  ──►  CSV string
        │
        ▼
  Parse & validate columns
        │
        ├── Research: extract "JS array of objects" → JSON array
        │              filter columns → CSV
        │
        └── Academic:  Universities tab → parse JS objects → JSON
                       Programs tab     → filter columns      → CSV
        │
        ▼
  wp-content/uploads/json_and_csv/*.json|csv
```

Sync is **manual only** (admin button click). There is no WP-Cron job.

---

## Google Sheets access

No Google API key is used. The plugin downloads CSV via the public export URL:

```
https://docs.google.com/spreadsheets/d/{SPREADSHEET_ID}/export?format=csv&gid={TAB_GID}
```

**Requirements:**

- Each spreadsheet must be shared as **“Anyone with the link can view”** (or equivalent public read access).
- If the sheet is private, Google returns an HTML sign-in page; the plugin detects this and reports an auth error.

**Spreadsheet references:**

- **Research centers:** one spreadsheet, one tab (gid configured in admin or baked into the default URL).
- **Academic programs:** one spreadsheet, two tabs — **Universities** (for JSON/map) and **Programs** (for CSV/table). Each tab has its own gid.

To find a tab gid: open the tab in the browser and copy the number after `gid=` in the URL (`#gid=123456789`).

---

## Configuration (wp_options)

Settings are saved from the admin **Settings** form.

| Option key | Description |
|------------|-------------|
| `he_maps_research_page_name` | Label on the research sync button |
| `he_maps_academic_page_name` | Label on the academic sync button |
| `he_maps_research_spreadsheet_url` | Full Google Sheets URL (display + source for ID/gid parsing) |
| `he_maps_research_spreadsheet_id` | Parsed spreadsheet ID |
| `he_maps_research_tab_gid` | Tab gid for research export |
| `he_maps_academic_spreadsheet_url` | Full Google Sheets URL for academic workbook |
| `he_maps_academic_spreadsheet_id` | Parsed spreadsheet ID |
| `he_maps_academic_universities_gid` | Universities tab gid |
| `he_maps_academic_programs_gid` | Programs tab gid |

If an option is empty, the plugin falls back to PHP constants at the top of the file:

- `HE_MAPS_RESEARCH_SPREADSHEET_ID`
- `HE_MAPS_ACADEMIC_SPREADSHEET_ID`
- `HE_MAPS_RESEARCH_TAB_GID`

---

## Code structure

The file is organized in sections (see comments in `he-maps-data-sync.php`):

### 1. Settings helpers

- `he_maps_parse_google_sheet_ref()` — extracts spreadsheet ID and optional gid from a URL or bare ID.
- `he_maps_get_*()` — read options with constant fallbacks.

### 2. Google Sheets fetch and CSV parsing

- `he_maps_gs_export_csv_url()` — builds export URL.
- `he_maps_json_csv_dir()` / `he_maps_ensure_json_csv_dir()` — resolve and create output folder. Uses `wp_upload_dir( null, false )` so WordPress does **not** try to create `uploads/YYYY/MM` (only `json_and_csv` is needed).
- `he_maps_fetch_google_sheet_csv()` — HTTP GET with 90s timeout; validates response.
- `he_maps_parse_csv_string()` — parses CSV into `[ headers, rows-as-assoc-arrays ]`.

### 3. Data transformation

**Research centers**

- Column `JS array of objects` contains pseudo-JavaScript object literals, e.g. `{name: 'Foo', lat: 12.3, lon: 4.5}`.
- `he_maps_research_parse_js_objects_column()` regex-parses these into PHP arrays for JSON output.
- CSV output keeps columns: `N`, `Research center`, `Host organization`, `Country`, `Website`, `Focus areas`.

**Academic programs**

- **Universities tab:** same `JS array of objects` column; each cell is one object with fields `name`, `lat`, `lon`, `description`. Parsed by `he_maps_academic_parse_row()` (handles quoted strings with commas and escape sequences).
- JSON is built by `he_maps_academic_to_json_text()` so numeric lat/lon appear unquoted, matching the Python exporter.
- **Programs tab:** CSV output with columns `Program`, `University`, `Country`, `Website`, `Level`, `Description`.

### 4. Sync jobs

- `he_maps_sync_research_centers()` → `he_research_centers.json` + `he_research_centers.csv`
- `he_maps_sync_academic_programs()` → `he_academic.json` + `he_academic.csv`

Both return `true` on success or `WP_Error` with a user-facing message.

### 5. Admin UI

- Registered under **Tools** via `add_management_page()`.
- Capability: `manage_options`.
- Two POST actions with nonces:
  - `he_maps_save_settings` — save labels, URLs, gids.
  - `he_maps_sync` — run research or academic sync (`he_maps_action` = `research` | `academic`).

---

## Expected sheet columns

### Research centers tab

Required headers (exact names):

- `N`
- `Research center`
- `Host organization`
- `Country`
- `Website`
- `Focus areas`
- `JS array of objects` (for JSON only; not written to output CSV)

### Academic — Universities tab

- `JS array of objects` — each non-empty cell: `{name: '…', lat: …, lon: …, description: '…'}`

### Academic — Programs tab

- `Program`, `University`, `Country`, `Website`, `Level`, `Description`

Missing columns cause a `WP_Error` and no files are partially updated for that run (the job stops at validation).

---

## Error handling

All sync steps propagate `WP_Error`. Common cases:

| Code | Cause |
|------|--------|
| `auth` | Google returned HTML sign-in page |
| `http` | Non-200 or empty response from export URL |
| `headers` / `col` | Expected column missing in CSV |
| `parse_js` / `bad_row` | Malformed JS object cell |
| `options` | Academic university/program gid not configured |
| `write` / `write_json` | Cannot write to `uploads/json_and_csv` (permissions) |

Admin notices show `get_error_message()` text.

---

## Deployment checklist

1. Copy `he-maps-data-sync/` to `wp-content/plugins/`.
2. Activate **HE Maps data sync** in WP admin.
3. Ensure `wp-content/uploads/` is writable (plugin creates `json_and_csv/` on first sync).
4. Open **Tools → HE maps data**, set spreadsheet URLs and gids, **Save settings**.
5. Run both sync buttons and confirm four files appear under `uploads/json_and_csv/`.
6. Verify frontend maps/tables load the new data (may require cache busting if a CDN is used).

---

## Extending the plugin

**Change output paths or filenames** — update paths in `he_maps_sync_research_centers()` and `he_maps_sync_academic_programs()`.

**Add a third dataset** — follow the same pattern: fetch CSV → validate headers → transform → `file_put_contents`. Register a new admin button and option keys.

**Automate sync** — hook `he_maps_sync_*` to `wp_schedule_event()` or an external cron hitting a custom REST endpoint (not implemented today).

**Private sheets** — would require Google Service Account or OAuth; the current design intentionally avoids API credentials.

---

## Related local tooling

Python scripts under `maps_he_centers/` can still be used for offline development. They read the same Google Sheets export URLs (or env vars `HE_ACADEMIC_UNIVERSITIES_GID`, `HE_ACADEMIC_PROGRAMS_GID` for academic tabs). Output format should match what this plugin writes so the frontend behaves identically.
