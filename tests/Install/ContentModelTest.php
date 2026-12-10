<?php

use celo4ever\fieldslibrary\install\ContentModel;
use celo4ever\fieldslibrary\packages\PackageModel;
use celo4ever\fieldslibrary\social\Networks;

// The bundled content model (docs/specs/P5-INSTALL.md §2): consistent, ordered, free of the D14 leftovers, and
// complete for what the component manifests read.

// Element attributes a manifest source may read instead of a field (P3-CONTRACTS §3.3); site.name is the element's site's
// name, which the nav's home link shows without a logo or a company name.
const FL_IN_ATTRIBUTES = ['title', 'url', 'postDate', 'section.name', 'type.handle', 'site.name'];

// Pre:  none
// Post: returns the bundled model, loaded once
function fl_in_model(): ContentModel
{
    static $model = null;

    return $model ??= ContentModel::load();
}

// Pre:  none
// Post: returns schemas/manifests.json's components
function fl_in_manifests(): array
{
    static $components = null;

    return $components ??= json_decode((string) file_get_contents(dirname(__DIR__, 2) . '/schemas/manifests.json'), true)['components'];
}

// Pre:  $kind/$uid name an item of $model with a layout
// Post: returns the uid of the field its layout holds under $handle (override or field handle), or null
function fl_in_layout_field(ContentModel $model, string $kind, string $uid, string $handle): ?string
{
    foreach ($model->layoutFields($kind, $uid) as $field) {
        if ($field['handle'] === $handle) {
            return $field['fieldUid'];
        }
    }

    return null;
}

// Pre:  $owners lists [kind, uid] layout owners; $path is a dotted manifest source below them
// Post: returns whether $path resolves in at least one owner: each segment a layout field, descending
//       through ContentBlocks; an element attribute is accepted as a whole path
function fl_in_resolves(ContentModel $model, array $owners, string $path): bool
{
    if (in_array($path, FL_IN_ATTRIBUTES, true)) {
        return true;
    }
    foreach ($owners as [$kind, $uid]) {
        $segments = explode('.', $path);
        $ok = true;
        while ($segments !== []) {
            $fieldUid = fl_in_layout_field($model, $kind, $uid, array_shift($segments));
            if ($fieldUid === null) {
                $ok = false;
                break;
            }
            [$kind, $uid] = [ContentModel::FIELDS, $fieldUid];
        }
        if ($ok) {
            return true;
        }
    }

    return false;
}

