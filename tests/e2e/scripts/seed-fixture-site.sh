#!/usr/bin/env bash
# Seeds the dedicated, rebuildable E2E fixture site (never fields-library-web: tests/e2e/README.md) with the Figma
# imports some Playwright specs need, entirely from the plugin's own frozen fixtures
# (tests/fixtures/figma/*) — no FIGMA_TOKEN, no network — then with the two Formie forms and the home page's
# own widget kit (menu/FAQ/carousel/tabs/forms) the specs that read real front-end content need
# (tests/e2e/fixtures/formie-*.json, scripts/seed-fixture-content.php). Idempotent: building a handle that is
# already installed just reinstalls it (figma/build + craft up), importing a form that already exists updates
# it, and the content script saves its post again and does nothing else once the kit page already holds a Tabs
# module. No associative
# arrays: the host's /bin/bash is 3.2, which lacks them, same constraint as this directory's db.sh.
#
# Usage: FL_E2E_SITE_ROOT=/path/to/fields-library-e2e scripts/seed-fixture-site.sh
#
# The Brand starts as the plugin's default one, whatever the reference site's is, so nothing of fields-library-web's Brand
# reaches this site. One Brand is active at a time (fieldsLibrary.brand.source.fileKey, the Figma file it was last
# loaded from): loading a fileKey's foundations makes it the active one (the tokens of the one before stay as the
# Brand's own). FOUNDATIONS is bound, and its HANDLES built, in the order written below, so
# whichever fileKey's line comes LAST is the one left active when the script finishes — area's, today,
# because that is what A-widgets.spec.ts's already-migrated tests need. A spec whose design system is not the
# one left active fails on "Brand not active": re-order FOUNDATIONS (and re-run) before that spec, or extend
# this script to take which one to leave active as an argument once more than one spec file needs that.
#
# Extend FOUNDATIONS, STYLE_SETS, HANDLES and CHECK_HANDLES together as more specs move to this site (plan:
# "El resto"). The import line's own station tracking (fieldslibrary_import_items) needs a live Figma sync
# to move PAST "To check" (Ready for dev status, a fingerprint) — out of scope here — but figma/check
# itself, which creates the item and its "checked" history event a review page shows, is this plugin's own
# plan/structure artifacts only, already on disk from figma/plan: no network.
set -euo pipefail
cd "$(dirname "$0")/../../.."
PLUGIN_ROOT="$(pwd)"
SITE_ROOT="${FL_E2E_SITE_ROOT:?set FL_E2E_SITE_ROOT to the E2E fixture site checkout}"
# It writes a site's database and files: only a DDEV project of its own, named <site>-e2e as the README sets it up.
name="$(awk '/^name:/ { print $2; exit }' "$SITE_ROOT/.ddev/config.yaml" 2>/dev/null || true)"
case "$name" in
  *-e2e) ;;
  *) echo "Refusing: ${SITE_ROOT} is the DDEV project «${name}», not an E2E fixture site's own (<site>-e2e)." >&2; exit 1 ;;
esac
# The imports it seeds come from bought design kits, whose fixtures only the makers' private repository holds.
[ -d "$PLUGIN_ROOT/docs/internal/fixtures/figma" ] || { echo "Clone the makers' private repository at docs/internal/: the fixture site's imports are its design kits' fixtures." >&2; exit 66; }

# fileKey => the frozen foundations export to bind the Brand to, so the importer's `contract.foundations`
# check passes and Figma-sourced colours/type/spacing translate. Order matters: see the note above.
FOUNDATIONS="
aBO6tKTGKPyZFnKAWRG9Vn docs/internal/fixtures/figma/foundations-ilumnia.json
KrkP1G5sLn8BNfmwEgMTyo docs/internal/fixtures/figma/foundations-area.json
"

