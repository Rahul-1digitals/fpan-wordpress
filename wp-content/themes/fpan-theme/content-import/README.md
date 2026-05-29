# Content import (theme module)

Portable presentation layer for the **FPAN Content** plugin (`wp-content/plugins/fpan-content`). Keeps import CPT templates and styles isolated from the rest of `fpan-theme`.

## Requires

- Plugin: `fpan-content` (activated)
- One line in the parent theme `functions.php`:

```php
require get_template_directory() . '/content-import/bootstrap.php';
```

## Port to another theme

1. Copy this entire `content-import/` folder into the new theme.
2. Add the `require` line above to `functions.php`.
3. Copy each file listed in `includes/types-registry.php` from `content-import/templates/` to the theme root `templates/` (WordPress FSE only loads templates from `templates/` at theme root).
4. Add matching `customTemplates` entries in `theme.json` (see `fpan-theme/theme.json`).
5. Install and activate the `fpan-content` plugin (or copy `wp-content/plugins/fpan-content`).

## Add a new imported type

| Layer | Action |
|-------|--------|
| Plugin | `wp-content/plugins/fpan-content/content-types/{type}.php` |
| Theme registry | `content-import/includes/types-registry.php` |
| Theme CSS | `content-import/assets/css/{type}.css` |
| FSE template | `content-import/templates/single-{type}.html` → copy to `templates/single-{type}.html` |
| Importer | `tools/wordpress-import-automation/src/import_manifest.py` → `RESOURCE_ENDPOINTS` |

## Bio (block editor)

Editors use the **block canvas** with a starter template (Image → Experience → List). **Position** is in the sidebar meta box (hero only).

| Layer | Source |
|-------|--------|
| Name | Post title |
| Position | Post meta `position` |
| Body | Block editor `content` — add/reorder blocks freely |

Frontend: `single-bio.html` renders `post-content` with class `bio-content`. Layout (image float-right, list as narrative text) lives in `assets/css/bio.css` and supports **simple import HTML** (`<img>`, `<h2>`, `<ul>`) and Gutenberg blocks — no block comments required in the CSV.

REST import: put simple HTML in the CSV `content` column (`<img>`, `<h2>Experience</h2>`, `<ul><li>…</li></ul>`); theme `bio.css` handles layout. Use `fields` for `position=…`.

## Bulk import

From site root:

```bash
cd tools/wordpress-import-automation
cp .env.example .env   # set WP_URL, WP_USER, WP_APP_PASSWORD
pip install -r requirements.txt
python src/import_manifest.py
```

CSV format: see `data/manifest.csv` and `tools/wordpress-import-automation/README.md`.
