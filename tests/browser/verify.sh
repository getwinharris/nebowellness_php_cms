#!/usr/bin/env bash
# Run one group at a time in a disposable export. No credentials, accounts or live providers.
set -euo pipefail
cd "$(dirname "$0")/../.."
group=${1:-smoke}
case "$group" in
    smoke) suites=(admin-navigation owner-routes agent-workspace chat-tools session-webmcp media-selection media-library checkout team-showcase) ;;
    public) suites=(public-reading support-directory support-sources support-handoff a2ui-readonly) ;;
    owner) suites=(admin-secondary admin-submit owner-focus reports appearance site-profile ai-probe pagespeed) ;;
    content) suites=(cms-pages cms-forms cms-images campaign-details blog-editorial blog-revisions) ;;
    accounts) suites=(customer programme-auth cash campaign booking) ;;
    settings) suites=(navigation handoff) ;;
    *) echo "Unknown browser group: $group" >&2; exit 2 ;;
esac

work=$(mktemp -d "${TMPDIR:-/tmp}/bapxcms-browser.XXXXXXXX")
trap 'rm -rf -- "$work"' EXIT
mkdir -p "$work/source" "$work/bin" "$work/home" "$work/tmp"
git archive --format=tar HEAD | tar -xf - -C "$work/source"
cd "$work/source"
for file in .env .env.* storage/runtime-key.php storage/{cache,logs,backups} content/blog/cache assets/images/media/uploads; do
    if [[ $file != .env.example && ( -e $file || -L $file ) ]]; then
        echo "Unexpected installation data in source archive" >&2
        exit 1
    fi
done

# Some fixtures intentionally pass only PATH to child processes. Keep PHP sessions
# private and disable the CLI JIT even in these subprocesses.
printf '#!/bin/bash\nexec %q -d opcache.enable_cli=0 -d pcre.jit=0 -d session.save_path=%q "$@"\n' \
    "$(command -v php)" "$work/tmp" > "$work/bin/php"
chmod 700 "$work/bin/php"
isolated=(env -i PATH="$work/bin:$PATH" NODE_PATH="${NODE_PATH:?Set NODE_PATH to the pinned Playwright installation}"
    HOME="$work/home" TMPDIR="$work/tmp" LANG=C.UTF-8 BAPX_TEST_MODE=1
    APP_URL=https://browser.example.test BAPX_MYSQL_HOST=127.0.0.1 BAPX_MYSQL_PORT=1
    BAPX_REMOTE_DB_URL=http://127.0.0.1:1/remotedb)
"${isolated[@]}" node -e "require('node:assert/strict').equal(require('playwright/package.json').version,'1.66.1')"
for suite in "${suites[@]}"; do
    case "$suite" in
        owner-routes|reports|cash|campaign|customer|programme-auth|checkout|navigation|handoff|booking)
            args=(tests/browser/cashfree-settings.cjs "$suite") ;;
        *) args=("tests/browser/$suite.cjs") ;;
    esac
    printf '\n[%s] node %s\n' "$group" "${args[*]}"
    "${isolated[@]}" node "${args[@]}"
done
