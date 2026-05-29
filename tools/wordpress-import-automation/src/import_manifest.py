#!/usr/bin/env python3
"""
Import rows from CSV manifest file(s) in data/ into WordPress via REST API.

By default reads the manifest list from data/config.json, then imports those CSVs
in order. CLI arguments override the config. If config.json is missing, falls back
to every *.csv in data/ (excluding config.json).

Supported resource_type values: bio, post, page (see RESOURCE_ENDPOINTS).

CSV columns:
  page_title      -> title
  slug            -> slug (upsert key, matched with status=any)
  content         -> block editor content (Gutenberg block HTML)
  resource_type   -> REST collection (bio, post, page)
  fields          -> meta key=value pairs (pipe-separated), e.g. position=Operations Manager
  featured_image  -> optional image URL; reused from media library by filename when
                     possible, otherwise uploaded and set as featured_media
  status          -> post status (defaults to draft)

After each run a report CSV is written (default: reports/import-report.csv).
Filter import_status for ok, warning, or error. See featured_image_status and
error_message columns for per-row diagnostics.
"""

import argparse
import csv
import io
import json
import os
import re
from datetime import datetime, timezone
from pathlib import Path
from urllib.parse import urlparse

import requests
from PIL import Image, UnidentifiedImageError

ROOT = Path(__file__).resolve().parent.parent
DATA_DIR = ROOT / "data"
REPORTS_DIR = ROOT / "reports"
CONFIG_PATH = DATA_DIR / "config.json"
DEFAULT_ENV_PATH = ROOT / ".env.development"
DEFAULT_REPORT_PATH = REPORTS_DIR / "import-report.csv"

REPORT_FIELDS = [
    "import_status",
    "slug",
    "page_title",
    "resource_type",
    "manifest_file",
    "action",
    "post_status",
    "wp_post_id",
    "wp_link",
    "featured_image_url",
    "featured_media_id",
    "featured_image_status",
    "position_meta",
    "position_meta_status",
    "warnings",
    "error_message",
    "notes",
]

RESOURCE_ENDPOINTS = {
    "bio": "bio",
    "page": "pages",
    "post": "posts",
}


def normalize_env_value(key: str, value: str) -> str:
    value = value.strip()
    if key == "WP_APP_PASSWORD" and len(value) >= 2:
        if (value[0] == value[-1] == '"') or (value[0] == value[-1] == "'"):
            value = value[1:-1].strip()
    return value


def load_env(env_path: Path | None = None) -> None:
    path = env_path or DEFAULT_ENV_PATH
    if not path.exists():
        raise SystemExit(
            f"Env file not found: {path}. Copy .env.example to {path.name} first."
        )

    for line in path.read_text(encoding="utf-8").splitlines():
        line = line.strip()
        if line and not line.startswith("#") and "=" in line:
            key, value = line.split("=", 1)
            os.environ[key.strip()] = normalize_env_value(key.strip(), value.strip())


def parse_fields(raw: str) -> dict[str, str]:
    if not raw or not raw.strip():
        return {}

    parsed: dict[str, str] = {}
    for part in raw.split("|"):
        part = part.strip()
        if not part or "=" not in part:
            continue
        key, value = part.split("=", 1)
        parsed[key.strip()] = value.strip()

    return parsed


def format_wp_error(response: requests.Response) -> str:
    try:
        body = response.json()
    except ValueError:
        return response.text

    message = body.get("message", response.text)
    code = body.get("code", "")
    detail = f"{message} (HTTP {response.status_code})"
    if code:
        detail = f"{code}: {detail}"

    hints = {
        "rest_cannot_create": (
            " Assign the import user Editor, Administrator, or FPAN Importer."
        ),
        "rest_cannot_edit": (
            " Check Application Password in .env or user edit capability."
        ),
        "rest_not_logged_in": (
            " Check WP_USER and WP_APP_PASSWORD in .env."
        ),
        "rest_upload_unknown_error": (
            " WordPress could not write to wp-content/uploads."
            " Ensure the uploads directory is writable by the web server."
        ),
    }
    if code in hints:
        detail += hints[code]

    return detail