describe('the bundled content model', function () {
    it('holds the v2 fields, entry types and global sets and the global volume', function () {
        $model = fl_in_model();

        // 62 fields: fl_heading_tag joined in P12; the Header's v1 «Link with icon» and fl_arrows, and the
        // background's fl_color, left in 2.6.0; the Form module's fl_form, fl_form_content and fl_form_dropdown
        // joined on 2026-10-30, with its entry type fl_form_module; the Tabs module's fl_tabs and fl_tabs_dropdown
        // on 2026-11-03, with its entry types fl_tab and fl_tabs_module; a video slot's fl_video_mode and
        // fl_video_captions on 2026-11-11, and its link, fl_video_link, the same day; the inline text, fl_inline_text,
        // for text marks the same day; a Section's anchor, fl_anchor, on 2026-11-13; a social link's network,
        // fl_social_network, on 2026-11-16; the Pricing module's fl_pricing_dropdown, fl_pricing_plans and
        // fl_pricing_features on 2026-11-19, with its entry types fl_pricing_module, fl_pricing_plan and
        // fl_pricing_feature; the Timeline module's fl_timeline_dropdown and fl_timeline_events on 2026-11-26, with its
        // entry types fl_timeline_module and fl_timeline_event; the Countdown module's fl_countdown_dropdown and the kit's date
        // field fl_date_time on 2026-11-26, with its entry type fl_countdown_module; the Table of contents' fl_toc_dropdown
        // the same day, with its entry type fl_toc_module; the site-wide popups' global set fl_popups (docs/specs/POPUPS.md), with
        // no field of its own, the same day; the kit's animation field fl_animation (docs/specs/ANIMATIONS.md), the same day;
        // and the page's Template field fl_page_template (docs/specs/PAGE-TEMPLATES.md §4.6) on 2026-11-29.
        expect(count($model->items(ContentModel::FIELDS)))->toBe(74)
            ->and(count($model->items(ContentModel::ENTRY_TYPES)))->toBe(32)
            ->and(array_column($model->items(ContentModel::GLOBAL_SETS), 'handle'))->toEqualCanonicalizing(['fl_global_nav', 'fl_footer', 'fl_company', 'fl_popups'])
            ->and($model->volume['handle'])->toBe('global')
            ->and($model->volume['fs'])->toBe('localAssets');
    });

    it('ships the inline text and the rich text with the «Styles» menu, the text marks\' (TEXT-MARKS.md)', function () {
        $fields = array_column(fl_in_model()->items(ContentModel::FIELDS), null, 'handle');

        expect($fields['fl_inline_text']['type'])->toBe('craft\\ckeditor\\Field')
            ->and($fields['fl_inline_text']['settings']['toolbar'])->toBe(['bold', 'italic', '|', 'link', '|', 'style', '|', 'undo', 'redo'])
            ->and($fields['fl_inline_text']['settings']['headingLevels'])->toBeFalse()
            ->and($fields['fl_simple_rich_text']['settings']['toolbar'])->toContain('style');
    });

    it('makes the library headings\' title and subtitle inline texts, whose words an editor marks', function () {
        $model = fl_in_model();
        $uids = array_column(array_map(static fn (string $uid, array $field): array => ['uid' => $uid] + $field, array_keys($model->items(ContentModel::FIELDS)), $model->items(ContentModel::FIELDS)), 'uid', 'handle');
        $holds = static fn (string $block): array => array_column($model->layoutFields(ContentModel::FIELDS, $uids[$block]), 'fieldUid');

        expect($holds('fl_title_field'))->toBe([$uids['fl_inline_text']])
            ->and($holds('fl_subtitle_field'))->toBe([$uids['fl_inline_text']]);
    });

    it('ships every kit field, so no package names a field a new site lacks', function () {
        $handles = array_column(fl_in_model()->items(ContentModel::FIELDS), 'handle');

        expect(array_values(array_diff(array_values(PackageModel::KIT), $handles)))->toBe([]);
    });

    it('orders every item once, after everything it needs', function () {
        $model = fl_in_model();
        $order = array_map(static fn (array $step): string => implode(':', $step), $model->order());
        $position = array_flip($order);

        expect(count($order))->toBe(74 + 32 + 4)
            ->and(count($position))->toBe(count($order));
        foreach ($model->dependencies() as $key => $needs) {
            foreach ($needs as $need) {
                expect($position[$need])->toBeLessThan($position[$key], "{$need} before {$key}");
            }
        }
    });

    it('leaves out the v1 leftovers the reference site deletes (P5-INVENTORY D14)', function () {
        $model = fl_in_model();
        $fieldHandles = array_column($model->items(ContentModel::FIELDS), 'handle');
        $typeHandles = array_column($model->items(ContentModel::ENTRY_TYPES), 'handle');

        foreach (['fl_brands_versions', 'fl_date', 'fl_footer_versions', 'fl_footer_privacy_style', 'fl_nav_alignment', 'fl_email', 'fl_file', 'fl_icon', 'fl_link_field', 'fl_link_style', 'fl_simpleLabelIndexable', 'fl_simple_rich_text_indexable', 'fl_video'] as $handle) {
            expect($fieldHandles)->not->toContain($handle);
        }
        foreach (['fl_brands_one_column', 'fl_brands_two_column', 'fl_brands_three_column', 'fl_feature_1', 'home'] as $handle) {
            expect($typeHandles)->not->toContain($handle);
        }
        $footer = $model->uidOf(ContentModel::GLOBAL_SETS, 'fl_footer');
        expect(array_column($model->layoutFields(ContentModel::GLOBAL_SETS, $footer), 'handle'))->toBe(['fl_footer_dropdown', 'description', 'image', 'formTitle', 'formText', 'fl_form', 'fl_footer_columns', 'fl_privacy_links']);
    });

    it("holds only field types a fresh install can create, never another plugin's, and no empty tab", function () {
        $model = fl_in_model();

        foreach ($model->items(ContentModel::FIELDS) as $field) {
            $ours = str_starts_with($field['type'], 'craft\\') || str_starts_with($field['type'], 'celo4ever\\fieldslibrary\\');
            expect($ours)->toBeTrue("{$field['handle']} is a {$field['type']}");
        }
        foreach ([ContentModel::ENTRY_TYPES, ContentModel::GLOBAL_SETS] as $kind) {
            foreach ($model->items($kind) as $item) {
                foreach ($item['fieldLayouts'] ?? [] as $layout) {
                    foreach ($layout['tabs'] ?? [] as $tab) {
                        expect($tab['elements'] ?? [])->not->toBeEmpty("{$item['handle']} has an empty tab {$tab['name']}");
                    }
                }
            }
        }
    });

    it('gives a page a title of its own', function () {
        $model = fl_in_model();
        $page = $model->items(ContentModel::ENTRY_TYPES)[$model->uidOf(ContentModel::ENTRY_TYPES, 'fl_engine_module')];

        expect($page['hasTitleField'])->toBeTrue()
            ->and(array_column($page['fieldLayouts'][array_key_first($page['fieldLayouts'])]['tabs'][0]['elements'], 'type')[0])->toBe('craft\\fieldlayoutelements\\entries\\EntryTitleField');
    });

    it('gives a post its body, the kit\'s rich text, after its category', function () {
        $model = fl_in_model();
        $post = $model->items(ContentModel::ENTRY_TYPES)[$model->uidOf(ContentModel::ENTRY_TYPES, 'fl_post')];
        $fields = array_filter($post['fieldLayouts'][array_key_first($post['fieldLayouts'])]['tabs'][0]['elements'], static fn (array $e): bool => isset($e['fieldUid']));
        $handles = array_map(static fn (array $e): string => $model->items(ContentModel::FIELDS)[$e['fieldUid']]['handle'], $fields);

        expect(array_values($handles))->toBe(['fl_image', 'fl_excerpt', 'fl_category', 'fl_simple_rich_text'])
            ->and(end($fields)['label'])->toBe('Body');
    });

    it('gives a social link its network first, the plugin\'s networks as its options, and the icon as its own for Other', function () {
        $model = fl_in_model();
        $type = $model->items(ContentModel::ENTRY_TYPES)[$model->uidOf(ContentModel::ENTRY_TYPES, 'fl_social_media')];
        $elements = array_values(array_filter($type['fieldLayouts'][array_key_first($type['fieldLayouts'])]['tabs'][0]['elements'], static fn (array $e): bool => isset($e['fieldUid'])));
        $network = $model->items(ContentModel::FIELDS)[$elements[0]['fieldUid']];
        $options = array_map(static fn (array $option): array => ['label' => $option['label'], 'value' => $option['value']], ContentModel::unpack($network['settings']['options']));

        expect($network['handle'])->toBe('fl_social_network')
            ->and($network['type'])->toBe('craft\\fields\\Dropdown')
            ->and($options)->toBe(Networks::options())
            ->and(end($elements)['label'])->toBe('Own icon');
    });

    it('names the library\'s global sets «Library · …», each with a note first on how the site chooses what it shows', function () {
        $model = fl_in_model();
        $sets = array_column($model->items(ContentModel::GLOBAL_SETS), null, 'handle');
        $note = static fn (array $set): array => $set['fieldLayouts'][array_key_first($set['fieldLayouts'])]['tabs'][0]['elements'][0];

        expect(array_map(static fn (array $set): string => $set['name'], $sets))->toBe(['fl_company' => 'Library · Company', 'fl_footer' => 'Library · Footer', 'fl_global_nav' => 'Library · Header', 'fl_popups' => 'Library · Popups'])
            ->and(array_map(static fn (array $set): string => $note($set)['type'], $sets))->toBe(array_fill_keys(array_keys($sets), 'craft\\fieldlayoutelements\\Tip'))
            ->and($note($sets['fl_global_nav'])['tip'])->toContain('the header chosen in Fields Library › Settings')
            ->and($note($sets['fl_footer'])['tip'])->toContain('the footer chosen in Fields Library › Settings')
            ->and($note($sets['fl_popups'])['tip'])->toContain('while Fields Library › Settings shows site-wide popups');
    });

    it('points every asset field at the bundled volume', function () {
        $model = fl_in_model();
        $assets = array_filter($model->items(ContentModel::FIELDS), static fn (array $f): bool => $f['type'] === 'craft\\fields\\Assets');

        expect(array_column($assets, 'handle'))->toEqualCanonicalizing(['fl_image', 'fl_image_multiple', 'fl_image_video', 'fl_video_captions']);
        foreach ($assets as $field) {
            expect($field['settings']['sources'])->toBe(['volume:' . $model->volume['uid']])
                ->and($field['settings']['defaultUploadLocationSource'])->toBe('volume:' . $model->volume['uid']);
        }
    });

    it('has the entry type, preset field and global of every component manifest', function () {
        $model = fl_in_model();
        $engine = $model->uidOf(ContentModel::FIELDS, 'fl_modules_engine');
        $sections = $model->uidOf(ContentModel::FIELDS, 'fl_sections_engine');
        $moduleTypes = [];

        foreach (fl_in_manifests() as $handle => $component) {
            $craft = $component['craft'];
            if ($craft['entryType'] !== null) {
                $type = $model->uidOf(ContentModel::ENTRY_TYPES, $craft['entryType']);
                expect($type)->not->toBeNull($craft['entryType']);
                $engineField = $craft['engine'] === 'sections' ? $sections : $engine;
                expect($model->matrixEntryTypes($engineField))->toContain($type);
                $moduleTypes[] = $type;
                $presetField = fl_in_layout_field($model, ContentModel::ENTRY_TYPES, $type, $craft['presetField']);
                expect($presetField)->not->toBeNull("{$handle}: {$craft['presetField']}")
                    ->and($model->item(ContentModel::FIELDS, $presetField)['settings']['component'])->toBe($handle);
            }
            if ($craft['global'] !== null) {
                [$set, $field] = explode('.', $craft['global']);
                $presetField = fl_in_layout_field($model, ContentModel::GLOBAL_SETS, $model->uidOf(ContentModel::GLOBAL_SETS, $set), $field);
                expect($presetField)->not->toBeNull($craft['global'])
                    ->and($model->item(ContentModel::FIELDS, $presetField)['settings']['component'])->toBe($handle);
            }
        }

        $testimonials = $model->uidOf(ContentModel::ENTRY_TYPES, 'fl_testimonials_module');
        $card = fl_in_layout_field($model, ContentModel::ENTRY_TYPES, $testimonials, 'fl_testimonials_card');
        expect($model->item(ContentModel::FIELDS, $card)['settings']['component'])->toBe('testimonials-card')
            ->and(array_values(array_diff($model->matrixEntryTypes($engine), $moduleTypes)))->toBe([]);
    });

    it('resolves every prop source of every component manifest', function () {
        $model = fl_in_model();
        $type = static fn (string $handle): array => [ContentModel::ENTRY_TYPES, $model->uidOf(ContentModel::ENTRY_TYPES, $handle)];

        foreach (fl_in_manifests() as $handle => $component) {
            $props = $component['props'];
            $owners = $component['craft']['entryType'] !== null ? [$type($component['craft']['entryType'])] : [];
            $itemOwners = [];
            foreach ($props as $key => $prop) {
                $source = $prop['source'];
                // The 'sections' resolver lists the page's Sections (a Table of contents): its items are Section blocks.
                if (($prop['resolver'] ?? null) === 'sections') {
                    $itemOwners[$key] = [$type('fl_section_module')];
                }
                if ($source === null) {
                    continue;
                }
                $local = $owners;
                if (str_starts_with($source, '@global:')) {
                    [$set, $source] = explode('.', substr($source, 8), 2);
                    $local = [[ContentModel::GLOBAL_SETS, $model->uidOf(ContentModel::GLOBAL_SETS, $set)]];
                }
                $parent = str_contains($key, '.') ? substr($key, 0, strrpos($key, '.')) : null;
                if ($parent !== null && isset($itemOwners[$parent])) {
                    $local = $itemOwners[$parent];
                } elseif ($parent === 'items' && $handle === 'testimonials-card') {
                    $local = [$type('fl_testimonial')];
                } elseif ($handle === 'rich-text-style') {
                    // A site template renders it from an entry: the starter's post.
                    $local = [$type('fl_post')];
                }

                expect(fl_in_resolves($model, $local, $source))->toBeTrue("{$handle}.{$key}: {$source}");

                if (in_array($prop['type'], ['blocks', 'entries'], true)) {
                    $owner = $local[0];
                    $fieldUid = null;
                    foreach (explode('.', $source) as $segment) {
                        $fieldUid = fl_in_layout_field($model, $owner[0], $owner[1], $segment);
                        $owner = [ContentModel::FIELDS, $fieldUid];
                    }
                    $itemOwners[$key] = $prop['type'] === 'entries'
                        ? [$type('fl_post')]
                        : array_map(static fn (string $uid): array => [ContentModel::ENTRY_TYPES, $uid], $model->matrixEntryTypes($fieldUid));
                }
            }
        }
    });
});

