#!/usr/bin/env bash
# Disposable GitHub runner: isolate apt to the official Ubuntu sources for
# Playwright's actual dependency installer; do not weaken signature checks.
set -euo pipefail
ubuntu_sources=/etc/apt/sources.list.d/ubuntu.sources
test -s "$ubuntu_sources"
node_bin="$(command -v node)"
playwright_cli="$PWD/node_modules/playwright/cli.js"
test -f "$playwright_cli"
apt_config="$(mktemp)"
trap 'rm -f -- "$apt_config"' EXIT
cat > "$apt_config" <<'APT'
Dir::Etc::sourcelist "/etc/apt/sources.list.d/ubuntu.sources";
Dir::Etc::sourceparts "-";
Acquire::Retries "3";
APT::Update::Error-Mode "any";
APT
# Root is needed for system dependencies. Passing APT_CONFIG explicitly
# through sudo ensures the Playwright child apt-get sees the same config.
# No system source file is removed or changed; Chromium download is non-root.
sudo env APT_CONFIG="$apt_config" apt-config dump | grep -F 'Dir::Etc::sourcelist "/etc/apt/sources.list.d/ubuntu.sources";'
sudo env APT_CONFIG="$apt_config" apt-config dump | grep -F 'Dir::Etc::sourceparts "-";'
retry() {
  local attempt
  for attempt in 1 2 3; do
    if "$@"; then return 0; fi
    if [ "$attempt" -lt 3 ]; then sleep "$((attempt * 10))"; fi
  done
  return 1
}
retry sudo env APT_CONFIG="$apt_config" "$node_bin" "$playwright_cli" install-deps chromium
retry "$node_bin" "$playwright_cli" install chromium
# A real launch is mandatory; no fallback to a skipped/system browser.
"$node_bin" -e '(async()=>{const {chromium}=require("playwright");const b=await chromium.launch({headless:true});try{const p=await b.newPage();await p.setContent("<title>CI Chromium launch</title>");if(await p.title()!=="CI Chromium launch")throw Error("Chromium smoke failed");console.log("Verified actual Chromium launch:",b.version());}finally{await b.close();}})().catch(e=>{console.error(e);process.exit(1);})'
