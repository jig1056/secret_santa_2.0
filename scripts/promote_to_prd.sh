#!/usr/bin/env bash
# ============================================================
# promote_to_prd.sh — copy the tested dev site to prd ON THE SERVER
#
# Run from the project root (reads .rsync-config.json for user/host):
#   scripts/promote_to_prd.sh          # preview, then ask before copying
#   scripts/promote_to_prd.sh --dry-run  # preview only
#   scripts/promote_to_prd.sh --verbose  # always list every vendor/ file
#     (normally vendor/ is only collapsed to a count when > 50 files change)
#
# What it does:
#   rsync dev/ -> prd/ on the server (server-to-server, nothing is
#   uploaded from this Mac), so prd gets exactly what was tested on dev,
#   including vendor/ which only exists on the server.
#
#   --delete keeps prd an exact mirror of dev: files removed from dev are
#   removed from prd. Excluded files are never copied AND never deleted,
#   so prd/secret_santa_env.conf is always left alone.
#
# Before promoting a release that has a DB migration, run the migration
# on HLPRD first (see sql/migrations/).
# ============================================================
set -euo pipefail

# Work from the project root (the folder above scripts/), wherever it's run from
cd "$(dirname "$0")/.."

CONFIG=".rsync-config.json"
BASE="/home/mark/DockerStack/nginxwebsrv/config/www/secret_santa_2.0"
SRC="$BASE/dev/"
DST="$BASE/prd/"

if [[ ! -f "$CONFIG" ]]; then
    echo "Error: $CONFIG not found. Run this from the project root." >&2
    exit 1
fi

# Minimal JSON read (no jq dependency)
json_val() { sed -n "s/.*\"$1\"[[:space:]]*:[[:space:]]*\"\([^\"]*\)\".*/\1/p" "$CONFIG" | head -1; }
USER_NAME="$(json_val user)"
HOST="$(json_val host)"
if [[ -z "$USER_NAME" || -z "$HOST" ]]; then
    echo "Error: could not read user/host from $CONFIG." >&2
    exit 1
fi
REMOTE="$USER_NAME@$HOST"

DRY_ONLY=false
VERBOSE=false
for arg in "$@"; do
    case "$arg" in
        --dry-run|-n) DRY_ONLY=true ;;
        --verbose|-v) VERBOSE=true ;;
        *) echo "Unknown option: $arg" >&2; exit 1 ;;
    esac
done

# Files that must never reach prd (or be deleted from it).
# Single-quoted so the globs reach the remote rsync unexpanded.
# -O: ignore folder timestamps (deploy touches them; they are not real changes)
REMOTE_CMD="rsync -rltO --delete --itemize-changes \
 --exclude='secret_santa_env.conf' \
 --exclude='test_config.php' \
 --exclude='genpwd.php' \
 --exclude='*.md' \
 --exclude='.DS_Store' \
 --exclude='{admin,assets}'"

echo "Promote dev -> prd on $HOST"
echo "  from: $SRC"
echo "  to:   $DST"
echo

# Sanity checks on the server
ssh "$REMOTE" "test -d '$SRC'" || { echo "Error: $SRC does not exist on $HOST." >&2; exit 1; }
ssh "$REMOTE" "mkdir -p '$DST'"
if ! ssh "$REMOTE" "test -f '${DST}secret_santa_env.conf'"; then
    echo "WARNING: ${DST}secret_santa_env.conf is missing — prd will show a"
    echo "         configuration error until you create it (APP_ENV=prd ...)."
    echo
fi

echo "=== Preview (nothing changed yet) ==="
CHANGES="$(ssh "$REMOTE" "$REMOTE_CMD -n '$SRC' '$DST'")"
if [[ -z "$CHANGES" ]]; then
    echo "prd is already identical to dev. Nothing to do."
    exit 0
fi
VENDOR_COUNT="$(grep -c ' vendor/' <<<"$CHANGES" || true)"
if $VERBOSE || [[ "$VENDOR_COUNT" -le 50 ]]; then
    echo "$CHANGES"
else
    grep -v ' vendor/' <<<"$CHANGES" || true
    echo "... plus $VENDOR_COUNT change(s) under vendor/ (libraries) — use --verbose to list them"
fi
echo
echo "Key: >f+++++++ = new file   >f.st.... = changed file (size/time)   >f..t.... = same size, newer time"
echo "     cd+++++++ = new folder  *deleting = removed from prd (no longer in dev)"
echo
DELETES="$(grep -c '^\*deleting' <<<"$CHANGES" || true)"
TOTAL="$(wc -l <<<"$CHANGES" | tr -d ' ')"
echo "$TOTAL change(s), of which $DELETES deletion(s) on prd."

if $DRY_ONLY; then
    echo "(dry run only)"
    exit 0
fi

echo
read -r -p "Copy these changes to PRD? [y/N] " answer
if [[ ! "$answer" =~ ^[Yy]$ ]]; then
    echo "Cancelled. prd was not changed."
    exit 0
fi

ssh "$REMOTE" "$REMOTE_CMD '$SRC' '$DST'" >/dev/null
echo "Done. prd now matches dev."