describe('ContentModel::fromArray', function () {
    $volume = ['uid' => '11111111-1111-4111-8111-111111111111', 'handle' => 'global', 'name' => 'Global', 'fs' => 'localAssets'];
    $text = static fn (string $handle): array => ['handle' => $handle, 'type' => 'craft\\fields\\PlainText', 'settings' => []];
    $matrix = static fn (string $handle, array $types): array => ['handle' => $handle, 'type' => 'craft\\fields\\Matrix', 'settings' => ['entryTypes' => array_map(static fn (string $uid): array => ['__assoc__' => [['uid', $uid]]], $types)]];
    $type = static fn (string $handle, array $fieldUids): array => ['handle' => $handle, 'fieldLayouts' => ['aaaaaaaa-0000-4000-8000-000000000000' => ['tabs' => [['elements' => array_map(static fn (string $uid): array => ['type' => 'craft\\fieldlayoutelements\\CustomField', 'fieldUid' => $uid], $fieldUids)]]]]];
    $f1 = '22222222-2222-4222-8222-222222222222';
    $f2 = '33333333-3333-4333-8333-333333333333';
    $e1 = '44444444-4444-4444-8444-444444444444';

    it('orders a Matrix after its entry types and an entry type after its fields', function () use ($volume, $text, $matrix, $type, $f1, $f2, $e1) {
        $model = ContentModel::fromArray(['volume' => $volume, 'fields' => [$f2 => $matrix('m', [$e1]), $f1 => $text('t')], 'entryTypes' => [$e1 => $type('e', [$f1])], 'globalSets' => []]);

        expect($model->order())->toBe([[ContentModel::FIELDS, $f1], [ContentModel::ENTRY_TYPES, $e1], [ContentModel::FIELDS, $f2]]);
    });

    it('rejects a reference outside the model', function () use ($volume, $type, $f1, $e1) {
        ContentModel::fromArray(['volume' => $volume, 'fields' => [], 'entryTypes' => [$e1 => $type('e', [$f1])], 'globalSets' => []]);
    })->throws(InvalidArgumentException::class, 'which is not in the content model');

    it('rejects a cycle', function () use ($volume, $matrix, $type, $f2, $e1) {
        ContentModel::fromArray(['volume' => $volume, 'fields' => [$f2 => $matrix('m', [$e1])], 'entryTypes' => [$e1 => $type('e', [$f2])], 'globalSets' => []]);
    })->throws(InvalidArgumentException::class, 'cycle');

    it('rejects a duplicate handle and a key that is not a uid', function () use ($volume, $text, $f1, $f2) {
        expect(fn () => ContentModel::fromArray(['volume' => $volume, 'fields' => [$f1 => $text('t'), $f2 => $text('t')]]))->toThrow(InvalidArgumentException::class, 'twice')
            ->and(fn () => ContentModel::fromArray(['volume' => $volume, 'fields' => ['nope' => $text('t')]]))->toThrow(InvalidArgumentException::class, 'uid key')
            ->and(fn () => ContentModel::fromArray(['fields' => []]))->toThrow(InvalidArgumentException::class, 'volume');
    });

    it('unpacks Project Config packed arrays recursively', function () {
        expect(ContentModel::unpack(['a' => ['__assoc__' => [['x', ['__assoc__' => [['y', 1]]]], ['z', 2]]], 'b' => 3]))
            ->toBe(['a' => ['x' => ['y' => 1], 'z' => 2], 'b' => 3]);
    });
});

