#!/usr/bin/env bash
set -euo pipefail

export TZ=UTC
export LC_ALL=C

RELEASE_MODE=0
if [[ "${1:-}" == "--release" ]]; then
    RELEASE_MODE=1
elif [[ $# -gt 0 ]]; then
    echo "Usage: $0 [--release]" >&2
    exit 1
fi

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
MANIFEST="$ROOT_DIR/src/parcellocker.xml"
LICENSE_FILE="$ROOT_DIR/LICENSE"

if [[ ! -f "$MANIFEST" ]]; then
    echo "Error: manifest not found at $MANIFEST" >&2
    exit 1
fi

if [[ ! -f "$LICENSE_FILE" ]]; then
    echo "Error: LICENSE file not found at $LICENSE_FILE" >&2
    exit 1
fi

if [[ "$RELEASE_MODE" -eq 1 ]]; then
    if ! git -C "$ROOT_DIR" rev-parse --verify HEAD >/dev/null 2>&1; then
        echo "Error: --release requires a valid Git repository with at least one commit" >&2
        exit 1
    fi
    DIRTY_SRC="$(git -C "$ROOT_DIR" status --porcelain -- src LICENSE)"
    if [[ -n "$DIRTY_SRC" ]]; then
        echo "Error: uncommitted or untracked changes in src/ or LICENSE are not allowed in --release mode:" >&2
        echo "$DIRTY_SRC" >&2
        exit 1
    fi
fi

VERSION="$(php -r '
$xml = simplexml_load_file($argv[1]);
if ($xml === false || empty((string) $xml->version)) {
    fwrite(STDERR, "Failed to parse version from manifest\n");
    exit(1);
}
echo trim((string) $xml->version);
' "$MANIFEST")"

DIST_DIR="$ROOT_DIR/dist"
OUT_ZIP="$DIST_DIR/plg_vmshipment_parcellocker-${VERSION}.zip"

STAGE_DIR="$(mktemp -d)"
trap 'rm -rf "$STAGE_DIR"' EXIT

if [[ "$RELEASE_MODE" -eq 1 ]]; then
    git -C "$ROOT_DIR" archive HEAD src | tar -x -C "$STAGE_DIR" --strip-components=1
else
    cp -R "$ROOT_DIR/src/." "$STAGE_DIR/"
fi
cp "$LICENSE_FILE" "$STAGE_DIR/LICENSE"

# Strip OS/Windows metadata files if any exist
find "$STAGE_DIR" -type f \( -name '*:Zone.Identifier' -o -name '.DS_Store' -o -name 'Thumbs.db' \) -delete

# Normalize permissions and timestamps for reproducible ZIP output
find "$STAGE_DIR" -type d -exec chmod 755 {} +
find "$STAGE_DIR" -type f -exec chmod 644 {} +

if [[ -n "${SOURCE_DATE_EPOCH:-}" ]]; then
    EPOCH="$SOURCE_DATE_EPOCH"
elif git -C "$ROOT_DIR" rev-parse --verify HEAD >/dev/null 2>&1; then
    EPOCH="$(git -C "$ROOT_DIR" log -1 --format=%ct)"
else
    EPOCH=1795305600
fi

find "$STAGE_DIR" -exec touch -h -d "@$EPOCH" {} +

mkdir -p "$DIST_DIR"
rm -f "$OUT_ZIP"

(
    cd "$STAGE_DIR"
    find . -mindepth 1 | sed 's|^\./||' | LC_ALL=C sort | zip -qX@ "$OUT_ZIP"
)

echo "Built: $OUT_ZIP"
python3 -m zipfile -l "$OUT_ZIP"
sha256sum "$OUT_ZIP"