# A scratch handle to stage a button/link SET fixture under (figma/styles reads the same
# storage/fields-library/figma/<handle>/snapshot.json figma/build does, so any handle name free in this
# site works), its fileKey, the frozen fixture, and the style component (--component): "scratchHandle
# fileKey fixturePath component".
#
# Empty, on purpose. A design system's real button/link style presets carry its own foundation-derived
# custom textSize/textColor tokens, which only resolve while THAT system's Brand is active
# (TokenSets::fromBrand(), Brand-wide — unlike colours' per-import "Brand not active" skip, there is no
# tolerant fallback for these). The moment this script switches the active Brand to the OTHER system (see
# the note above), css/export hard-fails on every such preset already stored from the first one ("Does not
# compile"), persisted-across-runs state or not. Tried it for both Ilumnia's and Area's own button sets and
# backed out both times. Map a flagged instance by hand instead (below) — every spec seeded here only needs
# its button/link node's `ref` to resolve to SOME preset, never that specific design system's own look.
STYLE_SETS="
"

# A button/link instance figma/plan flags (contract.button) with no real style preset built for it here,
# mapped instead to the library's own shipped default of that kind (figma/plan's own error: "map it to
# one") — "fileKey presetComponent variantKey" (variantKey last: the only field with spaces in it, e.g.
# "Style=Outline light"). Found by running figma/plan on every handle below in turn and reading what it
# flags — expect to extend this the same way for a new handle, not to guess it up front.
MAP_FALLBACKS="
aBO6tKTGKPyZFnKAWRG9Vn button-style Button|Size=Default, Style=Primary
aBO6tKTGKPyZFnKAWRG9Vn button-style Button|Size=Default, Style=Dark
aBO6tKTGKPyZFnKAWRG9Vn button-style Button|Size=Small, Style=Primary
aBO6tKTGKPyZFnKAWRG9Vn button-style Button|Size=Small, Style=Outline light
aBO6tKTGKPyZFnKAWRG9Vn button-style Button|Size=Default, Style=Outline light
aBO6tKTGKPyZFnKAWRG9Vn link-style Text link|Style=Large
aBO6tKTGKPyZFnKAWRG9Vn link-style Text link|Style=Plain light
aBO6tKTGKPyZFnKAWRG9Vn link-style Text link|Style=Nav
aBO6tKTGKPyZFnKAWRG9Vn link-style Text link|Style=Nav light
aBO6tKTGKPyZFnKAWRG9Vn link-style Text link|Style=Footer
KrkP1G5sLn8BNfmwEgMTyo button-style Button|Style=Primary
KrkP1G5sLn8BNfmwEgMTyo button-style Button linkout|Style=Dark
KrkP1G5sLn8BNfmwEgMTyo link-style Text link|Style=Nav
"

# A global component's own Figma root is named after what it is ("Header", "Footer"), same as the
# library's own fl_global_nav/fl_footer and every other design system's — Craft refuses two GlobalSets
# sharing a name, so a global handle built here needs its own, prefixed one: "handle newName".
RENAME_GLOBALS="
ilumnia-nav Ilumnia Header
ilumnia-footer Ilumnia Footer
area-nav Area Header
area-footer Area Footer
"

# This plugin's own component.php `name` is the Figma root's own name ("01", "Services"), never carrying
# the design system's identity the way the real historical Ilumnia import's did ("Ilumnia · Hero", "Ilumnia
# · Services" — most likely a manual rename after import, since figma/build has no naming override of its
# own). Rename only the ones a seeded spec's own assertion names: "handle newName".
RENAME_COMPONENTS="
ilumnia-hero Ilumnia · Hero
ilumnia-services Ilumnia · Services
"

# Handles whose import-line item a seeded spec expects to carry a real "checked" history event
# (F-imports.spec.ts's review-page test). figma/check reads only this plugin's own plan/structure
# artifacts already on disk from figma/plan above — no live Figma sync needed — and creates the item at
# its default station ("To check") if it does not exist yet. One line per handle.
CHECK_HANDLES="
ilumnia-services
"

