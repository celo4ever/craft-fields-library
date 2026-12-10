<?php

namespace celo4ever\fieldslibrary\figma\toolkit;

use craft\helpers\StringHelper;

/**
 * Names the importer derives from Figma layer and component names: node ids and prop keys (camelCase,
 * ManifestLoader::NODE_ID without dots), component handles (kebab-case, ManifestLoader::HANDLE) and the
 * Craft handles of what an import creates (snake_case under 'fl_').
 *
 * @internal
 */
final class Naming
{
    // The longest handle an import may derive: Craft's fields.handle column, and the plugin's preset component and
    // handle columns (fieldslibrary_presets), are 64 characters.
    public const HANDLE_MAX = 64;

    // The handles Craft 5.12.6 added to craft\base\Field::RESERVED_HANDLES, its query's own words: reserved on every
    // Craft 5, so a handle given on an earlier one stays valid when the site updates Craft.
    public const RESERVED_SINCE_5_12_6 = [
        'from', 'groupBy', 'having', 'indexBy', 'join', 'params', 'select', 'selectOption', 'union', 'withQueries',
    ];

    // Field handles Craft reserves on an entry: craft\base\Field::RESERVED_HANDLES, which a field's handle may not
    // take, and craft\models\EntryType::validateFieldLayout()'s reservedFieldHandles, which a layout's may not (Craft
    // 5.12.6); a content field named after a layer called "Title" or "Icon" cannot use them.
    public const RESERVED = [
        'ancestors', 'applyingDraft', 'archived', 'attributeLabel', 'attributes', 'author', 'authorId', 'authorIds',
        'authors', 'awaitingFieldValues', 'behavior', 'behaviors', 'canonical', 'canonicalId', 'canSetProperties',
        'children', 'contentTable', 'dateCreated', 'dateDeleted', 'dateLastMerged', 'dateUpdated', 'descendants',
        'draftId', 'duplicateOf', 'enabled', 'enabledForSite', 'error', 'errors', 'errorSummary', 'field',
        'fieldLayoutId', 'fieldValue', 'fieldValues', 'firstSave', 'hardDelete', 'hasMethods', 'icon', 'id',
        'isNewForSite', 'isProvisionalDraft', 'language', 'level', 'lft', 'link', 'localized',
        'mergingCanonicalChanges', 'newSiteIds', 'next', 'nextSibling', 'owner', 'ownerId', 'parent', 'parents',
        'postDate', 'prev', 'previewing', 'prevSibling', 'propagateAll', 'propagateRequired', 'propagating', 'ref',
        'relatedToAssets', 'relatedToCategories', 'relatedToEntries', 'relatedToTags', 'relatedToUsers', 'resaving',
        'revisionId', 'rgt', 'root', 'scenario', 'searchKeywords', 'searchScore', 'section', 'sectionId', 'siblings',
        'site', 'siteId', 'siteSettingsId', 'slug', 'sortOrder', 'status', 'structureId', 'tempId', 'title',
        'trashed', 'type', 'typeId', 'uid', 'updatingFromDerivative', 'uri', 'url', 'username', 'viewMode', 'where',
        ...self::RESERVED_SINCE_5_12_6,
    ];

    // Pre:  $name is a name as Figma gives it: a layer's, a set's, a page's or a file's
    // Post: returns it as quote() makes it, capped at 255 characters (the import line's name column)
    public static function line(string $name): string
    {
        return mb_substr(self::quote($name), 0, 255);
    }

    // Pre:  none
    // Post: returns $text as oneLine() makes it, its curly quotes straight: the plugin's documents quote a name as
    //       “…”, and a name must not close that quotation and go on as the document's own words
    public static function quote(string $text): string
    {
        return str_replace(['“', '”'], '"', self::oneLine($text));
    }

    // Pre:  none
    // Post: returns $text as one line: every control character (C0, DEL and C1, NEL included) and Unicode line or
    //       paragraph separator a space, so no outside text adds a line to a plan, a report or a generated file, nor a
    //       terminal control. Byte-wise, so it holds for any string
    public static function oneLine(string $text): string
    {
        return (string) preg_replace('/[\x00-\x1F\x7F]|\xC2[\x80-\x9F]|\xE2\x80[\xA8\xA9]/', ' ', $text);
    }

