# IQU Registration - Claude Code design setup (Windows PowerShell)
# Run from the plugin folder (where iqu-registration.php is):
#   powershell -ExecutionPolicy Bypass -File .\setup-claude.ps1
$ErrorActionPreference = "Stop"

if (-not (Test-Path ".\iqu-registration.php")) {
  Write-Host "Run this inside the iqu-registration plugin folder." -ForegroundColor Red; exit 1
}
foreach ($cmd in @("node", "npx", "claude")) {
  if (-not (Get-Command $cmd -ErrorAction SilentlyContinue)) {
    Write-Host "$cmd not found. Install Node.js 22+ and Claude Code first." -ForegroundColor Red; exit 1
  }
}
$nodeMajor = [int]((node -v).TrimStart("v").Split(".")[0])
if ($nodeMajor -lt 22) { Write-Host "Node $nodeMajor found. Taste Skill needs Node 22+; the other steps still run." -ForegroundColor Yellow }

Write-Host "`n[1/4] Impeccable (choose: Claude Code, this project, accept the design hook)" -ForegroundColor Cyan
npx impeccable install --providers=claude --scope=project

Write-Host "`n[2/4] Taste Skill (design-taste-frontend)" -ForegroundColor Cyan
npx skills add https://github.com/Leonxlnx/taste-skill --skill "design-taste-frontend"

Write-Host "`n[3/4] Vercel web-design-guidelines" -ForegroundColor Cyan
npx skills add vercel-labs/agent-skills --skill web-design-guidelines

Write-Host "`n[4/4] Playwright MCP (project scope -> .mcp.json)" -ForegroundColor Cyan
# Written directly instead of `claude mcp add ... -- cmd /c ...`, because PowerShell can drop the `--`
# when calling the claude.ps1 shim. Native Windows needs the cmd /c wrapper for npx-based servers.
$mcpPath = Join-Path (Get-Location).Path ".mcp.json"
if (Test-Path $mcpPath) {
  Write-Host ".mcp.json already exists - add the 'playwright' entry by hand if it is missing." -ForegroundColor Yellow
} else {
  $json = @'
{
  "mcpServers": {
    "playwright": {
      "type": "stdio",
      "command": "cmd",
      "args": ["/c", "npx", "@playwright/mcp@latest"]
    }
  }
}
'@
  [System.IO.File]::WriteAllText($mcpPath, $json, (New-Object System.Text.UTF8Encoding $false))  # no BOM
  Write-Host "Wrote .mcp.json" -ForegroundColor Green
}

Write-Host "`nDone. Next:" -ForegroundColor Green
Write-Host "  1. Edit the SITE URL in CLAUDE.md section 6."
Write-Host "  2. Open Claude Code here, approve the project MCP server, run /mcp to confirm 'playwright'."
Write-Host "  3. Run: /impeccable init   (writes PRODUCT.md; do NOT run /impeccable document)"
