# WordPress bulk content import

Imports rows from CSV manifest file(s) in `data/` into WordPress via the REST API.

Which files to import is controlled by **`data/config.json`**:

```json
{
  "manifests": [
    { "file": "bio-cpt-manifest.csv", "limit": 2 },
    { "file": "news-post-manifest.csv", "limit": 5 }
  ]
}
```

Each entry can be a **filename string** (imports all rows) or an **object** with:

| Field | Meaning |
|-------|---------|
| `file` | CSV filename under `data/` |
| `limit` | Max rows to import from that file. Use `""` or omit for **all rows**. Use a number (e.g. `2`) for smoke tests. |

Files are imported in list order. CLI arguments override the config for one-off runs (always all rows for those files).
If `config.json` is missing, every `*.csv` in `data/` is imported (sorted by name).

Plugin lives on the WordPress site (not in this repo), e.g.  
`/Applications/XAMPP/xamppfiles/htdocs/fpan/wp-content/plugins/fpan-content`

## Prerequisites

1. Activate **FPAN Content** on the WordPress site
2. **Settings → Permalinks → Save**
3. Application Password for the import user
4. Copy `.env.example` → `.env` and set `WP_URL`, `WP_USER`, `WP_APP_PASSWORD`

The import user needs **Editor**, **Administrator**, or **FPAN Importer**.

## Run import

```bash
cd wordpress-import-automation
python3 -m venv .venv
source .venv/bin/activate
pip install -r requirements.txt

# Import manifests listed in data/config.json
python src/import_manifest.py

# Override config for this run only
python src/import_manifest.py bio-cpt-manifest.csv
python src/import_manifest.py news-post-manifest.csv bio-cpt-manifest.csv
```

Re-running is safe: upserts by **slug** per `resource_type` (same slug updates; new slug creates a new post).

**Featured images:** the importer looks up the media library by the external URL filename (exact match, then WordPress duplicate suffix, then normalized basename). If not found, it uploads using that filename. WebP/AVIF and other formats unsupported by the server are converted to JPEG before upload (requires Pillow). On local XAMPP, ensure `wp-content/uploads` is writable by Apache (e.g. `chmod -R ugo+w wp-content/uploads`).

## Import report CSV

Every run writes a filterable report:

- **Timestamped:** `reports/import-report_YYYY-MM-DD_HHMMSS.csv`
- **Latest copy:** `reports/import-report.csv` (overwritten each run)

Optional `report_path` in `data/config.json` sets a fixed report location. Override with `--report path/to/report.csv`.

| Column | Meaning |
|--------|---------|
| `import_status` | `ok`, `warning`, or `error` — filter on this |
| `slug` | Manifest slug |
| `page_title` | Post title |
| `resource_type` | `bio`, `post`, `page` |
| `manifest_file` | Source manifest CSV |
| `action` | `created`, `updated`, or `failed` |
| `post_status` | Draft/publish from manifest |
| `wp_post_id` | WordPress post ID |
| `wp_link` | Permalink |
| `featured_image_url` | URL from manifest |
| `featured_media_id` | Attachment ID when set |
| `featured_image_status` | `ok` paths: `reused`, `uploaded`; issues: `missing_in_manifest`, `upload_failed`, `not_applicable` |
| `position_meta` | Bio position value |
| `position_meta_status` | `ok`, `not_saved`, `missing_in_manifest`, `not_applicable` |
| `warnings` | Pipe-separated warning messages |
| `error_message` | Full error when row failed |
| `notes` | Featured image reuse/upload details |

Example: filter `import_status=warning` and read `featured_image_status=missing_in_manifest` for posts with no source image.

## CSV columns

| Column | Maps to |
|--------|---------|
| `page_title` | `title` |
| `slug` | `slug` (upsert key) |
| `content` | Post body HTML (Gutenberg blocks for news; simple HTML for bios) |
| `resource_type` | REST collection (`bio`, `post`, `page`) |
| `fields` | Meta key=value pairs (pipe-separated), e.g. `position=Job Title` for bios |
| `featured_image` | Optional image URL; reuses existing media by filename when found, otherwise uploads using the external basename |
| `status` | Post status (defaults to `draft` if omitted) |

News posts should use Gutenberg block markup (`<!-- wp:image -->`, etc.), not inline styles.

### Bio rows (`resource_type=bio`)

- `content`: Simple HTML — `<img>`, `<h2>Experience</h2>`, `<ul><li>…</li></ul>` (styled by theme `bio.css` on `.bio-content`)
- `fields`: `position=…` for hero subheading meta
- `featured_image`: usually empty (photo is the `<img>` in content)

Generate bio rows:

```bash
python manifest-creator/bio-manifest-creator/create_manifest.py
```

### News posts (`resource_type=post`)

- Markdown source: `artifacts/content_transformation_pipeline/markdowns/bs4_markdownify/news/*.md` (top-level only)
- `featured_image`: first image in the markdown (also omitted from body content)
- `fields`: empty
- “Also see” sections are stripped during manifest generation

Generate news rows:

```bash
python manifest-creator/post-manifest-creator/create_manifest.py
```

Copy generated manifests into `data/`:

```bash
cp manifest-creator/bio-manifest-creator/output/manifest.csv \
   wordpress-import-automation/data/bio-cpt-manifest.csv
cp manifest-creator/post-manifest-creator/output/manifest.csv \
   wordpress-import-automation/data/news-post-manifest.csv
```

## Manual editing in wp-admin

New Staff Bios open with a **starter block template**: Image → Experience heading → List. Position is edited in the **Staff Bio Details** sidebar box. Editors can add, remove, or reorder blocks anywhere in the canvas.

News posts use the standard post editor. Featured image appears in the theme single-post hero when set.

## Extend

Add new types in `RESOURCE_ENDPOINTS` inside `src/import_manifest.py` and register the CPT on the WordPress plugin.
