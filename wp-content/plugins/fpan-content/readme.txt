=== FPAN Content ===
Contributors: fpan
Requires at least: 6.4
Tested up to: 6.8
Requires PHP: 8.0
Stable tag: 0.3.0
License: GPLv2 or later

Modular custom post types and block-editor templates for CSV/bulk import (slug upserts).

== Description ==

Registers importable content types from `content-types/*.php`. Staff bios use the block editor with a starter template (image, Experience heading, list). Position is post meta for the hero. REST import sends block HTML in `content` and meta in `fields`.

== Adding a content type ==

1. Copy `content-types/bio.php` to `content-types/your-type.php`.
2. Change `post_type`, `labels`, `meta_fields`, and `rewrite`.
3. In the theme `content-import` module: add CSS, copy `templates/single-bio.html` to `single-{post_type}.html`, register in `theme.json` customTemplates.
4. In `tools/wordpress-import-automation/src/import_manifest.py`, add the type to `RESOURCE_ENDPOINTS`.
5. Settings → Permalinks → Save (or deactivate/reactivate plugin).

== Bulk import ==

See `tools/wordpress-import-automation/README.md` in the site root.
