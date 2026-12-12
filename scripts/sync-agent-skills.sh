#!/usr/bin/env bash
# Generate .agents/skills/ (read by Codex) from .claude/skills/ (read by Claude Code).
#
# The BMAD installer (_bmad/_config/manifest.yaml, ides: claude-code + codex) writes the
# same skills twice. Only .claude/skills/ is versioned: it is the single source of truth.
# .agents/skills/ is a generated copy, ignored by git (.gitignore), rebuilt by this script.
# A plain copy rather than a symlink: git symlinks are unreliable on Windows.
#
# Usage (from anywhere in the repository):
#   ./scripts/sync-agent-skills.sh
#
# Run it after a fresh clone or a pull if you use Codex, and after any change to
# .claude/skills/ (BMAD update, skill edit). Claude Code users do not need it.

set -euo pipefail

REPO_ROOT="$(git rev-parse --show-toplevel)"
SRC="$REPO_ROOT/.claude/skills"
DEST="$REPO_ROOT/.agents/skills"

if [ ! -d "$SRC" ]; then
    echo "Source not found: $SRC" >&2
    exit 1
fi

rm -rf "$DEST"
mkdir -p "$REPO_ROOT/.agents"
cp -R "$SRC" "$DEST"

count="$(find "$DEST" -mindepth 1 -maxdepth 1 -type d | wc -l | tr -d ' ')"
echo "Synced $count skills: .claude/skills -> .agents/skills"