def wp_request(
    method: str,
    url: str,
    auth: tuple[str, str],
    payload: dict | None = None,
    *,
    params: dict | None = None,
):
    response = requests.request(
        method,
        url,
        auth=auth,
        headers={"Content-Type": "application/json"},
        json=payload,
        params=params,
        timeout=60,
    )
    if response.status_code >= 400:
        raise RuntimeError(f"{method} {url} failed: {format_wp_error(response)}")
    return response.json() if response.text else None


def find_by_slug(base_url: str, auth: tuple[str, str], endpoint: str, slug: str):
    url = f"{base_url.rstrip('/')}/wp-json/wp/v2/{endpoint}"
    response = requests.get(
        url,
        auth=auth,
        params={"slug": slug, "status": "any", "per_page": 1},
        timeout=30,
    )
    if response.status_code >= 400:
        raise RuntimeError(f"GET {url} failed: {response.text}")
    items = response.json()
    return items[0] if items else None


def fetch_post(base_url: str, auth: tuple[str, str], endpoint: str, post_id: int) -> dict:
    url = f"{base_url.rstrip('/')}/wp-json/wp/v2/{endpoint}/{post_id}"
    return wp_request("GET", url, auth, params={"context": "edit"})


CONVERT_EXTENSIONS = {".webp", ".avif", ".bmp", ".heic", ".heif"}
JPEG_EXTENSIONS = {".jpg", ".jpeg"}
PNG_EXTENSIONS = {".png"}


def upload_filename_as_jpeg(filename: str) -> str:
    """Derive a .jpg filename from names like photo.webp or photo.jpg.webp."""
    base = filename
    while Path(base).suffix.lower() in CONVERT_EXTENSIONS:
        base = Path(base).stem
    if Path(base).suffix.lower() in JPEG_EXTENSIONS | PNG_EXTENSIONS:
        if Path(base).suffix.lower() in PNG_EXTENSIONS:
            return f"{Path(base).stem}.jpg"
        return base
    return f"{Path(base).stem}.jpg"


def image_needs_conversion(filename: str, content: bytes, content_type: str) -> bool:
    ext = Path(filename).suffix.lower()
    if ext in CONVERT_EXTENSIONS:
        return True
    if content_type.lower() in {"image/webp", "image/avif", "image/bmp", "image/heic", "image/heif"}:
        return True
    return len(content) >= 12 and content[:4] == b"RIFF" and content[8:12] == b"WEBP"


def convert_image_to_jpeg(filename: str, content: bytes) -> tuple[str, bytes, str]:
    try:
        image = Image.open(io.BytesIO(content))
    except UnidentifiedImageError as exc:
        raise RuntimeError(f"Could not decode image {filename}") from exc

    if image.mode in ("RGBA", "LA", "P"):
        background = Image.new("RGB", image.size, (255, 255, 255))
        alpha = image.convert("RGBA").split()[-1]
        background.paste(image.convert("RGBA"), mask=alpha)
        image = background
    elif image.mode != "RGB":
        image = image.convert("RGB")

    buffer = io.BytesIO()
    image.save(buffer, format="JPEG", quality=90, optimize=True)
    return upload_filename_as_jpeg(filename), buffer.getvalue(), "image/jpeg"


def prepare_image_upload(
    filename: str,
    content: bytes,
    content_type: str,
) -> tuple[str, bytes, str, str | None]:
    """
    Normalize image bytes for WordPress upload.
    Returns (filename, content, content_type, conversion_note).
    """
    if not image_needs_conversion(filename, content, content_type):
        return filename, content, content_type, None

    converted_name, converted_content, converted_type = convert_image_to_jpeg(
        filename, content
    )
    note = f" converted {filename} -> {converted_name}"
    return converted_name, converted_content, converted_type, note


def image_filename_from_url(image_url: str) -> str:
    return urlparse(image_url).path.rsplit("/", 1)[-1] or "featured.jpg"


