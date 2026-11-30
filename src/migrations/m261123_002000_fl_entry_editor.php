<?php

namespace celo4ever\fieldslibrary\migrations;

use Craft;
use craft\db\Migration;
use craft\db\Query;
use craft\db\Table;
use craft\elements\Entry;
use celo4ever\fieldslibrary\BaseFields;
use celo4ever\fieldslibrary\presets\ConfigRewrite;
use celo4ever\fieldslibrary\presets\ContactLinesUpgrade;
use celo4ever\fieldslibrary\presets\HeadingChipUpgrade;
use celo4ever\fieldslibrary\presets\Preset;
use celo4ever\fieldslibrary\render\RenderEngine;
use celo4ever\fieldslibrary\render\Renderer;
use celo4ever\fieldslibrary\services\ContentMove;
use celo4ever\fieldslibrary\services\Usage;

/**
 * The 2.17.0 entry editor (docs/internal/records/ENTRY-EDITOR-REVIEW.md): what an editor fills is what the page draws.
 *
 * - Every library heading draws the parts its content model offers: the stored presets take the chip's icon, Hero,
 *   Hero carousel, Content and CTA their chip, and Content its subtitle (HeadingChipUpgrade); the footer without form
 *   its contact's email and address (ContactLinesUpgrade).
 * - The Header global's «Dropdowns in the phone menu» switch became the nav option «Dropdowns on phones»: the preset
 *   the Header shows takes Flatten when the switch is off on every site (the off case the switch never drew, N9), and
 *   keeps the default Expand otherwise. The site migration that takes the switch out of the Header runs after this one.
 * - The four Section presets «Vertical: … · No Title» fold into their spacing presets, which a heading without text
 *   leaves without a heading too: their content moves, and they are deleted. A preset folds only as it was shipped
 *   (unmodified, not the default) and when none of its blocks has heading text it hides, which the fold would show;
 *   any other is kept as the site's own; it folds only into a spacing preset unmodified too. The four spacing presets
 *   are renamed «Space above: …», and «Vertical: None» loses the hover image of one site that the v1 converter left.
 * - Content already filled in that the headings now draw (a chip of Hero, Hero carousel, Content or CTA, Content's
 *   subtitle, a chip's icon) is reported before any write.
 *
 * The content is the database's, so it moves in every environment. Project Config is written only while the project
 * config files are below 2.17.0.
 *
 * down: irreversible; the rollback is the DDEV snapshot pre-entry-editor.
 *
 * @internal
 */
class m261123_002000_fl_entry_editor extends Migration
{
    public const SCHEMA_VERSION = '2.17.0';

    private const NAV = 'nav';

    private const SECTION = 'section';

    /** fl_chip_field's «Icon» layout element. */
    private const CHIP_ICON = '85f7331b-6025-4c43-936c-60c546f27e10';

    /** The Header global's layout elements: its «Dropdowns in the phone menu» switch and its «Preset». */
    public const HEADER_SWITCH = 'fc6e7025-dd6e-4bae-971b-8c0388b57371';

    public const HEADER_PRESET = 'da52882f-21a1-42d4-8ac0-033d6f6ac385';

    /** «Vertical: … · No Title» => the spacing preset it folds into. */
    public const FOLDED = [
        'a9c461c0-319b-4bc4-afa3-e9665c4116a9' => 'd7051dff-9322-42c1-bd3e-67191b4c36d1',
        'e2ea91fd-6b31-4ba1-9e5e-5f1575c4f595' => '322fe3e8-d018-43ff-934b-4bfec5def0cc',
        'e758053e-3078-46d5-8bff-00d754e2ec7d' => '37cb81f5-75cf-4e79-bcba-de3aba76ec3f',
        '348f6147-b9dd-4d9e-9972-e844310bef35' => '7eb5039c-c732-4a51-b42e-8f2111e22b9a',
    ];

    /** «Vertical: None», and the hover image its content took from the v1 converter: an asset of one site. */
    public const NONE = 'd7051dff-9322-42c1-bd3e-67191b4c36d1';

    public const STRAY_HOVER = '042fd43c-f5b3-4493-8031-42ccc6fcceb1';