// What a content editor reads in the bundled model (the guide's For content editors page): a label shown for every value
// once, every block's preset field read as «Preset», and none of the build's words.
it('labels what a content editor reads plainly: once, «Preset» for a block\'s preset, no word of the build', function () {
    $model = fl_in_model();
    foreach (ContentModel::KINDS as $kind) {
        foreach ($model->items($kind) as $uid => $item) {
            $elements = $model->layoutFields($kind, (string) $uid);
            foreach ($elements as $element) {
                $field = $model->item(ContentModel::FIELDS, $element['fieldUid']) ?? [];
                $label = $element['label'] ?? $field['name'] ?? '';
                $where = "{$item['handle']} › {$element['handle']}: {$label}";
                if ($label === '__blank__') {
                    continue;
                }
                expect(preg_match('/\b(engine|module|block|simple)\b|\?/i', $label))->toBe(0, $where);
                if (str_ends_with((string) ($field['type'] ?? ''), '\\PresetField')) {
                    expect($label)->toMatch('/^(Preset|Card preset)$/', $where);
                }
            }
            if ($kind === ContentModel::FIELDS && count($elements) === 1) {
                expect($elements[0]['label'])->toBe('__blank__', "{$item['handle']} wraps one field, which the block already names");
            }
        }
    }
});