def normalize_image_basename(filename: str) -> str:
    """Strip extension and WordPress resize / -scaled suffixes for fuzzy matching."""
    stem = Path(filename).stem.lower()
    stem = re.sub(r"-scaled(?:-\d+)?$", "", stem)
    stem = re.sub(r"-\d+x\d+(?:-\d+)?$", "", stem)
    stem = re.sub(r"-\d+$", "", stem)
    return stem


def basename_matches_requested(source_name: str, requested_name: str) -> bool:
    if source_name == requested_name:
        return True

    requested_stem = Path(requested_name).stem
    source_stem = Path(source_name).stem
    if source_stem == requested_stem:
        return True

    duplicate_pattern = rf"^{re.escape(requested_stem)}-\d+$"
    return bool(re.match(duplicate_pattern, source_stem))


def media_basename(item: dict) -> str:
    source_url = item.get("source_url") or item.get("guid", {}).get("rendered", "")
    return urlparse(source_url).path.rsplit("/", 1)[-1]


def find_media_by_filename(
    base_url: str,
    auth: tuple[str, str],
    filename: str,
) -> int | None:
    """Return attachment ID when media library already has this image filename."""
    base = base_url.rstrip("/")
    requested_key = normalize_image_basename(filename)
    search_term = requested_key or Path(filename).stem

    response = requests.get(
        f"{base}/wp-json/wp/v2/media",
        auth=auth,
        params={
            "search": search_term,
            "per_page": 100,
            "media_type": "image",
        },
        timeout=30,
    )
    if response.status_code >= 400:
        return None

    exact_match: dict | None = None
    basename_match: dict | None = None
    normalized_match: dict | None = None

    for item in response.json():
        source_name = media_basename(item)
        if not source_name:
            continue

        if source_name == filename:
            return item["id"]

        if basename_matches_requested(source_name, filename):
            basename_match = basename_match or item
            continue

        if normalize_image_basename(source_name) == requested_key:
            normalized_match = normalized_match or item

    if basename_match:
        return basename_match["id"]
    if normalized_match:
        return normalized_match["id"]
    return None


def upload_media_file(
    base_url: str,
    auth: tuple[str, str],
    filename: str,
    content: bytes,
    content_type: str,
    title: str,
) -> tuple[int, str | None]:
    base = base_url.rstrip("/")
    url = f"{base}/wp-json/wp/v2/media"

    upload_name, upload_content, upload_type, conversion_note = prepare_image_upload(
        filename, content, content_type
    )

    response = requests.post(
        url,
        auth=auth,
        files={"file": (upload_name, upload_content, upload_type)},
        data={"title": (title or "Featured image")[:200]},
        timeout=60,
    )
    if response.status_code >= 400:
        error = format_wp_error(response)
        if (
            "rest_upload_image_type_not_supported" in error
            and not conversion_note
        ):
            upload_name, upload_content, upload_type = convert_image_to_jpeg(
                filename, content
            )
            response = requests.post(
                url,
                auth=auth,
                files={"file": (upload_name, upload_content, upload_type)},
                data={"title": (title or "Featured image")[:200]},
                timeout=60,
            )
            if response.status_code >= 400:
                raise RuntimeError(
                    f"POST {url} failed: {format_wp_error(response)}"
                )
            return response.json()["id"], f" converted {filename} -> {upload_name}"

        raise RuntimeError(f"POST {url} failed: {error}")

    return response.json()["id"], conversion_note


def resolve_featured_media_id(
    base_url: str,
    auth: tuple[str, str],
    image_url: str,
    title: str,
) -> tuple[int, str]:
    """
    Reuse an existing attachment when the filename matches, otherwise upload
    using the external URL's basename. Returns (attachment_id, note).
    """
    filename = image_filename_from_url(image_url)

    existing_id = find_media_by_filename(base_url, auth, filename)
    if not existing_id and image_needs_conversion(filename, b"", ""):
        jpeg_name = upload_filename_as_jpeg(filename)
        existing_id = find_media_by_filename(base_url, auth, jpeg_name)
    if existing_id:
        return existing_id, f" reused media id={existing_id} ({filename})"

    download = requests.get(image_url, timeout=60)
    if download.status_code >= 400:
        raise RuntimeError(
            f"GET {image_url} failed: HTTP {download.status_code}"
        )

    content_type = download.headers.get("Content-Type", "image/jpeg")
    media_id, upload_note = upload_media_file(
        base_url,
        auth,
        filename,
        download.content,
        content_type,
        title,
    )
    detail = f" uploaded {filename} as media id={media_id}"
    if upload_note:
        detail += upload_note
    return media_id, detail


