#!/usr/bin/env bash
# Validate committed source only. No deployment, provider, remote repository or operator data.
set -euo pipefail
cd "$(dirname "$0")/.."
work=$(mktemp -d "${TMPDIR:-/tmp}/bapxcms-package.XXXXXXXX")
trap 'rm -rf -- "$work"' EXIT
site="$work/new practice"
./bapXcms export:site "$site"
if ./bapXcms export:site "$site" || ./bapXcms export:site "$PWD/forbidden-installation"; then
    echo 'Export must reject existing paths and destinations in the source.' >&2
    exit 1
fi
cd "$site"
for file in .git .env .env.mysql .env.test-user storage/media storage/data storage/logs storage/cache \
            storage/backups storage/runtime-key.php assets/images assets/pwa/manifest-user.json \
            config/reference-site-profile.php config/nebo-foundation-copy.php content/blog content/legal \
            content/support-navigation.yaml content/site/support-navigation.yaml; do
    if [[ -e "$file" || -L "$file" ]]; then echo "Unexpected installation file $file" >&2; exit 1; fi
done
for file in .env.example .htaccess config/independent-site config/database.php config/agent-instructions.php \
            storage/schema/collections.php content/site/blog/posts/.gitkeep content/site/legal/{terms,privacy}.md; do
    test -f "$file"
done
grep -Fq 'blogs: "content/site/blog/posts/*.md"' .agents/index.yaml
export BAPX_TEST_MODE=1 APP_URL=https://practice.example.test BAPX_REMOTE_DB_URL=http://127.0.0.1:1/remotedb
php -r '
    require "app/bootstrap.php";
    foreach (["https://practice.example.test", "https://nebowellness.com"] as $origin) {
        $_SERVER["APP_URL"]=$origin;
        $profile=App\Services\SiteProfileService::resolve([]);
        if ($profile["mode"]!=="unconfigured" || $profile["address"]!=="" || $profile["public_email"]!==""
            || $profile["logo_url"]!=="" || $profile["favicon_url"]!==""
            || App\Services\SiteProfileService::referenceEnabled()
            || (new App\Services\BlogService())->all(true, ["blog"=>true])!==[]
            || (new App\Services\MediaService())->all()!==[]
            || (new App\Services\MediaService())->pageImages()!==[]) {
            throw new RuntimeException("Expected a fresh practice with no inherited content.");
        }
        foreach ([false,true] as $admin) {
            $manifest=App\Services\SiteProfileService::manifest($profile,$admin);
            if ($manifest["icons"]!==[] || stripos(json_encode($manifest),"nebo")!==false)
                throw new RuntimeException("Unexpected installation PWA identity.");
        }
    }
'
# Release identity verification requires the installation's own initial revision.
git init -q -b main
git add .
git -c user.name='Package validation' -c user.email='fixture@example.test' commit -q -m 'Review independent source'
test -z "$(git remote)"
./bapXcms ci
node --test tests/*.test.cjs
node --test tests/remote-collection-contract.cjs
