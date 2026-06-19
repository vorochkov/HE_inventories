# How to Update the HE Inventory Data (Google Sheets → Website)

**Read this first.** This is the main, non-technical guide for everyone who keeps the
two inventories up to date:

- **Inventory of HE Research Centers** — [public page](https://highered-change.org/index.php/inventory-he-centers/)
- **Inventory of HE Academic Programs** — [public page](https://highered-change.org/index.php/inventory-he-academic-programs/)

You do **not** need to be a programmer. You only:

1. Edit data in Google Sheets (Part 1 & Part 2).
2. Click an update button in the WordPress admin (Part 3).

After that, the map and table on the website refresh automatically.

> Need deeper technical detail? See the developer docs:
> - Plugin internals → [`WP_PLUGIN.md`](WP_PLUGIN.md)
> - Website pages (maps/tables) → [`FRONTEND.md`](FRONTEND.md)

---

## How it works (the big picture)

```
   You edit Google Sheets  ──►  You click "Update…" in WordPress  ──►  Website updates
        (Part 1 & 2)                      (Part 3)                    (map + table)
```

The website does **not** read Google Sheets directly. Your edits appear online only
**after** you run the update in WordPress (Part 3). Until you do that, the live site
keeps showing the previous data.

### Golden rules (apply to every sheet)

- **Do NOT rename column headers.**
- **Do NOT change the order of columns.**
- **Do NOT delete the helper columns** (`JS array of objects`, `Number of academic programs`).
- When a value (organization, university, country) repeats, **type it identically**
  every time — same spelling, spacing, and capitalization. The map groups and links
  rely on exact matches.
- The spreadsheets must stay shared as **"Anyone with the link can view"**, otherwise
  the website update will fail.

---

## Part 1 — Research Centers sheet

Spreadsheet:
[HE_Research_Centers_2025](https://docs.google.com/spreadsheets/d/1nt5VyG5ULwY4i-EvgmISdxr_pMaBIczZAldcMTWVteI/edit?gid=642271058#gid=642271058)

Fill in these columns for each research center:

| Column | What to enter |
|--------|---------------|
| **Research center** | Name of the center. |
| **Host organization** | The hosting organization. If the organization repeats elsewhere in the list, write the name **identically**. |
| **Country** | Country. If the same country appears elsewhere in the list, write it **identically**. |
| **Website** | Full link to the center's website. |
| **Focus areas** | Choose from the allowed list on the separate tab: [Focus areas list](https://docs.google.com/spreadsheets/d/1nt5VyG5ULwY4i-EvgmISdxr_pMaBIczZAldcMTWVteI/edit?gid=645604476#gid=645604476). |
| **Emails** | Contact email(s). |
| **JS array of objects** | **Do not type this by hand.** Drag/copy the formula down from the rows above (it builds itself automatically). |
| **Latitude** and **Longitude** | The center's coordinates (see below). |

**Coordinates (Latitude / Longitude):**
- Find them on Google Maps: **right-click** the location, then **click the coordinates**
  that appear (this copies them). Any reliable source works.
- ⚠️ **The decimal separator must be a dot (point), e.g. `52.3702` / `4.8952`.**

All other columns are optional.

---

## Part 2 — Academic Programs (two tabs)

This inventory uses **two tabs in the same spreadsheet**, and you must fill **both**.

### 2a. Programs tab

[Programs tab](https://docs.google.com/spreadsheets/d/1wRkS1O33CUSgbnKyPlGuRmX2af7jgvWEJ-CDGJIWuCw/edit?gid=615536672#gid=615536672)

Fill in these columns for each program:

| Column | What to enter |
|--------|---------------|
| **University** | University name. If it repeats, write it **identically** every time. |
| **Program** | Program name. |
| **Country** | Country. If it repeats elsewhere, write it **identically**. |
| **Level** | `Master's` or `Ph.D.` |
| **Website** | Full link to the program page. |
| **Description** | Short description of the program. |

### 2b. Universities tab

[Universities tab](https://docs.google.com/spreadsheets/d/1wRkS1O33CUSgbnKyPlGuRmX2af7jgvWEJ-CDGJIWuCw/edit?gid=1591061788#gid=1591061788)

This tab places one map marker per university. Fill in:

| Column | What to enter |
|--------|---------------|
| **University** | Must **exactly match** the university name used on the Programs tab. |
| **Country** | Must **exactly match** the country used on the Programs tab. |
| **Number of academic programs** | **Do not type by hand.** Drag/copy the formula down from the rows above. |
| **JS array of objects** | **Do not type by hand.** Drag/copy the formula down from the rows above. |
| **Lat** and **Lon** | The university's coordinates (see below). |

**Coordinates (Lat / Lon):**
- Find them on Google Maps: **right-click** the location, then **click the coordinates**.
- ⚠️ **The decimal separator must be a dot (point), e.g. `48.4092` / `15.6141`.**

### ⚠️ Coordinates: always use a dot

In **both** inventories, coordinates use a **dot** as the decimal separator
(`52.3702`, not `52,3702`). Using a comma can make a marker disappear from the map —
double-check before saving.

---

## Part 3 — Publish your changes to the website

Editing the sheets is **not** enough — you must push the changes to the site.

1. Log in to the WordPress admin of the site.
2. Open **Tools → HE maps data**:
   [https://highered-change.org/wp-admin/tools.php?page=he-maps-data-sync](https://highered-change.org/wp-admin/tools.php?page=he-maps-data-sync)
3. Click the button for the inventory you changed:
   - **Update research centers data** — after editing the Research Centers sheet.
   - **Update academic programs data** — after editing **either** Academic tab.
4. Wait for the green success message.
5. Open the public page and refresh to confirm your changes appear.

> If you changed both inventories, click **both** buttons.

### One-time settings (usually already done)

The same admin page has a **Settings** section with the spreadsheet links, tab GIDs,
and button labels. These are normally set once. If the academic update complains that
GIDs are missing, see the developer docs ([`WP_PLUGIN.md`](WP_PLUGIN.md)) or ask
a developer to fill them in.

---

## Troubleshooting

| Symptom | Likely cause / fix |
|---------|--------------------|
| Update button shows a **sign-in / HTTP error** | The spreadsheet is no longer shared publicly. Set sharing back to "Anyone with the link can view". |
| Error: **"missing column …"** | A header was renamed or a column reordered. Restore the exact header name and order (Golden rules). |
| A **marker is missing** on the map | The row's coordinates are empty or use a comma instead of a dot. Use a dot, e.g. `52.3702`. |
| A **table cell is empty** for everyone | A header name was changed and no longer matches what the website expects. Restore it. |
| Site looks unchanged after update | You edited the sheet but didn't click the matching **Update…** button (Part 3), or the page is cached — refresh / clear cache. |
| Academic update says **GIDs not set** | The Universities/Programs tab GIDs are missing in Settings — see [`WP_PLUGIN.md`](WP_PLUGIN.md). |

If something here doesn't match what you see, contact a developer and point them to
[`WP_PLUGIN.md`](WP_PLUGIN.md) (plugin) and [`FRONTEND.md`](FRONTEND.md) (website pages).