def build_payload(row: dict[str, str], *, featured_media_id: int | None = None) -> dict:
    payload = {
        "title": row["page_title"].strip(),
        "slug": row["slug"].strip(),
        "status": row.get("status", "draft").strip() or "draft",
        "content": row.get("content", "").strip(),
    }

    meta = parse_fields(row.get("fields", ""))
    if meta:
        payload["meta"] = meta

    if featured_media_id:
        payload["featured_media"] = featured_media_id

    return payload


def meta_needs_retry(expected: dict[str, str], saved: dict) -> dict[str, str]:
    missing: dict[str, str] = {}
    for key, value in expected.items():
        if not value:
            continue
        if saved.get(key) != value:
            missing[key] = value
    return missing


def ensure_meta(
    base_url: str,
    auth: tuple[str, str],
    endpoint: str,
    post_id: int,
    expected_meta: dict[str, str],
) -> dict:
    base = base_url.rstrip("/")
    post = fetch_post(base_url, auth, endpoint, post_id)
    saved_meta = post.get("meta") or {}

    retry = meta_needs_retry(expected_meta, saved_meta)
    if retry:
        wp_request(
            "PUT",
            f"{base}/wp-json/wp/v2/{endpoint}/{post_id}",
            auth,
            {"meta": retry},
        )
        post = fetch_post(base_url, auth, endpoint, post_id)

    return post


def empty_report_row(row: dict[str, str], manifest_file: str) -> dict[str, str]:
    return {
        "import_status": "",
        "slug": row.get("slug", "").strip(),
        "page_title": row.get("page_title", "").strip(),
        "resource_type": row.get("resource_type", "").strip(),
        "manifest_file": manifest_file,
        "action": "",
        "post_status": row.get("status", "draft").strip() or "draft",
        "wp_post_id": "",
        "wp_link": "",
        "featured_image_url": (row.get("featured_image") or "").strip(),
        "featured_media_id": "",
        "featured_image_status": "",
        "position_meta": parse_fields(row.get("fields", "")).get("position", ""),
        "position_meta_status": "",
        "warnings": "",
        "error_message": "",
        "notes": "",
    }


def finalize_report_row(report: dict[str, str]) -> dict[str, str]:
    warnings = [part.strip() for part in report["warnings"].split(" | ") if part.strip()]
    report["warnings"] = " | ".join(warnings)

    if report["error_message"]:
        report["import_status"] = "error"
    elif warnings:
        report["import_status"] = "warning"
    else:
        report["import_status"] = "ok"

    return report


def add_warning(report: dict[str, str], message: str) -> None:
    existing = [part.strip() for part in report["warnings"].split(" | ") if part.strip()]
    if message not in existing:
        existing.append(message)
    report["warnings"] = " | ".join(existing)