    /** The spacing presets' shipped names before and from 2.17.0: uid => [old, new]. */
    public const RENAMED = [
        'd7051dff-9322-42c1-bd3e-67191b4c36d1' => ['Vertical: None', 'Space above: None'],
        '322fe3e8-d018-43ff-934b-4bfec5def0cc' => ['Vertical: Compact', 'Space above: Compact'],
        '37cb81f5-75cf-4e79-bcba-de3aba76ec3f' => ['Vertical: Default', 'Space above: Default'],
        '7eb5039c-c732-4a51-b42e-8f2111e22b9a' => ['Vertical: Wide', 'Space above: Wide'],
    ];

    // Pre:  the plugin is installed; Project Config is writable
    // Post: while the project config files are below 2.17.0: nothing is written and false is returned when a «No Title»
    //       preset to fold is still referenced by another preset; otherwise the stored presets are upgraded
    //       (ConfigRewrite::run() with upgrade()), the Header's flattened preset marked (markedFlat()), the content of each
    //       folded preset (folded()) moved to its spacing preset, the folded presets removed, the kept ones made the
    //       site's own (as the rewrite left them) and the spacing presets renamed (renamed()), one line printed each,
    //       after a report of the content already filled in that the 2.17.0 headings now draw (drawnNow()). Otherwise
    //       (another environment, whose files this migration's first run wrote): the same report; the content of each
    //       «No Title» preset this environment held and the files no longer hold moves to its spacing preset, the blocks
    //       whose heading that shows printed, and a Header whose switch disagrees with its preset in the files printed
    public function safeUp(): bool
    {
        $projectConfig = Craft::$app->getProjectConfig();
        $schemaVersion = $projectConfig->get('plugins.fields-library.schemaVersion', true);
        $usage = Usage::craft();
        $engine = BaseFields::instance()->service(Renderer::SERVICE_ID, Renderer::class)->getEngine();
        $flatten = self::flattens(array_column(self::primaryFirst(Usage::craftValues([self::HEADER_SWITCH])), 'raw'));
        $known = static fn (string $uid): bool => $projectConfig->get(Preset::configPath(self::NAV, strtolower($uid))) !== null;
        $header = self::headerPreset(array_column(self::primaryFirst(Usage::craftValues([self::HEADER_PRESET])), 'raw'), BaseFields::presetsService()->defaultFor(self::NAV)?->uid, $known);
        $showing = static function (Preset $render, array $items) use ($engine): array {
            $shown = [];
            foreach ($items as $item) {
                if (($item['type'] ?? null) === Usage::TYPE_REVISION) {
                    continue;
                }
                $title = (string) ($item['title'] ?? "element {$item['elementId']}");
                $element = Entry::find()->id((int) $item['elementId'])->siteId((int) $item['siteId'])->drafts(null)->provisionalDrafts(null)->status(null)->one();
                try {
                    $heading = $element === null ? null : ($engine->context(self::SECTION, $render, ['mode' => 'site', 'source' => $element, 'shown' => null])['vars']['p']['heading'] ?? []);
                } catch (\Throwable) {
                    $heading = null;
                }
                if ($heading === null) {
                    $shown[] = "{$title} (not checked)";
                } elseif (array_filter($heading, static fn (mixed $part): bool => $part !== null) !== []) {
                    $shown[] = $title;
                }
            }

            return $shown;
        };
        $stored = static function (string $uid, bool $files = false) use ($projectConfig): ?Preset {
            $config = $projectConfig->get(Preset::configPath(self::SECTION, $uid), $files);

            return is_array($config) ? Preset::fromConfig(self::SECTION, $uid, $config) : null;
        };

        if (!self::configPending($schemaVersion)) {
            // The files are what `craft up` applies after this migration; the working config is still this
            // environment's own, so it tells which «No Title» presets this environment held.
            foreach (self::drawnNow($engine) as $line) {
                echo "    > {$line}\n";
            }
            $inFiles = static fn (string $uid): bool => $projectConfig->get(Preset::configPath(self::SECTION, $uid), true) !== null;
            $gone = array_filter(self::FOLDED, static fn (string $into, string $uid): bool => $inFiles($into) && !$inFiles($uid) && $stored($uid) !== null, ARRAY_FILTER_USE_BOTH);
            foreach ($gone as $uid => $into) {
                $target = $stored($into, true);
                $stub = new Preset($uid, self::SECTION, 'default', 'no-title', 'No Title', 1, [], 0, Preset::SOURCE_DEFAULT, null);
                foreach ($target === null ? [] : $showing($target, $usage->of($stub)['content']) as $title) {
                    echo "    > {$title}: its section's heading, which its «No Title» preset hid, shows now\n";
                }
            }
            $navFiles = $projectConfig->get(Preset::CONFIG_ROOT . '.' . self::NAV, true);
            $navFiles = is_array($navFiles) ? array_change_key_case($navFiles) : [];
            $default = array_key_first(array_filter($navFiles, static fn (mixed $config): bool => is_array($config) && ($config['isDefault'] ?? false) === true));
            $header = self::headerPreset(array_column(self::primaryFirst(Usage::craftValues([self::HEADER_PRESET])), 'raw'), $default === null ? null : (string) $default, static fn (string $uid): bool => isset($navFiles[strtolower($uid)]));
            $option = $header === null ? null : ($navFiles[$header]['settings']['options']['mobileDropdowns'] ?? 'expand');
            if ($option !== null && ($option === 'flatten') !== $flatten) {
                echo "    > the Header's phone-menu switch here says " . ($flatten ? 'Flatten' : 'Expand') . ", its preset {$option}: set «Dropdowns on phones» in the preset if this site wants the other\n";
            }
            $moved = ContentMove::run(self::SECTION, array_change_key_case($gone));
            echo "    > the project config files are at schema {$schemaVersion}: {$moved} content value(s) moved to the spacing presets\n";

            return true;
        }

        $intos = array_map($stored, self::FOLDED);
        $showsHeading = static fn (Preset $preset): bool => $showing($preset, $usage->of($preset)['content']) !== [];
        ['fold' => $fold, 'keep' => $keep] = self::folded(array_values(array_filter(array_map($stored, array_keys(self::FOLDED)))), $intos, $showsHeading);
        foreach ($fold as $preset) {
            $users = $usage->of($preset);
            if (($users['presets'] ?? []) !== []) {
                echo '    > blocked: ' . Usage::inUseMessage($preset, ['content' => [], 'presets' => $users['presets']]) . "\n";
                echo "    > nothing was written\n";

                return false;
            }
        }
        foreach (self::drawnNow($engine) as $line) {
            echo "    > {$line}\n";
        }

        $rewritten = ConfigRewrite::run(
            self::SCHEMA_VERSION,
            'Fields Library 2.17.0: the heading chip, the contact lines and the phone menu',
            static fn (Preset $preset): ?array => self::upgrade($preset, $header, $flatten),
        );
        if (!$rewritten) {
            return false;
        }
        $nav = $header === null ? null : $projectConfig->get(Preset::configPath(self::NAV, strtolower($header)));
        $marked = is_array($nav) ? self::markedFlat(Preset::fromConfig(self::NAV, strtolower((string) $header), $nav)) : null;
        if ($marked !== null) {
            $projectConfig->set($marked->path(), $marked->toConfig(), "Fields Library 2.17.0: the Header's phone menu flattens on this site");
            echo "    > nav/{$marked->handle} flattens its dropdowns on phones, as the Header's switch was off\n";
        }

        $moved = ContentMove::run(self::SECTION, array_change_key_case(array_intersect_key(self::FOLDED, array_flip(array_map(static fn (Preset $p): string => $p->uid, $fold)))));
        foreach ($fold as $preset) {
            $projectConfig->remove($preset->path(), "Fields Library 2.17.0: fold “{$preset->name}” into its spacing preset");
            echo "    > folded {$preset->handle} into its spacing preset\n";
        }
        foreach ($keep as $preset) {
            $preset = $stored($preset->uid) ?? $preset;
            $projectConfig->set($preset->path(), $preset->with(['source' => Preset::SOURCE_USER, 'shippedHash' => null])->toConfig(), "Fields Library 2.17.0: keep “{$preset->name}” as the site's own");
            echo "    > kept {$preset->handle} as the site's own\n";
        }
        foreach (self::renamed(array_values(array_filter(array_map($stored, array_keys(self::RENAMED))))) as $preset) {
            $projectConfig->set($preset->path(), $preset->toConfig(), "Fields Library 2.17.0: rename to “{$preset->name}”");
            echo "    > renamed {$preset->handle} to {$preset->name}\n";
        }
        echo "    > {$moved} content value(s) moved to the spacing presets\n";

        return true;
    }

