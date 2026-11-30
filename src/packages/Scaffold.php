<?php

namespace celo4ever\fieldslibrary\packages;

use celo4ever\fieldslibrary\figma\build\PhpArray;
use celo4ever\fieldslibrary\manifest\ComponentDefinition;

/**
 * The starting package `fields-library/components/create` writes (docs/specs/P2-CONTRACTS.md §1.5): a component of the
 * site's own with a title, a text and a button, in the shape of an import's package, for the developer to edit. Its
 * Craft objects carry no plugin prefix (the entry type is the handle in camelCase), its block type joins the «Custom»
 * group of its engine's «New» menu, and its preset uses only values every Brand has. Pure.
 *
 * @internal
 */
final class Scaffold
{
    public const ENGINES = ['modules', 'sections'];

    public const GROUP = 'Custom';

    // Pre:  $handle is a component handle (ManifestLoader::HANDLE); $engine is one of ENGINES
    // Post: returns the package's files, relative path => contents: component.php, templates/default.twig,
    //       presets/default.json and content-model.json; the same input gives the same bytes
    public static function files(string $handle, string $name, string $engine): array
    {
        return [
            'component.php' => self::manifest($handle, $name, $engine),
            'templates/default.twig' => self::template($handle, $engine),
            'presets/default.json' => self::json(self::preset($engine)),
            'content-model.json' => self::json(self::contentModel($handle, $name, $engine)),
        ];
    }

    // Pre:  $handle is a component handle
    // Post: returns the default display name: the handle's words, the first capitalised ('key-figures' → 'Key figures')
    public static function name(string $handle): string
    {
        return ucfirst(str_replace('-', ' ', $handle));
    }

    // Pre:  $handle is a component handle
    // Post: returns the handle of its entry type, the handle in camelCase ('key-figures' → 'keyFigures'); its
    //       PresetField's is that and 'Preset'
    public static function entryType(string $handle): string
    {
        return lcfirst(str_replace(' ', '', ucwords(str_replace('-', ' ', $handle))));
    }

    // Pre:  as files()
    // Post: returns the content model: the «Title tag», a title, a text and a button, of the kit's fields
    public static function contentModel(string $handle, string $name, string $engine): array
    {
        $entryType = self::entryType($handle);

        return [
            'schema' => PackageModel::SCHEMA,
            'engine' => $engine,
            'group' => self::GROUP,
            'entryType' => ['handle' => $entryType, 'name' => $name],
            'presetField' => ['handle' => "{$entryType}Preset", 'name' => "{$name} Style"],
            'fields' => [
                ['kit' => 'headingTag', 'field' => PackageModel::KIT['headingTag'], 'handle' => 'fl_heading_tag', 'label' => 'Title tag'],
                ['kit' => 'text', 'field' => PackageModel::KIT['text'], 'handle' => 'headline', 'label' => 'Title'],
                ['kit' => 'richText', 'field' => PackageModel::KIT['richText'], 'handle' => 'text', 'label' => 'Text'],
                ['kit' => 'link', 'field' => PackageModel::KIT['link'], 'handle' => 'button', 'label' => 'Button'],
            ],
        ];
    }

    // Pre:  $engine is one of ENGINES
    // Post: returns the default preset: a column with the Brand's spacing, heading and body type, in the page's gutter
    //       and content width (docs/specs/LAYOUT.md); a section of the page carries the space above it, as the library's
    //       Default section does
    private static function preset(string $engine): array
    {
        $root = ['containerDisplay' => 'flex', 'flexDirection' => 'column', 'alignItems' => 'left', 'gap' => 'md', 'paddingX' => 'section', 'maxWidth' => 'section', 'centerX' => 'auto'];

        return [
            'handle' => 'default',
            'name' => 'Default',
            'variant' => 'default',
            'sortOrder' => 1,
            'isDefault' => true,
            'settings' => [
                'nodes' => [
                    'section' => ['style' => $engine === 'sections' ? $root + ['paddingTop' => 'section'] : $root],
                    'title' => ['style' => ['textStyle' => 'h3', 'textColor' => 'neutral-900']],
                    'text' => ['style' => ['textStyle' => 'body-md', 'lineHeight' => 'relaxed', 'textColor' => 'neutral-600']],
                    'button' => ['style' => ['buttonWidth' => 'auto']],
                ],
                'toggles' => new \stdClass(),
                'options' => new \stdClass(),
                'refs' => new \stdClass(),
                'samples' => new \stdClass(),
            ],
        ];
    }