# handle fileKey, in dependency order (none here reference another handle in this list; building any handle
# needs its own fileKey's foundations already bound, same note as above).
HANDLES="
ilumnia-hero aBO6tKTGKPyZFnKAWRG9Vn
ilumnia-intro aBO6tKTGKPyZFnKAWRG9Vn
ilumnia-services aBO6tKTGKPyZFnKAWRG9Vn
ilumnia-steps aBO6tKTGKPyZFnKAWRG9Vn
ilumnia-about aBO6tKTGKPyZFnKAWRG9Vn
ilumnia-pricing aBO6tKTGKPyZFnKAWRG9Vn
ilumnia-nav aBO6tKTGKPyZFnKAWRG9Vn
ilumnia-footer aBO6tKTGKPyZFnKAWRG9Vn
area-comparison KrkP1G5sLn8BNfmwEgMTyo
area-nav KrkP1G5sLn8BNfmwEgMTyo
area-hero KrkP1G5sLn8BNfmwEgMTyo
area-footer KrkP1G5sLn8BNfmwEgMTyo
"""

# An import's form place, marked after its import as a site builder does (figma/form, docs/integrations/
# FORMIE-WITH-FIELDS-LIBRARY.md §2): "handle node place". area-footer's newsletter, as the fixture's own
# golden test places it (tests/Figma/FormSlotTest.php), for S-form-row's /area.
FORM_PLACES="
area-footer content start
"

# Two packages of the reference site's own design system are detached imports, its own components (no lock): they use
# these tokens of the reference site's Brand, which the default Brand lacks, so their presets would wait for that Brand
# (docs/specs/P4-BRAND.md §9). The seed carries each over from the reference site's Brand file, so the presets install
# and draw them; a line retires itself once its package is no longer in the checkout.
SITE_TOKENS="
home-nav spacing space-53
home-nav spacing space-35
home-pricing textStyles h4
home-pricing textStyles relaxed
home-pricing textStyles body-md-loose
"

#  < /dev/null: a ddev/craft command must never read the surrounding `while read` loop's own piped stdin —
#  nested "echo ... | while read" loops lose sync and stop after one iteration the moment anything inside
#  them touches that pipe.
ddev() { (cd "$SITE_ROOT" && command ddev "$@" < /dev/null); }

# The site's own Brand is set aside first, as a Brand file (docs/specs/P4-BRAND.md §9): once the fixtures' foundations
# replace it, a preset of the site's own design system (fields-library-web's home imports and their button and link styles)
# waits for its Brand («Brand not active») instead of failing css/export. Then the plugin's default Brand replaces
# it, since a foundations load keeps the tokens the Brand already has: the fixtures' foundations then lie over the
# default Brand alone, and a change to fields-library-web's Brand never moves what the specs measure here. Only the
# detached packages' tokens come over (SITE_TOKENS), so those packages draw their looks instead of waiting.
echo "== setting the site's own Brand aside =="
ddev craft fields-library/brand/save @root/fields-library/brands/site.json
echo "== starting from the default Brand =="
ddev craft fields-library/brand/save /var/www/html/storage/fields-library/brand-default.json --defaults
carried="$(echo "$SITE_TOKENS" | while read -r handle kind slug; do
  if [ -n "$handle" ] && [ -d "$SITE_ROOT/fields-library/components/$handle" ]; then echo "$kind/$slug"; fi
done | tr '\n' ' ')"
if [ -n "$carried" ]; then
  echo "== carrying the detached packages' tokens: $carried=="
  ddev exec php /var/www/html/plugins/fields-library/tests/e2e/scripts/carry-brand-tokens.php \
    /var/www/html/fields-library/brands/site.json /var/www/html/storage/fields-library/brand-default.json $carried
fi
ddev craft fields-library/brand/load /var/www/html/storage/fields-library/brand-default.json

echo "$FOUNDATIONS" | while read -r fileKey export; do
  [ -z "$fileKey" ] && continue
  echo "== binding Brand foundations: $fileKey =="
  # --take=all: the fixture binds each file whole, a token of the Brand's own that the file also names included.
  ddev craft fields-library/figma/foundations --file="/var/www/html/plugins/fields-library/$export" --take=all
  ddev npm run build

  echo "$STYLE_SETS" | while read -r scratch setFileKey fixture component; do
    [ "$setFileKey" = "$fileKey" ] || continue
    echo "== building styles from $scratch ($fileKey) =="
    fixtureDir="$(dirname "$PLUGIN_ROOT/$fixture")"
    mkdir -p "$SITE_ROOT/storage/fields-library/figma/$scratch"
    cp "$PLUGIN_ROOT/$fixture" "$SITE_ROOT/storage/fields-library/figma/$scratch/snapshot.json"
    [ -d "$fixtureDir/icons" ] && cp -r "$fixtureDir/icons" "$SITE_ROOT/storage/fields-library/figma/$scratch/"
    ddev craft fields-library/figma/styles "$scratch" --component="$component"
    ddev craft fields-library/presets/import "/var/www/html/fields-library/figma/styles/$scratch.json"
  done

  echo "$MAP_FALLBACKS" | while read -r mapFileKey presetComponent variantKey; do
    [ "$mapFileKey" = "$fileKey" ] || continue
    php -r '
$path = $argv[1];
$data = json_decode(file_get_contents($path), true);
$preset = $argv[4] === "button-style" ? "427378fc-e682-4fdc-9d80-7f551f488c8e" : "a0b79920-3572-49c4-9078-0a1c0d279bd9";
$data["components"]["{$argv[2]}/{$argv[3]}"] ??= ["component" => $argv[4], "name" => "Primary", "preset" => $preset, "status" => "confirmed"];
file_put_contents($path, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n");
' "$SITE_ROOT/fields-library/figma/map.json" "$mapFileKey" "$variantKey" "$presetComponent"
  done

  echo "$HANDLES" | while read -r handle handleFileKey; do
    [ "$handleFileKey" = "$fileKey" ] || continue
    echo "== seeding $handle ($fileKey) =="
    mkdir -p "$SITE_ROOT/storage/fields-library/figma/$handle"
    for item in snapshot.json images fills icons; do
      src="$PLUGIN_ROOT/docs/internal/fixtures/figma/$handle/$item"
      [ -e "$src" ] && cp -r "$src" "$SITE_ROOT/storage/fields-library/figma/$handle/"
    done
    ddev craft fields-library/figma/plan "$handle"
    ddev craft fields-library/figma/build "$handle"
    formPlace="$(echo "$FORM_PLACES" | awk -v h="$handle" '$1 == h { print $2 " " $3 }')"
    if [ -n "$formPlace" ]; then
      set -- $formPlace
      ddev craft fields-library/figma/form "$handle" "$1" --place="$2"
    fi
    newName="$(echo "$RENAME_GLOBALS" | awk -v h="$handle" '$1 == h { $1 = ""; sub(/^ /, ""); print }')"
    if [ -n "$newName" ]; then
      php -r '
$path = $argv[1];
$data = json_decode(file_get_contents($path), true);
$data["globalSet"]["name"] = $argv[2];
file_put_contents($path, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n");
' "$SITE_ROOT/fields-library/components/$handle/content-model.json" "$newName"
    fi
    componentName="$(echo "$RENAME_COMPONENTS" | awk -v h="$handle" '$1 == h { $1 = ""; sub(/^ /, ""); print }')"
    if [ -n "$componentName" ]; then
      php -r '
$path = $argv[1];
$php = file_get_contents($path);
$php = preg_replace("/\x27name\x27\s*=>\s*\x27[^\x27]*\x27,/", "\x27name\x27 => " . var_export($argv[2], true) . ",", $php, 1);
file_put_contents($path, $php);
' "$SITE_ROOT/fields-library/components/$handle/component.php" "$componentName"
    fi
  done

  # Installing each handle's presets (craft up, which runs its migration) must happen HERE, while this
  # fileKey's foundations are still the active Brand: PresetManager::install() leaves a package's presets
  # out of Project Config entirely ("inactive", not just unstyled) when built under one Brand but installed
  # under another — exactly what moving this to one `craft up` after the whole loop silently did the first
  # time this script ran both design systems in one go.
  ddev craft up

  echo "$CHECK_HANDLES" | while read -r handle; do
    [ -z "$handle" ] && continue
    found="$(echo "$HANDLES" | awk -v h="$handle" -v f="$fileKey" '$1 == h && $2 == f')"
    [ -n "$found" ] || continue
    echo "== checking $handle =="
    ddev craft fields-library/figma/check "$handle"
  done
done

# A component Structure mode made (docs/specs/STRUCTURE-MODE.md), for the specs that open Structure mode without writing
# (S-structure, H-a11y-cp): the writers' frozen golden package of tests/fixtures/structure/list, installed as a
# hand-made package is (components/migration, then craft up). Idempotent: the same files write no new migration.
echo "== installing the structure package pricing-cards =="
mkdir -p "$SITE_ROOT/fields-library/components/pricing-cards"
cp -R "$PLUGIN_ROOT/tests/fixtures/structure/list/expected/." "$SITE_ROOT/fields-library/components/pricing-cards/"
ddev craft fields-library/components/migration pricing-cards
ddev craft up --interactive=0
ddev craft fields-library/components/validate pricing-cards

# The two Formie forms S-site/H-a11y-site/H-a11y-forms/H-write-forms need (exported once from fields-library-web with
# `ddev craft formie/forms/export contact,newsletter`, tests/e2e/README.md). Import (no --create) updates the
# form if its handle already exists, so re-running this script is idempotent here too.
echo "== importing the Formie forms =="
ddev craft formie/forms/import "/var/www/html/plugins/fields-library/tests/e2e/fixtures/formie-contact.json"
ddev craft formie/forms/import "/var/www/html/plugins/fields-library/tests/e2e/fixtures/formie-newsletter.json"

# The page template S-templates, H-a11y-cp and V-readonly-ui open: two Sections on shipped presets, a Hero, then
# Features and a CTA on a band (docs/specs/PAGE-TEMPLATES.md). Import keeps its uid, so re-running updates it.
echo "== importing the page template =="
ddev craft fields-library/templates/import "/var/www/html/plugins/fields-library/tests/e2e/fixtures/page-templates.json"

# The version's shipped presets, as a site that updates installs them: what the specs read is what such a site gets,
# not the presets the fixture's Project Config was last written with. Before the content seed, whose fixture presets
# are copies of shipped ones and so copy the version's, and before css/export and the build, which take their classes.
echo "== installing the shipped presets =="
ddev craft fields-library/presets/install

echo "== seeding the fixture pages (the kit, Contact, /area, the post) =="
mkdir -p "$SITE_ROOT/templates/_fixture"
cp "$PLUGIN_ROOT/docs/internal/fixtures/e2e/templates/area.twig" "$SITE_ROOT/templates/_fixture/area.twig"
cp "$PLUGIN_ROOT/tests/e2e/fixtures/templates/library.twig" "$SITE_ROOT/templates/_fixture/library.twig"
ddev exec php "/var/www/html/plugins/fields-library/tests/e2e/scripts/seed-fixture-content.php"

ddev craft project-config/diff
ddev craft fields-library/css/export
ddev npm run build
ddev craft fields-library/css/verify
echo "== seeded: $(echo "$HANDLES" | awk 'NF {print $1}' | tr '\n' ' ') =="