    // Pre:  none
    // Post: prints why the migration cannot be reverted and returns false
    public function safeDown(): bool
    {
        echo "    > m261123_002000_fl_entry_editor cannot be reverted: the «No Title» Section presets were deleted and their content moved. Restore the DDEV snapshot pre-entry-editor with the plugin and site code it was taken from.\n";

        return false;
    }

    // Pre:  $preset is a stored preset; $header the uid of the preset the Header global shows (or null); $flatten whether
    //       it takes Flatten
    // Post: returns its settings with the chip (HeadingChipUpgrade), the contact lines (ContactLinesUpgrade), «Vertical:
    //       None» unmodified since install without its stray hover image (STRAY_HOVER, which the shipped file no longer
    //       names) and, for the Header's nav preset when $flatten and it sets no mobileDropdowns, mobileDropdowns Flatten;
    //       null when none changes them
    public static function upgrade(Preset $preset, ?string $header, bool $flatten): ?array
    {
        $settings = $preset->settings;
        $stray = strtolower($preset->uid) === self::NONE && $preset->isModified() === false
            && ($settings['nodes']['content']['bg']['hover'] ?? null) === self::STRAY_HOVER;
        if ($stray) {
            unset($settings['nodes']['content']['bg']);
        }
        $chip = HeadingChipUpgrade::upgradeSettings($preset->component, $settings);
        $settings = $chip ?? $settings;
        $lines = ContactLinesUpgrade::upgradeSettings($preset->component, $preset->variant, $settings);
        $settings = $lines ?? $settings;
        $phone = $flatten && $preset->component === self::NAV && $header !== null && strtolower($preset->uid) === strtolower($header)
            && !isset($settings['options']['mobileDropdowns']);
        if ($phone) {
            $settings['options'] = (is_array($settings['options'] ?? null) ? $settings['options'] : []) + ['mobileDropdowns' => 'flatten'];
        }

        return $chip === null && $lines === null && !$phone && !$stray ? null : $settings;
    }

