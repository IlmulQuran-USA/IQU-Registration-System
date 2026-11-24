#!/usr/bin/env bash
# IQU Registration - Claude Code design setup (macOS / Linux / WSL)
# Run from the plugin folder:  bash setup-claude.sh
set -e
[ -f iqu-registration.php ] || { echo "Run this inside the iqu-registration plugin folder."; exit 1; }
for c in node npx claude; do command -v $c >/dev/null || { echo "$c not found. Install Node.js 22+ and Claude Code first."; exit 1; }; done
major=$(node -v | sed 's/v//' | cut -d. -f1)
[ "$major" -ge 22 ] || echo "Node $major found. Taste Skill needs Node 22+; the other steps still run."

echo "[1/4] Impeccable (choose: Claude Code, this project, accept the design hook)"
npx impeccable install --providers=claude --scope=project

echo "[2/4] Taste Skill (design-taste-frontend)"
npx skills add https://github.com/Leonxlnx/taste-skill --skill "design-taste-frontend"

echo "[3/4] Vercel web-design-guidelines"
npx skills add vercel-labs/agent-skills --skill web-design-guidelines

echo "[4/4] Playwright MCP (project scope -> .mcp.json)"
claude mcp add playwright --scope project -- npx @playwright/mcp@latest

echo "Done. Edit SITE in CLAUDE.md section 6, open Claude Code, run /mcp, then /impeccable init (not /impeccable document)."
