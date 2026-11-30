<?php

namespace celo4ever\fieldslibrary\install;

use celo4ever\fieldslibrary\richtext\RichTextFields;

/**
 * Decides what a fresh install creates (docs/specs/P5-INSTALL.md §2). Pure: the caller passes what the site
 * already has. An item of the bundled ContentModel is matched by uid, then by handle:
 * - no match: create it under its bundled uid;
 * - a match: keep the site's item, and every reference to the bundled uid in the items created is
 *   rewritten to the site's uid (the same holds for the asset volume);
 * - a field matched to a field of another type is a conflict, and a plan with a conflict writes nothing.
 *
 * Sections are roles, not bundled items: the home page is present when some section owns the '__home__'
 * URI, the pages when some other section of the home's entry type gives each entry an address of its own (a
 * '{slug}' in its URI format: a site's own pages made of blocks, not a single or a section without URLs), the
 * posts channel when some section uses the 'fl_post' entry type. On the reference site every role is
 * present, so the plan creates nothing there.
 *
 * The home page's entry is published when it has no post date. Craft saves a single's entry in the
 * essentials scenario, which never sets one, so a new single stays pending and '/' answers 404 until an
 * editor saves it. A channel or a structure gets no entry from Craft, so the pages and the posts have nothing to
 * publish.
 *
 * @internal
 */
final class ContentModelPlanner
{
    public const CREATE = 'create';

    public const EXISTS = 'exists';

    public const SKIP = 'skip';

    public const CONFLICT = 'conflict';

    public const PUBLISH = 'publish';

    // A kit rich text field the site has as plain text (it had no CKEditor) while the model gives it CKEditor's type:
    // `fields-library/install/ckeditor` turns it, and its content in every environment, through a migration
    // (richtext\CkeditorUpgrade).
    public const UPGRADE = 'upgrade';

    public const HOME_URI = '__home__';

    // The sections a fresh install creates (owner answer Q4: the home page renders _page.twig with no
    // sections yet; the pages, a structure so a page nests under another (about/team), render it too, for the
    // site's About, Services or Contact; the posts channel is the source the Entries component lists).
    public const SECTIONS = [
        'home' => ['handle' => 'home', 'name' => 'Home', 'type' => 'single', 'entryType' => 'fl_engine_module', 'uriFormat' => self::HOME_URI, 'template' => '_page.twig'],
        'pages' => ['handle' => 'pages', 'name' => 'Pages', 'type' => 'structure', 'entryType' => 'fl_engine_module', 'uriFormat' => '{parent.uri}/{slug}', 'template' => '_page.twig'],
        'posts' => ['handle' => 'posts', 'name' => 'Posts', 'type' => 'channel', 'entryType' => 'fl_post', 'uriFormat' => 'posts/{slug}', 'template' => '_post.twig'],
    ];

    // Pre:  $existing maps each ContentModel kind to uid => ['handle' => string] (fields also carry 'type');
    //       $volumeUid is the uid of the site's volume with the model's volume handle (null: it will be
    //       created under the bundled uid)
    // Post: returns ['steps' => list in ContentModel::order() of ['kind', 'uid' (bundled), 'handle',
    //       'action' (CREATE|EXISTS|UPGRADE|CONFLICT), 'targetUid', 'reason' (?string), 'config' (the item to
    //       write for CREATE, references rewritten; null otherwise)], 'uidMap' => bundled uid => site uid
    //       for every rewritten reference, 'conflicts' => list of messages]
    public static function plan(ContentModel $model, array $existing, ?string $volumeUid): array
    {
        $uidMap = [];
        if ($volumeUid !== null && $volumeUid !== $model->volume['uid']) {
            $uidMap[$model->volume['uid']] = $volumeUid;
        }

        $steps = [];
        $conflicts = [];
        foreach ($model->order() as [$kind, $uid]) {
            $item = $model->item($kind, $uid);
            if ($item === null) {
                continue;
            }
            $handle = $item['handle'];
            $site = $existing[$kind] ?? [];
            $match = isset($site[$uid]) ? $uid : self::uidByHandle($site, $handle);
            $step = ['kind' => $kind, 'uid' => $uid, 'handle' => $handle, 'action' => self::CREATE, 'targetUid' => $uid, 'reason' => null, 'config' => null];

            if ($match !== null) {
                $step['targetUid'] = $match;
                $step['action'] = self::EXISTS;
                $step['reason'] = $match === $uid ? 'same uid' : "the site's '{$site[$match]['handle']}' ({$match})";
                $siteType = $site[$match]['type'] ?? null;
                if ($kind === ContentModel::FIELDS && $item['type'] === RichTextFields::CKEDITOR_FIELD && RichTextFields::isPlain($handle, $siteType)) {
                    $step['action'] = self::UPGRADE;
                    $step['reason'] = 'plain text, from a site without CKEditor: `php craft fields-library/install/ckeditor` gives it CKEditor, its content kept';
                } elseif ($kind === ContentModel::FIELDS && $siteType !== null && $siteType !== $item['type']) {
                    $step['action'] = self::CONFLICT;
                    $step['reason'] = "the site's field '{$site[$match]['handle']}' is a {$siteType}, the model needs a {$item['type']}";
                    $conflicts[] = "{$kind} {$handle}: {$step['reason']}";
                }
                if ($match !== $uid) {
                    $uidMap[$uid] = $match;
                }
            }
            $steps[] = $step;
        }

        foreach ($steps as $i => $step) {
            if ($step['action'] === self::CREATE) {
                $steps[$i]['config'] = self::remap($model->item($step['kind'], $step['uid']), $uidMap);
            }
        }

        return ['steps' => $steps, 'uidMap' => $uidMap, 'conflicts' => $conflicts];
    }