    // Pre:  $values are the Header's stored switch values, one per site, as Usage::craftValues() decodes them
    // Post: returns whether its dropdowns flatten: some site saved the switch, and every site that did saved it off. A
    //       Header nobody saved has no look to keep, so it takes Expand, the option's default
    public static function flattens(array $values): bool
    {
        $saved = array_filter($values, static fn (mixed $raw): bool => $raw !== null && $raw !== '');
        foreach ($saved as $raw) {
            if (filter_var($raw, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) === true) {
                return false;
            }
        }

        return $saved !== [];
    }

    // Pre:  $values are the Header's stored «Preset» values, the primary site's first (primaryFirst()), as
    //       Usage::craftValues() decodes them; $default the nav's default preset uid, or null; $known(uid) tells whether a
    //       nav preset has that uid
    // Post: returns the preset uid the Header shows, in lower case: its first stored uid that names a nav preset, else
    //       $default (what the renderer draws for a value that names none)
    public static function headerPreset(array $values, ?string $default, \Closure $known): ?string
    {
        foreach ($values as $raw) {
            if (is_string($raw) && trim($raw) !== '' && $known(trim($raw))) {
                return strtolower(trim($raw));
            }
        }

        return $default === null ? null : strtolower($default);
    }

    // Pre:  $rows are Usage::craftValues() rows
    // Post: returns them with the primary site's first, in their order otherwise
    public static function primaryFirst(array $rows, ?int $primary = null): array
    {
        $primary ??= Craft::$app->getSites()->getPrimarySite()->id;
        usort($rows, static fn (array $a, array $b): int => ((int) $a['siteId'] !== $primary) <=> ((int) $b['siteId'] !== $primary));

        return $rows;
    }