it('names each block type after its component, and no entry type after the build', function () {
    $model = fl_in_model();
    foreach ($model->items(ContentModel::ENTRY_TYPES) as $type) {
        expect(preg_match('/\b(engine|module)\b/i', $type['name']))->toBe(0, $type['handle']);
    }
    foreach (fl_in_manifests() as $component) {
        $handle = $component['craft']['entryType'] ?? null;
        if ($handle !== null && ($uid = $model->uidOf(ContentModel::ENTRY_TYPES, $handle)) !== null) {
            expect($model->item(ContentModel::ENTRY_TYPES, $uid)['name'])->toBe($component['name'], $handle);
        }
    }
});

// Pre:  $fields is ContentModel::editorFields()'s result
// Post: returns each field as [label, tab, type's short name] with its group's fields or list's items, nothing else
function fl_in_editor_shape(array $fields): array
{
    return array_map(static fn (array $field): array => array_filter([
        $field['label'],
        $field['tab'],
        substr((string) strrchr($field['type'], '\\'), 1),
        isset($field['fields']) ? fl_in_editor_shape($field['fields']) : null,
        isset($field['items']) ? array_map(static fn (array $item): array => [$item['name'], fl_in_editor_shape($item['fields'])], $field['items']) : null,
    ], static fn (mixed $value): bool => $value !== null), $fields);
}