def import_row(
    base_url: str,
    auth: tuple[str, str],
    row: dict[str, str],
    *,
    manifest_file: str,
) -> dict[str, str]:
    report = empty_report_row(row, manifest_file)
    resource_type = row["resource_type"].strip()
    endpoint = RESOURCE_ENDPOINTS.get(resource_type)
    slug = row["slug"].strip()

    if not endpoint:
        report["error_message"] = f"Unknown resource_type: {resource_type}"
        return finalize_report_row(report)

    featured_url = report["featured_image_url"]
    featured_media_id: int | None = None
    featured_detail = ""

    if not featured_url:
        if resource_type == "post":
            report["featured_image_status"] = "missing_in_manifest"
            add_warning(report, "No featured_image URL in manifest row")
        else:
            report["featured_image_status"] = "not_applicable"
    else:
        try:
            featured_media_id, featured_detail = resolve_featured_media_id(
                base_url,
                auth,
                featured_url,
                row["page_title"].strip(),
            )
            if "reused" in featured_detail:
                report["featured_image_status"] = "reused"
            else:
                report["featured_image_status"] = "uploaded"
            report["featured_media_id"] = str(featured_media_id)
            report["notes"] = featured_detail.strip()
        except RuntimeError as exc:
            report["featured_image_status"] = "upload_failed"
            add_warning(report, f"featured_image: {exc}")
            print(f"WARNING: [{resource_type}] {slug} — featured_image not set: {exc}")

    payload = build_payload(row, featured_media_id=featured_media_id)
    expected_meta = payload.get("meta", {})

    existing = find_by_slug(base_url, auth, endpoint, slug)
    base = base_url.rstrip("/")

    if existing:
        post_id = existing["id"]
        wp_request("PUT", f"{base}/wp-json/wp/v2/{endpoint}/{post_id}", auth, payload)
        report["action"] = "updated"
    else:
        result = wp_request("POST", f"{base}/wp-json/wp/v2/{endpoint}", auth, payload)
        post_id = result["id"]
        report["action"] = "created"

    post = ensure_meta(base_url, auth, endpoint, post_id, expected_meta)
    saved_meta = post.get("meta") or {}
    position = saved_meta.get("position")
    report["wp_post_id"] = str(post_id)
    report["wp_link"] = post.get("link", "")

    if expected_meta.get("position"):
        report["position_meta"] = expected_meta["position"]
        if position == expected_meta["position"]:
            report["position_meta_status"] = "ok"
        else:
            report["position_meta_status"] = "not_saved"
            add_warning(
                report,
                "position meta not saved; ensure bio CPT supports custom-fields",
            )
            print(
                f"WARNING: [{resource_type}] {post['title']['rendered']} — "
                "position meta not saved. Ensure bio CPT supports custom-fields."
            )
    elif resource_type == "bio":
        report["position_meta_status"] = "missing_in_manifest"
    else:
        report["position_meta_status"] = "not_applicable"

    position_note = f" position={position!r}" if position else ""
    featured_note = ""
    if featured_media_id:
        featured_note = f" featured_media={featured_media_id}{featured_detail}"

    print(
        f"{report['action']}: [{resource_type}] {post['title']['rendered']} "
        f"-> {post['link']}{position_note}{featured_note}"
    )

    return finalize_report_row(report)


def write_import_report(report_path: Path, rows: list[dict[str, str]]) -> None:
    report_path.parent.mkdir(parents=True, exist_ok=True)
    with report_path.open("w", newline="", encoding="utf-8") as handle:
        writer = csv.DictWriter(handle, fieldnames=REPORT_FIELDS)
        writer.writeheader()
        writer.writerows(rows)


def print_report_summary(report_path: Path, rows: list[dict[str, str]]) -> None:
    ok_count = sum(1 for row in rows if row["import_status"] == "ok")
    warning_count = sum(1 for row in rows if row["import_status"] == "warning")
    error_count = sum(1 for row in rows if row["import_status"] == "error")

    print(f"\nImport report: {report_path}")
    print(f"  ok: {ok_count}  warning: {warning_count}  error: {error_count}")

    if warning_count:
        print("\nWarnings:")
        for row in rows:
            if row["import_status"] == "warning":
                print(f"  - {row['slug']}: {row['warnings']}")

    if error_count:
        print("\nErrors:")
        for row in rows:
            if row["import_status"] == "error":
                print(f"  - {row['slug']}: {row['error_message']}")


def resolve_report_path(config: dict | None, cli_path: str | None) -> Path:
    if cli_path:
        path = Path(cli_path)
        return path if path.is_absolute() else ROOT / path

    if config and config.get("report_path"):
        path = Path(str(config["report_path"]))
        return path if path.is_absolute() else ROOT / path

    timestamp = datetime.now(timezone.utc).strftime("%Y-%m-%d_%H%M%S")
    return REPORTS_DIR / f"import-report_{timestamp}.csv"