    // Pre:  $engine is the site's render engine
    // Post: returns a line per kind of content already filled in that the 2.17.0 headings now draw: the chip of Hero,
    //       Hero carousel, Content and CTA blocks, Content's subtitle, and chip icons in any block (drafts, revisions
    //       and trashed elements left out); a line for what could not be checked; none when there is none
    public static function drawnNow(RenderEngine $engine): array
    {
        $lines = [];
        foreach (['hero' => ['chip'], 'hero-carousel' => ['chip'], 'content' => ['chip', 'subtitle'], 'cta' => ['chip']] as $component => $parts) {
            $type = $engine->library()->get($component)?->craft()['entryType'] ?? null;
            $counts = array_fill_keys($parts, 0);
            foreach ($type === null ? [] : Entry::find()->type($type)->status(null)->site('*')->all() as $block) {
                try {
                    $heading = $engine->context($component, null, ['mode' => 'site', 'source' => $block, 'shown' => null])['vars']['p']['heading'] ?? [];
                } catch (\Throwable) {
                    $lines[] = "{$component} block {$block->id}: not checked, its render failed";
                    continue;
                }
                foreach ($parts as $part) {
                    $counts[$part] = ($counts[$part] ?? 0) + (($heading[$part] ?? null) !== null ? 1 : 0);
                }
            }
            foreach (array_filter($counts) as $part => $count) {
                $lines[] = "{$count} {$component} block(s) already hold a {$part}, which 2.17.0 now draws";
            }
        }
        $filled = array_unique(array_map(static fn (array $row): int => (int) $row['elementId'], array_filter(Usage::craftValues([self::CHIP_ICON]), static fn (array $row): bool => is_array($row['raw']) && $row['raw'] !== [])));
        $icons = $filled === [] ? 0 : (int) (new Query())->from(Table::ELEMENTS)->where(['id' => $filled, 'draftId' => null, 'revisionId' => null, 'dateDeleted' => null])->count();
        if ($icons > 0) {
            $lines[] = "{$icons} block(s) already hold a chip icon, which 2.17.0 now draws";
        }

        return $lines;
    }

    // Pre:  $preset is a stored nav preset after the rewrite
    // Post: returns it marked as the site's change when the rewrite gave it Flatten and kept it unmodified (its
    //       shippedHash then the settings it had with Expand, so presets/install leaves it), else null
    public static function markedFlat(Preset $preset): ?Preset
    {
        if (($preset->settings['options']['mobileDropdowns'] ?? null) !== 'flatten' || $preset->isModified() !== false) {
            return null;
        }
        $settings = $preset->settings;
        $settings['options']['mobileDropdowns'] = 'expand';

        return $preset->with(['shippedHash' => $preset->with(['settings' => $settings])->settingsHash()]);
    }

    // Pre:  $noTitle are the stored «No Title» presets; $intos maps each FOLDED uid to its stored spacing preset (or
    //       null); $showsHeading(Preset) tells whether a block of a preset has heading text
    // Post: returns {fold, keep}: fold holds each of $noTitle unmodified since install, not the default and with no block
    //       that has heading text, whose spacing preset is stored and unmodified too (so the blocks take the look it
    //       shipped with); keep holds the rest
    public static function folded(array $noTitle, array $intos, \Closure $showsHeading): array
    {
        $fold = $keep = [];
        foreach ($noTitle as $preset) {
            $into = $intos[$preset->uid] ?? null;
            if ($into !== null && $into->isModified() === false && $preset->isModified() === false && !$preset->isDefault && !$showsHeading($preset)) {
                $fold[] = $preset;
            } else {
                $keep[] = $preset;
            }
        }

        return ['fold' => $fold, 'keep' => $keep];
    }

    // Pre:  $spacing are the stored spacing presets of RENAMED
    // Post: returns each one still named as shipped, with its 2.17.0 name; a site's own name is kept
    public static function renamed(array $spacing): array
    {
        $renamed = [];
        foreach ($spacing as $preset) {
            [$old, $new] = self::RENAMED[$preset->uid] ?? [null, null];
            if ($old !== null && $preset->name === $old) {
                $renamed[] = $preset->with(['name' => $new]);
            }
        }

        return $renamed;
    }

    // Pre:  $schemaVersion is plugins.fields-library.schemaVersion from the project config files (or null)
    // Post: returns whether the Project Config writes are still to make: no schema version, or one below SCHEMA_VERSION
    public static function configPending(mixed $schemaVersion): bool
    {
        return ConfigRewrite::pending($schemaVersion, self::SCHEMA_VERSION);
    }
}
