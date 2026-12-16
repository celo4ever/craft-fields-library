#!/usr/bin/env bash
# A page template's change arriving by `craft up`, as a deploy brings it (docs/specs/PAGE-TEMPLATES.md §4.6), on the E2E
# fixture site. WRITES the database: run it only between scripts/db.sh snapshot and restore, from this folder, with
# FL_E2E_SITE_ROOT set to the fixture site's checkout.
# Each case copies the site's config/ into the web container's /tmp, changes the fixture template there, and runs
# `craft up` against the copy with admin changes off, as production would:
#   1. Section 2, holding content (its Anchor), removed: craft up stops naming the page, and the page is unchanged;
#   2. the empty CTA slot removed: the page follows, its CTA gone;
#   3. the template removed while the page follows it: craft up stops;
#   4. two templates changed by one deploy, a second template B (its own page, ids sorting before the fixture's, so its
#      change is handled first) losing its empty CTA, and the fixture's Section 2, holding content, removed: craft up
#      stops before B's page changes;
#   5. a draft of the linked page, then a deploy that gives the template its CTA slot back: the page follows, craft up
#      names the draft, and applying the draft keeps the page as the template has it (Craft brings the new block in).
# Prints PASS or FAIL per case, and exits 1 on a failure.
set -u
SITE_ROOT="${FL_E2E_SITE_ROOT:?set FL_E2E_SITE_ROOT to the E2E fixture site checkout}"
cd "$SITE_ROOT" || exit 1

# It writes a database: only a DDEV project of its own, named <site>-e2e as the README sets it up, never a real site.
name="$(awk '/^name:/ { print $2; exit }' .ddev/config.yaml 2>/dev/null || true)"
case "$name" in
  *-e2e) ;;
  *) echo "Refusing: ${SITE_ROOT} is the DDEV project «${name}», not an E2E fixture site's own (<site>-e2e)." >&2; exit 1 ;;
esac

RUN="/tmp/fl-template-apply-$(date +%s)"
fail=0

# Pre: $1 is PHP after the opening tag, run with Craft booted and $page the linked page of slug $2 (fixture-linked).
craft_php() {
    printf '%s\n' '<?php' 'require "/var/www/html/bootstrap.php";' '$app = require CRAFT_VENDOR_PATH . "/craftcms/cms/bootstrap/console.php";' \
        "\$page = craft\\elements\\Entry::find()->section('pages')->slug('${2:-fixture-linked}')->status(null)->one();" "$1" | ddev exec php 2>&1 | tail -1
}
# Post: the linked page's (or slug $1's) Sections as their block counts, "1,2" at the start.
state() {
    craft_php '$o = []; foreach (craft\elements\Entry::find()->owner($page)->field("fl_sections_engine")->status(null)->all() as $s) { $o[] = count(craft\elements\Entry::find()->owner($s)->field("fl_modules_engine")->status(null)->all()); } echo implode(",", $o), "\n";' "${1:-fixture-linked}"
}
# Pre: $2 is PHP that changes $t, the fixture template's config, and writes it to $f. Post: craft up's error lines, or
# its whole output when $3 is "all".
deploy() {
    local copy="$RUN-$1"
    ddev exec cp -r /var/www/html/config "$copy" >/dev/null
    printf '%s\n' '<?php' 'require "/var/www/html/vendor/autoload.php";' 'use Symfony\Component\Yaml\Yaml;' \
        "\$d = '$copy/project';" '$f = "$d/fieldsLibrary/templates/c0ffee00-7e3a-4f1b-9c2d-1a2b3c4d5e6f.yaml";' '$t = Yaml::parseFile($f);' "$2" \
        '$y = Yaml::parseFile("$d/project.yaml"); $y["dateModified"] = time(); file_put_contents("$d/project.yaml", Yaml::dump($y, 10, 2));' | ddev exec php >/dev/null 2>&1
    local log
    log=$(ddev exec env CRAFT_CONFIG_PATH="$copy" CRAFT_ALLOW_ADMIN_CHANGES=false php craft up --interactive=0 2>&1)
    if [ "${3:-}" = all ]; then printf '%s\n' "$log"; else grep '^error:' <<<"$log" || true; fi
}
check() { if [ "$2" = "$3" ]; then echo "PASS $1"; else echo "FAIL $1: expected $3, got $2"; fail=1; fi; }

