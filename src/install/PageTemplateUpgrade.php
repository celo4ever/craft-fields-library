<?php

namespace celo4ever\fieldslibrary\install;

use Craft;
use craft\fieldlayoutelements\CustomField;
use craft\fieldlayoutelements\entries\EntryTitleField;
use craft\services\ProjectConfig;
use celo4ever\fieldslibrary\fields\TemplateField;

/**
 * The page's Template field on an installed site (docs/specs/PAGE-TEMPLATES.md §4.6, plugin schema 2.27.0): the kit's
 * field `fl_page_template`, and its place in the page entry type's layout, after the title in its first tab. The plugin's
 * first change to a site's content model, written through Project Config like the install bundle, which carries both.
 *
 * @internal
 */
final class PageTemplateUpgrade
{
    public const PAGE_ENTRY_TYPE = 'fl_engine_module';

    // Pre:  $entryType is an entry type's Project Config item
    // Post: returns it with the Template field's element in its first layout's first tab, right after the title (first
    //       when it has none); null when the layout already holds the field, or the entry type has no layout
    public static function withField(array $entryType): ?array
    {
        $layouts = is_array($entryType['fieldLayouts'] ?? null) ? $entryType['fieldLayouts'] : [];
        $layoutUid = array_key_first($layouts);
        if ($layoutUid === null || !is_array($layouts[$layoutUid]['tabs'][0]['elements'] ?? null)) {
            return null;
        }
        $elements = $layouts[$layoutUid]['tabs'][0]['elements'];
        foreach ($layouts[$layoutUid]['tabs'] as $tab) {
            foreach (is_array($tab['elements'] ?? null) ? $tab['elements'] : [] as $element) {
                if (($element['fieldUid'] ?? null) === TemplateField::UID) {
                    return null;
                }
            }
        }
        $at = 0;
        foreach ($elements as $i => $element) {
            if (($element['type'] ?? null) === EntryTitleField::class) {
                $at = $i + 1;
            }
        }
        array_splice($elements, $at, 0, [self::element()]);
        $entryType['fieldLayouts'][$layoutUid]['tabs'][0]['elements'] = $elements;

        return $entryType;
    }

    // Pre:  none
    // Post: returns the Template field's layout element item
    public static function element(): array
    {
        return [
            'dateAdded' => null,
            'editCondition' => null,
            'elementCondition' => null,
            'elementEditCondition' => null,
            'fieldUid' => TemplateField::UID,
            'handle' => null,
            'instructions' => null,
            'label' => null,
            'oldFieldUid' => null,
            'required' => false,
            'tip' => null,
            'type' => CustomField::class,
            'uid' => TemplateField::ELEMENT_UID,
            'userCondition' => null,
            'warning' => null,
            'width' => 100,
        ];
    }

    // Pre:  Craft is bootstrapped and Project Config is writable; $log takes one line per step
    // Post: the field exists in Project Config (created when missing) and the page entry type's layout holds it; a site
    //       without the page entry type keeps its content model and is told so; returns whether anything was written
    public static function run(\Closure $log): bool
    {
        $projectConfig = Craft::$app->getProjectConfig();
        $entryTypes = (array) $projectConfig->get(ProjectConfig::PATH_ENTRY_TYPES);
        $pageUid = null;
        foreach ($entryTypes as $uid => $entryType) {
            if (is_array($entryType) && ($entryType['handle'] ?? null) === self::PAGE_ENTRY_TYPE) {
                $pageUid = (string) $uid;
            }
        }
        if ($pageUid === null) {
            $log('No page entry type (' . self::PAGE_ENTRY_TYPE . ') here: the Template field is left out.');

            return false;
        }
        $fieldPath = ProjectConfig::PATH_FIELDS . '.' . TemplateField::UID;
        $written = false;
        if ($projectConfig->get($fieldPath) === null) {
            $projectConfig->set($fieldPath, TemplateField::configItem(), 'Fields Library: the page Template field');
            $log('The Template field (' . TemplateField::HANDLE . ') created.');
            $written = true;
        }
        $updated = self::withField($entryTypes[$pageUid]);
        if ($updated === null) {
            $log('The page entry type already holds the Template field.');

            return $written;
        }
        $projectConfig->set(ProjectConfig::PATH_ENTRY_TYPES . ".{$pageUid}", $updated, 'Fields Library: the Template field on the page entry type');
        $log('The Template field placed after the title, in the page entry type\'s first tab.');

        return true;
    }
}
