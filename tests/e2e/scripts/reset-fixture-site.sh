#!/usr/bin/env bash
# Takes the E2E fixture site back to a fresh install of its checkout (tests/e2e/README.md, «Rebuilding from
# clean»): what seed-fixture-site.sh wrote, files and database, is gone, so the next seed proves itself from
# nothing. Run seed-fixture-site.sh after it.
#
# Usage: FL_E2E_SITE_ROOT=/path/to/fields-library-e2e scripts/reset-fixture-site.sh
set -euo pipefail
SITE_ROOT="${FL_E2E_SITE_ROOT:?set FL_E2E_SITE_ROOT to the E2E fixture site checkout}"
cd "$SITE_ROOT"

# It drops a database: only a DDEV project of its own, named <site>-e2e as the README sets it up, never a real site.
name="$(awk '/^name:/ { print $2; exit }' .ddev/config.yaml 2>/dev/null)"
case "$name" in
  *-e2e) ;;
  *) echo "Refusing: ${SITE_ROOT} is the DDEV project «${name}», not an E2E fixture site's own (<site>-e2e)." >&2; exit 1 ;;
esac

# The seed's files: the imports, their migrations and Project Config, the generated CSS and map.json (tracked
# paths back to the checkout, new ones removed), and what it writes outside git.
git checkout -- config fields-library src
git clean -fdq -- config migrations fields-library src
rm -rf storage/fields-library web/uploads/fields-library templates/_fixture
rm -f storage/e2e-fixture-site.json web/uploads/sample-photo*.jpg web/uploads/fixture-photo-*.svg web/uploads/fixture-loop*.webm web/uploads/fixture-clip*.mp4 web/uploads/wordmark*.svg

# Craft's runtime (its caches, compiled templates and classes) goes with the database it describes: it stays in the
# container, out of Mutagen's sync (README), so nothing on the host clears it. A cached licence value would outlive
# the install otherwise.
ddev exec 'rm -rf /var/www/html/storage/runtime/*'

# A fresh install: Project Config already describes the whole content model, and every migration's end state.
ddev craft db/drop-all-tables --interactive=0
password="$(openssl rand -base64 18)"
ddev craft install --interactive=0 --username=admin --password="$password" --email=e2e@example.test \
  --site-name="Fields Library E2E" --site-url='$DEFAULT_SITE_URL' --language=en-US
unset password
last="$(ls migrations/ | grep '^m[0-9].*\.php$' | sort | tail -1 | sed 's/\.php$//')"
ddev craft migrate/mark "$last" --interactive=0
ddev craft up --interactive=0
ddev npm run build