    // Pre:  $sections lists the site's sections as ['handle' => string, 'entryTypes' => list of entry type
    //       handles, 'uriFormats' => list of the URI formats of its site settings]
    // Post: returns one step per SECTIONS role, in SECTIONS order: ['role', 'action' (CREATE|EXISTS|SKIP),
    //       'reason' (?string), 'holder' (the handle of the section that holds the role once the step is
    //       done; null for SKIP), 'section' (the SECTIONS definition)]; EXISTS names the section that holds
    //       the role, SKIP a role whose handle another section already uses
    public static function planSections(array $sections): array
    {
        $steps = [];
        foreach (self::SECTIONS as $role => $definition) {
            $holder = null;
            foreach ($sections as $section) {
                $home = in_array(self::HOME_URI, $section['uriFormats'] ?? [], true);
                $holds = match ($role) {
                    'home' => $home,
                    'pages' => !$home && in_array($definition['entryType'], $section['entryTypes'] ?? [], true) && self::hasSlug($section['uriFormats'] ?? []),
                    default => in_array($definition['entryType'], $section['entryTypes'] ?? [], true),
                };
                if ($holds) {
                    $holder = $section['handle'];
                    break;
                }
            }
            $taken = in_array($definition['handle'], array_column($sections, 'handle'), true);

            $steps[] = match (true) {
                $holder !== null => ['role' => $role, 'action' => self::EXISTS, 'reason' => "section '{$holder}'", 'holder' => $holder, 'section' => $definition],
                $taken => ['role' => $role, 'action' => self::SKIP, 'reason' => "the handle '{$definition['handle']}' is taken by another section", 'holder' => null, 'section' => $definition],
                default => ['role' => $role, 'action' => self::CREATE, 'reason' => null, 'holder' => $definition['handle'], 'section' => $definition],
            };
        }

        return $steps;
    }

    // Pre:  $entry is the home section's single entry as ['id' => int, 'type' => entry type handle,
    //       'enabled' => bool, 'hasPostDate' => bool], or null when the section is still to be created (a
    //       dry run: Craft creates its entry when the section is saved)
    // Post: returns ['action' => PUBLISH|EXISTS|SKIP, 'reason' => string]: PUBLISH for a section still to be
    //       created and for an enabled entry of the home role's entry type with no post date; EXISTS when that
    //       entry has a post date; SKIP for a disabled entry or one of another entry type (the site's own home
    //       page)
    public static function planHomeEntry(?array $entry): array
    {
        $type = self::SECTIONS['home']['entryType'];

        return match (true) {
            $entry === null => ['action' => self::PUBLISH, 'reason' => 'set once the section exists, if Craft gives its entry none'],
            $entry['type'] !== $type => ['action' => self::SKIP, 'reason' => "entry #{$entry['id']} is a '{$entry['type']}', not a '{$type}' page"],
            !$entry['enabled'] => ['action' => self::SKIP, 'reason' => "entry #{$entry['id']} is disabled"],
            $entry['hasPostDate'] => ['action' => self::EXISTS, 'reason' => "entry #{$entry['id']} has a post date"],
            default => ['action' => self::PUBLISH, 'reason' => "entry #{$entry['id']} has no post date"],
        };
    }

    // Pre:  $uidMap maps bundled uids to site uids
    // Post: returns $value with every occurrence of a mapped uid inside a string (a reference such as
    //       'volume:<uid>' or a fieldUid) replaced by its site uid; keys and other values unchanged
    public static function remap(mixed $value, array $uidMap): mixed
    {
        if ($uidMap === []) {
            return $value;
        }
        if (is_string($value)) {
            return strtr($value, $uidMap);
        }
        if (is_array($value)) {
            return array_map(static fn (mixed $v): mixed => self::remap($v, $uidMap), $value);
        }

        return $value;
    }

    // Pre:  $uriFormats are a section's URI formats
    // Post: returns true when one names the slug, as Craft tests a format (ElementHelper::doesUriFormatHaveSlugTag)
    private static function hasSlug(array $uriFormats): bool
    {
        foreach ($uriFormats as $format) {
            if (preg_match('/\bslug\b/', (string) $format) === 1) {
                return true;
            }
        }

        return false;
    }

    // Pre:  $items maps uid => ['handle' => string, ...]
    // Post: returns the uid of the item with $handle, or null
    private static function uidByHandle(array $items, string $handle): ?string
    {
        foreach ($items as $uid => $item) {
            if (($item['handle'] ?? null) === $handle) {
                return (string) $uid;
            }
        }

        return null;
    }
}