it('gives a block\'s fields as an editor sees them: their labels and tabs, a group\'s fields and a list\'s items', function () {
    $model = fl_in_model();
    $tabs = $model->editorFields(ContentModel::ENTRY_TYPES, (string) $model->uidOf(ContentModel::ENTRY_TYPES, 'fl_tabs_module'));
    $list = $tabs[2]['items'][0]['fields'];

    expect(fl_in_editor_shape([$tabs[0], $tabs[2], $tabs[3]]))->toBe([
        ['Preset', 'Content', 'PresetField'],
        ['Tabs', 'Content', 'Matrix', 4 => [['Tab', [
            ['Tab label', 'Content', 'PlainText'],
            ['Title', 'Content', 'PlainText'],
            ['Text', 'Content', 'Field'],
            ['Image', 'Content', 'Assets'],
            ['Animation', 'Content', 'AnimationField'],
            ['Button', 'Content', 'Link'],
        ]]]],
        ['Title tag', 'Content', 'Dropdown'],
    ])
        ->and($tabs[2]['items'][0]['handle'])->toBe('fl_tab')
        ->and($list[0]['required'])->toBeTrue()
        ->and($list[1]['required'])->toBeFalse()
        ->and($tabs[2]['instructions'])->toBe('One entry per tab, in the order they show.')
        ->and($tabs[1]['label'])->toBeNull()
        ->and($tabs[1]['tab'])->toBe('Content')
        ->and(array_column($tabs[1]['fields'], 'label'))->toBe(['Chip', 'Title', 'Subtitle', 'Description']);
});

it('lays every library block out by one rule: Content opens with its preset and ends with its title tag, Media holds its images and its animation', function () {
    $model = fl_in_model();
    $manifests = json_decode((string) file_get_contents(dirname(__DIR__, 2) . '/schemas/manifests.json'), true, flags: JSON_THROW_ON_ERROR)['components'];
    foreach ($manifests as $handle => $manifest) {
        $entryType = $manifest['craft']['entryType'] ?? null;
        $uid = $entryType === null ? null : $model->uidOf(ContentModel::ENTRY_TYPES, $entryType);
        if ($uid === null || ($manifest['craft']['engine'] ?? null) !== 'modules') {
            continue;
        }
        $fields = $model->editorFields(ContentModel::ENTRY_TYPES, (string) $uid);
        $content = array_values(array_filter($fields, static fn (array $field): bool => $field['tab'] === 'Content'));
        $types = array_map(static fn (array $field): string => substr((string) strrchr($field['type'], '\\'), 1), $content);

        expect(array_values(array_unique(array_column($fields, 'tab'))))->toBe(array_values(array_intersect(['Content', 'Switch', 'Media'], array_column($fields, 'tab'))), $handle)
            ->and($types[0] ?? null)->toBe('PresetField', $handle)
            ->and(end($content)['label'] ?? null)->toBe('Title tag', $handle);
        foreach (array_filter($fields, static fn (array $field): bool => $field['tab'] === 'Media') as $field) {
            expect(in_array(substr((string) strrchr($field['type'], '\\'), 1), ['Assets', 'ContentBlock', 'AnimationField'], true))->toBeTrue("{$handle} {$field['label']}");
        }
    }
});