    // Pre:  as files()
    // Post: returns the manifest's PHP source, its comments saying what each part is for
    private static function manifest(string $handle, string $name, string $engine): string
    {
        $entryType = self::entryType($handle);
        $category = $engine;
        $icon = ComponentDefinition::CATEGORY_ICONS[$category] ?? ComponentDefinition::CATEGORY_ICONS['modules'];
        $label = str_replace(['\\', "'"], ['\\\\', "\\'"], $name);
        // The comment names the handle, never the name: a name could hold text that ends the comment (SECURITY-PATTERNS §1).
        $safe = PhpArray::inert($handle);

        return <<<PHP
<?php

// {$safe}: a component of this site, made by `php craft fields-library/components/create {$safe}`. Its files are
// the site's to edit: this manifest (the content contract and the node tree the editor styles),
// templates/default.twig, the presets in presets/ and content-model.json (the block's Craft fields). Check them
// with `php craft fields-library/components/validate {$handle}`, and after a change to content-model.json write its
// migration with `php craft fields-library/components/migration {$handle}`. Contract: the plugin's
// docs/specs/P2-CONTRACTS.md.
return [
    'handle' => '{$handle}',
    'name' => '{$label}',
    'category' => '{$category}',
    // The Craft icon the CP's sidebar lists it with, a name of Craft's icon set (fontawesome.com, solid).
    'cpIcon' => '{$icon}',
    'settingsVersion' => 1,
    // The block type and PresetField of content-model.json, and the pages' Matrix field it joins.
    'craft' => [
        'entryType' => '{$entryType}',
        'engine' => '{$engine}',
        'presetField' => '{$entryType}Preset',
        'global' => null,
    ],
    // The main heading, whose tag a block may choose (its «Title tag», the content model's fl_heading_tag).
    'heading' => 'title',
    // Each prop reads the block's field its source names and previews its placeholder in the editor.
    'props' => [
        'title' => [
            'type' => 'text',
            'label' => 'Title',
            'source' => 'headline',
            'placeholder' => '{$label}',
        ],
        'text' => [
            'type' => 'richText',
            'label' => 'Text',
            'source' => 'text',
            'placeholder' => 'A short text that introduces this block.',
        ],
        'button' => [
            'use' => 'button',
            'source' => 'button',
            'label' => 'Button',
            'placeholder' => ['label' => 'Learn more', 'url' => '#'],
        ],
    ],
    // The elements the editor selects and styles; the template writes each one with fl.attrs(c, '<id>').
    'variants' => [
        'default' => [
            'label' => 'Default',
            'nodes' => [
                [
                    'id' => 'section',
                    'label' => '{$label}',
                    'tag' => 'div',
                    'children' => [
                        ['id' => 'title', 'label' => 'Title', 'tag' => 'h2'],
                        ['id' => 'text', 'label' => 'Text', 'tag' => 'p'],
                        ['use' => 'button', 'id' => 'button', 'label' => 'Button'],
                    ],
                ],
            ],
        ],
    ],
    'editor' => ['previewStates' => [], 'repeat' => null],
];

PHP;
    }

    // Pre:  as files()
    // Post: returns the default variant's template
    private static function template(string $handle, string $engine): string
    {
        $root = $engine === 'sections' ? 'section' : 'div';
        $why = $engine === 'sections'
            ? 'The root renders as a section: the block is a section of the page.'
            : 'The root renders as a div: the Section block wraps every module in its <section>.';

        return <<<TWIG
{#-
  {$handle} · default. {$why}

  Context: c (node classes), p (props), t (toggles), o (options), r (refs), s (preview states), fl, meta. Content
  comes only through p. Every element renders through fl.attrs(c, '<id>'), which gives it its preset's classes (and
  the editor's hooks in the preview), and a text writes its tag with c.tag('<id>'). The text is rich text, so it
  renders as a div although its node's tag is 'p'. Each part renders only when it is visible and has content.
-#}
<{$root} {{ fl.attrs(c, 'section') }}>
	{% if c.visible('title') and p.title is not empty %}<{{ c.tag('title') }} {{ fl.attrs(c, 'title') }}>{{ p.title }}</{{ c.tag('title') }}>{% endif %}
	{% if c.visible('text') and p.text is not empty %}<div {{ fl.attrs(c, 'text') }}>{{ p.text }}</div>{% endif %}
	{% if c.visible('button') and p.button %}{% include '_fl/_fragments/button.twig' with {c: c, p: p, t: t, fl: fl, meta: meta, id: 'button', link: p.button} only %}{% endif %}
</{$root}>

TWIG;
    }

    // Pre:  $data is JSON-encodable
    // Post: returns it as pretty JSON with a trailing newline
    private static function json(array $data): string
    {
        return json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n";
    }
}