check "the linked page before" "$(state)" "1,2"
check "Section 2 holds content" "$(craft_php '$s = craft\elements\Entry::find()->owner($page)->field("fl_sections_engine")->status(null)->all()[1]; $s->setFieldValue("fl_anchor", "pricing"); echo Craft::$app->getElements()->saveElement($s) ? "saved" : "not saved", "\n";')" "saved"

out=$(deploy 1 'array_splice($t["sections"], 1, 1); file_put_contents($f, Yaml::dump($t, 10, 2));')
check "1. a removed Section holding content stops the apply" "$(grep -c 'Pages hold content' <<<"$out")" "1"
check "1. the page is unchanged" "$(state)" "1,2"

deploy 2 '$t["sections"][1]["modules"] = array_values(array_filter($t["sections"][1]["modules"], fn ($m) => $m["component"] !== "cta")); file_put_contents($f, Yaml::dump($t, 10, 2));' >/dev/null
check "2. the page follows a removed empty slot" "$(state)" "1,1"

out=$(deploy 3 'file_put_contents($f, "");')
check "3. a removed template pages follow stops the apply" "$(grep -c 'Pages follow this template' <<<"$out")" "1"

# B is the fixture template as it was seeded, under ids of its own; $noCta drops a template's CTA as case 2 did.
B='$b = str_replace("c0ffee0", "0b0b0b0", (string) file_get_contents($f)); $b = str_replace(["fixture-landing", "Fixture landing"], ["fixture-landing-b", "Fixture landing B"], $b);
$noCta = fn (array $x): array => array_replace($x, ["sections" => array_replace($x["sections"], [1 => array_replace($x["sections"][1], ["modules" => array_values(array_filter($x["sections"][1]["modules"], fn ($m) => $m["component"] !== "cta"))])])]);
$bFile = "$d/fieldsLibrary/templates/0b0b0b00-7e3a-4f1b-9c2d-1a2b3c4d5e6f.yaml";'
deploy 4a "$B"' file_put_contents($bFile, $b); file_put_contents($f, Yaml::dump($noCta($t), 10, 2));' >/dev/null
check "4. B's page made" "$(craft_php '$made = celo4ever\fieldslibrary\services\PageLinks::newPage(celo4ever\fieldslibrary\BaseFields::templatesService()->getManager()->byUid("0b0b0b00-7e3a-4f1b-9c2d-1a2b3c4d5e6f"), (int) Craft::$app->getEntries()->getSectionByHandle("pages")->id); $p = $made->ok ? $made->data : null; if ($p) { $p->slug = "fixture-linked-b"; Craft::$app->getElements()->saveElement($p); } echo $p ? "made" : "not made", "\n";')" "made"
check "4. B's page before" "$(state fixture-linked-b)" "1,2"
out=$(deploy 4c "$B"' file_put_contents($bFile, Yaml::dump($noCta(Yaml::parse($b)), 10, 2)); $a = $noCta($t); array_splice($a["sections"], 1, 1); file_put_contents($f, Yaml::dump($a, 10, 2));')
check "4. content in the second template stops the apply" "$(grep -c 'Pages hold content' <<<"$out")" "1"
check "4. the first template's page is unchanged" "$(state fixture-linked-b)" "1,2"
check "4. the fixture's page is unchanged" "$(state)" "1,1"

check "5. a draft of the page made" "$(craft_php '$u = craft\elements\User::find()->admin()->one(); echo Craft::$app->getDrafts()->createDraft($page, (int) $u->id, "Deploy check draft") ? "drafted" : "no draft", "\n";')" "drafted"
out=$(deploy 5 "$B"' file_put_contents($bFile, $b);' all)
check "5. the page follows the CTA slot added back" "$(state)" "1,2"
check "5. craft up names the draft made before the change" "$(grep -c '«Fixture: Linked» follows the template «Fixture landing», which changed: its draft «Deploy check draft»' <<<"$out")" "1"
check "5. applying the draft keeps the page as the template has it" "$(craft_php '$d = craft\elements\Entry::find()->draftOf($page)->status(null)->one(); try { Craft::$app->getDrafts()->applyDraft($d); echo "applied\n"; } catch (\Throwable $e) { echo "refused\n"; }') $(state)" "applied 1,2"

exit $fail