def verify_auth(base_url: str, auth: tuple[str, str]) -> None:
    url = f"{base_url.rstrip('/')}/wp-json/wp/v2/users/me"
    response = requests.get(url, auth=auth, params={"context": "edit"}, timeout=30)
    if response.status_code != 200:
        raise SystemExit(
            f"Auth check failed for {auth[0]}: {format_wp_error(response)}\n"
            "Create a new Application Password for that user and update .env."
        )
    user = response.json()
    roles = ", ".join(user.get("roles", [])) or "none"
    print(f"Authenticated as: {user.get('name', auth[0])} ({roles})")


def load_config() -> dict:
    if not CONFIG_PATH.exists():
        return {}

    try:
        data = json.loads(CONFIG_PATH.read_text(encoding="utf-8"))
    except json.JSONDecodeError as exc:
        raise SystemExit(f"Invalid JSON in {CONFIG_PATH}: {exc}") from exc

    if not isinstance(data, dict):
        raise SystemExit(f"{CONFIG_PATH} must be a JSON object.")
    return data


def parse_row_limit(raw: object) -> int | None:
    """Return max rows to import, or None for all rows."""
    if raw is None:
        return None
    if isinstance(raw, int):
        if raw < 0:
            raise SystemExit(f"Row limit must be zero or positive, got {raw!r}.")
        return raw if raw > 0 else None
    if isinstance(raw, str):
        stripped = raw.strip()
        if not stripped:
            return None
        try:
            value = int(stripped)
        except ValueError as exc:
            raise SystemExit(f"Invalid row limit {raw!r}: must be a number or empty string.") from exc
        if value < 0:
            raise SystemExit(f"Row limit must be zero or positive, got {value!r}.")
        return value if value > 0 else None
    raise SystemExit(f"Invalid row limit type: {raw!r}")


def load_manifest_entries_from_config(
    config: dict | None = None,
) -> list[tuple[str, int | None]] | None:
    config = config if config is not None else load_config()

    for key in ("manifests", "include", "files"):
        if key not in config:
            continue
        items = config[key]
        if items is None:
            return []
        if not isinstance(items, list):
            raise SystemExit(f"{CONFIG_PATH}: {key!r} must be a list.")

        entries: list[tuple[str, int | None]] = []
        for item in items:
            if isinstance(item, str):
                name = item.strip()
                if name:
                    entries.append((name, None))
                continue

            if isinstance(item, dict):
                name = str(
                    item.get("file") or item.get("path") or item.get("name") or ""
                ).strip()
                if not name:
                    raise SystemExit(
                        f"{CONFIG_PATH}: each manifest object needs "
                        '"file" (or "path" / "name").'
                    )
                limit = parse_row_limit(
                    item.get("limit", item.get("count", item.get("rows")))
                )
                entries.append((name, limit))
                continue

            raise SystemExit(
                f"{CONFIG_PATH}: manifest entries must be strings or objects with "
                '"file" and optional "limit".'
            )

        return entries

    return None


def load_manifest_list_from_config(config: dict | None = None) -> list[str] | None:
    entries = load_manifest_entries_from_config(config)
    if entries is None:
        return None
    return [name for name, _ in entries]


def resolve_manifest_files(
    paths: list[str] | None,
    *,
    limits: dict[str, int | None] | None = None,
) -> list[tuple[Path, int | None]]:
    limits = limits or {}

    if paths is not None:
        if not paths:
            raise SystemExit("No manifest CSV files specified.")
        resolved: list[tuple[Path, int | None]] = []
        for raw in paths:
            candidate = Path(raw)
            if not candidate.is_absolute():
                candidate = DATA_DIR / candidate
            if candidate.name == "config.json":
                continue
            if not candidate.exists():
                raise SystemExit(f"Manifest not found: {candidate}")
            if candidate.suffix.lower() != ".csv":
                raise SystemExit(f"Not a CSV file: {candidate}")
            resolved.append((candidate, limits.get(candidate.name)))
        return resolved

    manifests = sorted(
        path
        for path in DATA_DIR.glob("*.csv")
        if path.name != "config.json"
    )
    if not manifests:
        raise SystemExit(
            f"No CSV files found in {DATA_DIR}. "
            "Add manifest CSVs and list them in data/config.json."
        )
    return [(path, limits.get(path.name)) for path in manifests]


