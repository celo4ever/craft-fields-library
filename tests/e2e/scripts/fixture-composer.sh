#!/usr/bin/env bash
# The E2E fixture site's own Composer file (tests/e2e/README.md): its checkout's composer.json with this plugin taken
# from the site's plugin worktree (a path repository, dev-main), so the fixture site runs the candidate whatever its
# checkout asks for (fields-library-web asks Packagist for the published plugin since 2026-12-02). It writes composer.e2e.json,
# its lock from the checkout's, and .ddev/config.e2e.yaml, which points Composer at it; the three stay local to the
# fixture site, outside git. Then DDEV restarts, Composer updates the plugin's package alone, and the site's vendor/
# must be its plugin worktree.
#
# Usage: FL_E2E_SITE_ROOT=/path/to/fields-library-e2e tests/e2e/scripts/fixture-composer.sh
set -euo pipefail
SITE_ROOT="${FL_E2E_SITE_ROOT:?set FL_E2E_SITE_ROOT to the E2E fixture site checkout}"
cd "$SITE_ROOT"

# Only a DDEV project of its own, named <site>-e2e as the README sets it up, never a real site.
name="$(awk '/^name:/ { print $2; exit }' .ddev/config.yaml 2>/dev/null)"
case "$name" in
  *-e2e) ;;
  *) echo "Refusing: ${SITE_ROOT} is the DDEV project «${name}», not an E2E fixture site's own (<site>-e2e)." >&2; exit 1 ;;
esac

python3 - <<'PY'
import json
site = json.load(open('composer.json'))
site.setdefault('require', {})['celo4ever/craft-fields-library'] = 'dev-main'
others = [r for r in site.get('repositories', []) if not (r.get('type') == 'path' and r.get('url') == 'plugins/fields-library')]
site['repositories'] = [{'type': 'path', 'url': 'plugins/fields-library', 'options': {'symlink': True}}] + others
with open('composer.e2e.json', 'w') as f:
    json.dump(site, f, indent=2)
    f.write('\n')
PY
# The checkout's lock keeps every other package at the version the site runs; only the plugin's entry changes.
[ -f composer.e2e.lock ] || cp composer.lock composer.e2e.lock
cat > .ddev/config.e2e.yaml <<'YAML'
# Written by the plugin's tests/e2e/scripts/fixture-composer.sh: Composer reads the fixture site's own file.
web_environment:
  - COMPOSER=composer.e2e.json
YAML

ddev restart >/dev/null
ddev composer update celo4ever/craft-fields-library --no-interaction
if [ "$(cd vendor/celo4ever/craft-fields-library 2>/dev/null && pwd -P)" != "$(cd plugins/fields-library && pwd -P)" ]; then
  echo "vendor/celo4ever/craft-fields-library is not this site's plugin worktree after the update." >&2
  exit 1
fi
echo "The fixture site runs its plugin worktree, $(git -C plugins/fields-library rev-parse --short HEAD), through composer.e2e.json."
