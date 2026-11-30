#!/usr/bin/env bash
# Release train: bump 3 version spots → gates → zip → git tag → SVN deploy.
# Runbook: docs/WPORG-SUBMIT.md §"Релиз-цикл". Human-authored parts the
# script CANNOT do: == Changelog == entry for the new version — write it
# first, the script verifies it exists and refuses otherwise.
#
# Usage:
#   bash bin/release.sh 0.2.0            # bump + gates + zip + git tag
#   bash bin/release.sh 0.2.0 --deploy   # + SVN trunk/tags push to wp.org
#
# SVN creds: env WPORG_USER/WPORG_PASS, or parsed from creds/wporg.md.
# SVN working copy expected at ../agentbadge-svn (sibling dir, per runbook).
set -euo pipefail
cd "$(dirname "$0")/.."

VERSION="${1:-}"
DEPLOY="${2:-}"
SVN_DIR="../agentbadge-svn"

fail() { echo "release: $*" >&2; exit 1; }

# ---- args --------------------------------------------------------------------
[[ "$VERSION" =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]] \
  || fail "usage: bash bin/release.sh X.Y.Z [--deploy]"
[[ -z "$DEPLOY" || "$DEPLOY" == "--deploy" ]] \
  || fail "unknown flag '$DEPLOY' (only --deploy)"

CURRENT=$(grep -oP 'AGENTBADGE_VERSION'"'"',\s*'"'"'\K[^'"'"']+' agentbadge.php)
[ "$VERSION" != "$CURRENT" ] || fail "$VERSION is already the current version"
git tag -l "v$VERSION" | grep -q . && fail "git tag v$VERSION already exists"
# readme.txt may be dirty — the changelog edit rides along in the release
# commit. Anything else dirty means half-finished work: commit first.
DIRTY=$(git status --porcelain | grep -v ' readme\.txt$' || true)
[ -z "$DIRTY" ] || fail "working tree not clean (only readme.txt changelog may be uncommitted): $DIRTY"

# ---- human gate: changelog entry must exist ----------------------------------
grep -q "^= $VERSION =" readme.txt \
  || fail "readme.txt has no '= $VERSION =' under == Changelog == — write it first"

# ---- bump 3 spots (build-release.php gates the sync) --------------------------
sed -i "s/^ \* Version:     .*/ * Version:     $VERSION/" agentbadge.php
sed -i "s/define( 'AGENTBADGE_VERSION', '[^']*' )/define( 'AGENTBADGE_VERSION', '$VERSION' )/" agentbadge.php
sed -i "s/^Stable tag: .*/Stable tag: $VERSION/" readme.txt

grep -q "Version:     $VERSION" agentbadge.php || fail "header bump failed"
grep -q "AGENTBADGE_VERSION', '$VERSION'" agentbadge.php || fail "const bump failed"
grep -q "^Stable tag: $VERSION" readme.txt || fail "Stable tag bump failed"
echo "release: bumped $CURRENT → $VERSION (header + const + Stable tag)"

# ---- gates --------------------------------------------------------------------
make check
make test
make contracts
make zip    # build-release.php (version-sync gate) + dist/agentbadge.zip

git add agentbadge.php readme.txt   # dist/ is gitignored build output
git commit -m "release v$VERSION"
git tag "v$VERSION"
echo "release: committed + tagged v$VERSION (push when ready)"

# ---- SVN deploy ----------------------------------------------------------------
if [ "$DEPLOY" == "--deploy" ]; then
  [ -d "$SVN_DIR/.svn" ] || fail "no SVN working copy at $SVN_DIR — svn co first"

  # SVN pass ≠ account pass — SVN token always carries the svn_ prefix.
  WPORG_USER="${WPORG_USER:-$(grep -oP 'User:\s*\K\S+' creds/wporg.md 2>/dev/null || true)}"
  WPORG_PASS="${WPORG_PASS:-$(grep -oP 'Pass:\s*\Ksvn_\S+' creds/wporg.md 2>/dev/null || true)}"
  [ -n "$WPORG_USER" ] && [ -n "$WPORG_PASS" ] \
    || fail "SVN creds missing — set WPORG_USER/WPORG_PASS or fill creds/wporg.md"

  STAGE="$(mktemp -d)"
  unzip -q dist/agentbadge.zip -d "$STAGE"
  svn up "$SVN_DIR" --username "$WPORG_USER" --password "$WPORG_PASS" --non-interactive
  rsync -a --delete "$STAGE/agentbadge/" "$SVN_DIR/trunk/"

  # New files need explicit add; deletions are handled by rsync+svn status.
  # `|| true`: grep exits 1 on zero matches and pipefail would kill the script.
  svn status "$SVN_DIR/trunk" | { grep '^?' || true; } | awk '{print $2}' | xargs -r svn add --quiet
  svn status "$SVN_DIR/trunk" | { grep '^!' || true; } | awk '{print $2}' | xargs -r svn rm --quiet

  svn cp "$SVN_DIR/trunk" "$SVN_DIR/tags/$VERSION"
  svn ci "$SVN_DIR" --username "$WPORG_USER" --password "$WPORG_PASS" --non-interactive \
    -m "Release $VERSION"
  rm -rf "$STAGE"
  echo "release: v$VERSION deployed → wordpress.org/plugins/agentbadge (cache ~15min)"
fi

echo "release: done. Next: git push --tags origin main"