def import_manifest_file(
    base_url: str,
    auth: tuple[str, str],
    manifest_path: Path,
    *,
    row_limit: int | None = None,
) -> list[dict[str, str]]:
    with manifest_path.open(newline="", encoding="utf-8") as file:
        rows = list(csv.DictReader(file))

    total_rows = len(rows)
    if row_limit is not None:
        rows = rows[:row_limit]

    if row_limit is not None and row_limit < total_rows:
        print(
            f"\n=== {manifest_path.name} "
            f"({len(rows)} of {total_rows} rows, limit={row_limit}) ==="
        )
    else:
        print(f"\n=== {manifest_path.name} ({len(rows)} rows) ===")

    report_rows: list[dict[str, str]] = []
    for row in rows:
        try:
            report_rows.append(
                import_row(
                    base_url,
                    auth,
                    row,
                    manifest_file=manifest_path.name,
                )
            )
        except Exception as exc:
            failed = empty_report_row(row, manifest_path.name)
            failed["action"] = "failed"
            failed["error_message"] = str(exc)
            failed = finalize_report_row(failed)
            report_rows.append(failed)
            print(f"ERROR: [{row.get('resource_type', '?')}] {row.get('slug', '?')} — {exc}")

    return report_rows


def main() -> None:
    parser = argparse.ArgumentParser(
        description="Import WordPress content from CSV manifest file(s) in data/.",
    )
    parser.add_argument(
        "manifests",
        nargs="*",
        metavar="CSV",
        help=(
            "Optional override: manifest filename(s) under data/. "
            "When omitted, uses data/config.json, then all *.csv in data/."
        ),
    )
    parser.add_argument(
        "--report",
        metavar="PATH",
        help=(
            "Write import report CSV to PATH (default: reports/import-report_TIMESTAMP.csv "
            "or report_path from config.json)"
        ),
    )
    parser.add_argument(
        "--env-file",
        metavar="PATH",
        help=f"Env file to load (default: {DEFAULT_ENV_PATH.name})",
    )
    args = parser.parse_args()

    env_path = Path(args.env_file) if args.env_file else DEFAULT_ENV_PATH
    if not env_path.is_absolute():
        env_path = ROOT / env_path
    load_env(env_path)
    print(f"Env file: {env_path.name}")
    config = load_config()

    base_url = os.environ["WP_URL"]
    auth = (
        os.environ["WP_USER"],
        os.environ["WP_APP_PASSWORD"].replace(" ", ""),
    )

    verify_auth(base_url, auth)

    if args.manifests:
        manifest_names = args.manifests
        manifest_limits: dict[str, int | None] = {}
        source = "CLI arguments"
    else:
        config_entries = load_manifest_entries_from_config(config)
        if config_entries is None:
            manifest_names = None
            manifest_limits = {}
            source = "all CSV files in data/"
        else:
            manifest_names = [name for name, _ in config_entries]
            manifest_limits = {name: limit for name, limit in config_entries}
            source = CONFIG_PATH.name

    manifest_files = resolve_manifest_files(manifest_names, limits=manifest_limits)
    print(f"Manifest source: {source}")
    file_summary = []
    for path, limit in manifest_files:
        if limit is not None:
            file_summary.append(f"{path.name} (limit {limit})")
        else:
            file_summary.append(path.name)
    print("Manifest files: " + ", ".join(file_summary))

    all_report_rows: list[dict[str, str]] = []
    for manifest_path, row_limit in manifest_files:
        all_report_rows.extend(
            import_manifest_file(
                base_url,
                auth,
                manifest_path,
                row_limit=row_limit,
            )
        )

    report_path = resolve_report_path(config, args.report)
    write_import_report(report_path, all_report_rows)
    write_import_report(DEFAULT_REPORT_PATH, all_report_rows)

    print(
        f"\nDone: {len(all_report_rows)} row(s) across {len(manifest_files)} manifest file(s)."
    )
    print_report_summary(report_path, all_report_rows)
    print(f"Latest report copy: {DEFAULT_REPORT_PATH}")


if __name__ == "__main__":
    main()
