<?php

namespace celo4ever\fieldslibrary\figma;

use celo4ever\fieldslibrary\controls\Registry;
use celo4ever\fieldslibrary\figma\styles\StyleLooks;
use celo4ever\fieldslibrary\manifest\ComponentDefinition;
use celo4ever\fieldslibrary\presets\KeyboardLooksUpgrade;
use celo4ever\fieldslibrary\presets\Preset;
use celo4ever\fieldslibrary\presets\PresetManager;

/**
 * The media ring of an imported component's controls over a video (figma/keyboard-looks): an import before 1.12.0
 * ringed a video slot's pause and play controls and the design's play control in the Brand's accent, which no single
 * ink makes visible on every frame of a video. Each imported preset whose package declares such a control (its node's
 * initial focusRing, which Build copies from Translate) takes the two-tone media ring in place of that exact ring, or
 * where the import stored none, on the side the package declares; a media ring 1.12.0 drew on the other side moves to
 * it (KeyboardLooksUpgrade::mediaRings()). A ring the site drew stays, and nothing else changes. A package built before
 * the importer gave those controls the ring is listed for a rebuild from its workspace
 * (KeyboardLooksUpgrade::rebuild()). Its presets are those an import installed: the ones its package ships, which
 * presets/install stores as shipped, and an import's preset brought in with presets/import.
 *
 * @internal
 */
final class ImportRings
{
    // What an import of the run is: it takes the media ring; it has it, or keeps a ring of its own; its package was
    // built before the importer gave its controls over a video the ring; its save failed.
    public const REPLACES = 'replaces';

    public const COMPLETE = 'complete';

    public const REBUILD = 'rebuild';

    public const ERROR = 'error';

    // Pre:  $manager holds the site's presets; $imports are the handles of the site's components imported from Figma
    //       (ImportCatalog::handles())
    // Post: returns {readOnly, items}. readOnly: a run that is not $dryRun while the manager cannot edit, and then items
    //       is [] and nothing is written. items: one per preset an import installed (source import, or source default
    //       of a component of $imports: its package's) of a component the site has whose variant has a control over a
    //       video, in the manager's order, each {uid, component, variant, handle, name, status, looks, errors}; a
    //       preset the site made is presets/keyboard-looks':
    //       - REBUILD when only a rebuild of its package gives such a control the ring (KeyboardLooksUpgrade::
    //         rebuild()), left as it is;
    //       - REPLACES with mediaRings()' looks when it replaces a ring or gives one where there was none, saved
    //         unless $dryRun, its shippedHash following when it was as imported (StyleLooks::save()), so importing it
    //         again still updates it;
    //       - COMPLETE when it changes none (its kept rings listed), and it is not saved;
    //       - ERROR with the messages of a save that failed
    public static function run(PresetManager $manager, bool $dryRun, array $imports): array
    {
        if (!$dryRun && !$manager->canEdit()) {
            return ['readOnly' => true, 'items' => []];
        }
        $catalog = $manager->catalog();
        $items = [];
        foreach ($manager->all() as $preset) {
            $definition = $catalog->component($preset->component)?->definition();
            $installed = $preset->source === Preset::SOURCE_IMPORT || ($preset->source === Preset::SOURCE_DEFAULT && in_array($preset->component, $imports, true));
            if (!$installed || $definition === null || !$definition->hasVariant($preset->variant)) {
                continue;
            }
            $media = self::declared($definition, $preset->variant);
            $rebuild = KeyboardLooksUpgrade::rebuild($catalog->registry(), $definition, $preset);
            if ($media === [] && !$rebuild) {
                continue;
            }
            $item = ['uid' => $preset->uid, 'component' => $preset->component, 'variant' => $preset->variant, 'handle' => $preset->handle, 'name' => $preset->name, 'status' => self::COMPLETE, 'looks' => [], 'errors' => []];
            if ($rebuild) {
                $items[] = ['status' => self::REBUILD] + $item;
                continue;
            }
            [$settings, $looks] = KeyboardLooksUpgrade::mediaRings($catalog->registry(), $definition, $preset->variant, $preset->settings);
            $item['looks'] = $looks;
            if (array_intersect(['~', '+'], array_column($looks, 0)) === []) {
                $items[] = $item;
                continue;
            }
            $errors = $dryRun ? [] : StyleLooks::save($manager, $preset, $settings['nodes'], "Give the controls over a video of the “{$preset->name}” {$preset->component} preset the media ring");
            $items[] = $errors === [] ? ['status' => self::REPLACES] + $item : ['status' => self::ERROR, 'errors' => $errors] + $item;
        }

        return ['readOnly' => false, 'items' => $items];
    }

    // Pre:  $items are run()'s, of a run that was not read-only
    // Post: returns the lines figma/keyboard-looks prints for them after the styles': each import with what it is, then
    //       under it each ring it replaces or moves to the side its package declares (~), each value of the ring it
    //       gives a control that had none (+, as presets/keyboard-looks lists a look) and each ring of its own it keeps
    //       (=), then the totals; the same lines for a dry run and the run that writes them
    public static function lines(array $items): array
    {
        $lines = [];
        foreach ($items as $item) {
            $replaced = count(array_filter($item['looks'], static fn (array $look): bool => $look[0] === '~'));
            $given = count(array_unique(array_column(array_filter($item['looks'], static fn (array $look): bool => $look[0] === '+'), 1)));
            $lines[] = "  {$item['component']}/{$item['handle']}  “{$item['name']}”  {$item['uid']}  " . match ($item['status']) {
                self::REPLACES => implode(' and ', array_filter([$replaced > 0 ? "replaces {$replaced} ring(s) with the media ring" : '', $given > 0 ? "gives {$given} control(s) the media ring" : ''])) . ':',
                self::COMPLETE => 'has the media ring',
                self::REBUILD => "left as it is: its package was built before the importer gave its controls over a video the media ring. Rebuild it from its workspace with figma/plan {$item['component']} and figma/build {$item['component']}, install what the build lists, then run this command again",
                default => 'not saved: ' . implode(' ', $item['errors']),
            };
            foreach ($item['looks'] as $look) {
                $lines[] = '    ' . match ($look[0]) {
                    '~' => "~ {$look[1]}  " . match ($look[2]) {
                        implode(' ', Registry::MEDIA_RING['outside']) => 'moves the media ring inside its box, which would cut it outside',
                        implode(' ', Registry::MEDIA_RING['inside']) => 'moves the media ring outside its box, as its import draws it',
                        default => "replaces the Brand's ring {$look[2]}",
                    },
                    '+' => "+ {$look[1]}  {$look[2]}  {$look[3]}  {$look[4]}",
                    default => "= {$look[1]}  keeps its own focus ring",
                };
            }
        }
        $count = static fn (string $status): int => count(array_filter($items, static fn (array $item): bool => $item['status'] === $status));
        $lines[] = "  {$count(self::REPLACES)} import" . ($count(self::REPLACES) === 1 ? ' takes' : 's take') . " the media ring, {$count(self::COMPLETE)} have it, {$count(self::REBUILD)} to rebuild"
            . ($count(self::ERROR) > 0 ? ", {$count(self::ERROR)} not saved" : '');

        return $lines;
    }

    // Pre:  $variant is a variant of $definition
    // Post: returns the ids of its nodes whose initial focusRing is a media ring (Registry::MEDIA_RING_NAMES)
    private static function declared(ComponentDefinition $definition, string $variant): array
    {
        return array_column(array_filter($definition->nodes($variant), static fn (array $node): bool => isset(Registry::MEDIA_RING_NAMES[$node['initial']['focusRing'] ?? ''])), 'id');
    }
}