    // Pre:  $figmaId is the Figma id of the layer or set $name is of ('12:34', 'I5:6;7:8'), a structure node's
    //       figmaId (breakpoint => layer, its widest version's read), or null
    // Post: returns $name as camelCase ASCII words ('Service heading' → 'serviceHeading',
    //       'State=Default' → 'stateDefault', 'Título' → 'titulo'); when no letter or digit is left, 'node' followed
    //       by $figmaId's numbers ('node12x34'), the same at every import, or 'node' without one; a leading digit
    //       gets the prefix 'n'
    public static function camel(string $name, string|array|null $figmaId = null): string
    {
        $words = [];
        foreach (preg_split('/[^A-Za-z0-9]+/', self::ascii($name), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
            foreach (preg_split('/(?<=[a-z0-9])(?=[A-Z])/', $word) ?: [$word] as $part) {
                $words[] = $part;
            }
        }
        if ($words === []) {
            return 'node' . implode('x', self::idNumbers($figmaId));
        }
        $out = strtolower(array_shift($words));
        foreach ($words as $word) {
            $out .= ucfirst(strtolower($word));
        }

        return ctype_digit($out[0]) ? 'n' . $out : $out;
    }

    // Pre:  $figmaId is as camel()'s
    // Post: returns $name as kebab-case ASCII words ('Services / New website' → 'services-new-website');
    //       when nothing is left, 'component' followed by $figmaId's numbers ('component-12-34'), or 'component'
    //       without one; a leading digit gets the prefix 'c-'
    public static function kebab(string $name, string|array|null $figmaId = null): string
    {
        $words = preg_split('/[^a-z0-9]+/', strtolower(self::ascii($name)), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if ($words === []) {
            return implode('-', ['component', ...self::idNumbers($figmaId)]);
        }
        $out = implode('-', $words);

        return ctype_digit($out[0]) ? 'c-' . $out : $out;
    }

    // Pre:  $figmaName is a Figma component's name ('Kit / Feature split', 'Layout / Footer #footer')
    // Post: returns the name an import of it defaults to: the part after its last '/', as Figma groups components
    //       by their name's path, without its tag mark (TagMark: 'Feature split', 'Footer'); 'Component' when
    //       nothing is left. Its kebab() is the import's default handle
    public static function componentName(string $figmaName): string
    {
        $parts = explode('/', TagMark::strip($figmaName));
        $name = trim((string) end($parts));

        return $name === '' ? 'Component' : $name;
    }

    // Pre:  none
    // Post: returns a layer name without a trailing number ('Card 2' → 'Card', 'Item_3' → 'Item'), or the name
    //       when nothing else is left: what repeated siblings share
    public static function stem(string $name): string
    {
        $stem = trim((string) preg_replace('/[\s_-]*\d+$/', '', $name));

        return $stem === '' ? $name : $stem;
    }

    // Pre:  $key is a component property key ('Title#2047:1')
    // Post: returns the property's name as Figma shows it, without the '#<id>' suffix Figma keys it by ('Title');
    //       the key when nothing else is left
    public static function propertyLabel(string $key): string
    {
        return trim((string) preg_replace('/#[^#]*$/', '', $key)) ?: $key;
    }

    // Pre:  $handle is a component handle (kebab-case)
    // Post: returns the snake_case form Craft handles of the import take ('new-services' → 'new_services')
    public static function snake(string $handle): string
    {
        return str_replace('-', '_', $handle);
    }

    // Pre:  none
    // Post: returns $name with its last word in the English plural ('Card' → 'Cards', 'Feature box' →
    //       'Feature boxes', 'Story' → 'Stories'); a name ending in 's' gets ' list' ('Logos' → 'Logos list')
    public static function plural(string $name): string
    {
        $name = trim($name);
        if ($name === '') {
            return 'Items';
        }

        return match (true) {
            preg_match('/s$/i', $name) === 1 => $name . ' list',
            preg_match('/(x|z|ch|sh)$/i', $name) === 1 => $name . 'es',
            preg_match('/[^aeiou]y$/i', $name) === 1 => substr($name, 0, -1) . 'ies',
            default => $name . 's',
        };
    }

    // Pre:  $taken lists names already used (compared case-insensitively, as Craft compares handles)
    // Post: returns $base when it is free and not RESERVED when $reserved, else $base followed by the
    //       first free number from 2
    public static function unique(string $base, array $taken, bool $reserved = false): string
    {
        $used = array_flip(array_map('strtolower', $taken));
        $blocked = static fn (string $name): bool => isset($used[strtolower($name)]) || ($reserved && in_array(strtolower($name), array_map('strtolower', self::RESERVED), true));
        if (!$blocked($base)) {
            return $base;
        }
        for ($i = 2; ; $i++) {
            if (!$blocked($base . $i)) {
                return $base . $i;
            }
        }
    }

    // Pre:  none
    // Post: returns $name transliterated to ASCII by Craft's own tables (StringHelper::toAscii(), English rules:
    //       'Título' → 'Titulo', 'Главная' → 'Glavnaia'), which are PHP's and so the same on every platform, where
    //       iconv's are the C library's; a character those tables lack is dropped (CJK), other characters are removed
    //       by the callers
    private static function ascii(string $name): string
    {
        return StringHelper::toAscii($name, 'en');
    }

    // Pre:  $figmaId is as camel()'s
    // Post: returns the numbers of its Figma id, in order ('I5:6;7:8' → ['5', '6', '7', '8']); [] for null
    private static function idNumbers(string|array|null $figmaId): array
    {
        $id = is_array($figmaId) ? (string) (end($figmaId) ?: '') : (string) $figmaId;

        return preg_split('/\D+/', $id, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }
}
