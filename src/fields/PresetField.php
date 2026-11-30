<?php

namespace celo4ever\fieldslibrary\fields;

use Craft;
use craft\base\ElementInterface;
use craft\base\Field;
use craft\base\NestedElementInterface;
use craft\base\PreviewableFieldInterface;
use craft\elements\Entry;
use craft\helpers\Cp;
use craft\helpers\Html;
use craft\helpers\Template;
use craft\helpers\UrlHelper;
use craft\web\View;
use GraphQL\Type\Definition\Type;
use celo4ever\fieldslibrary\assetbundles\EditorAsset;
use celo4ever\fieldslibrary\BaseFields;
use celo4ever\fieldslibrary\controllers\EditorController;
use celo4ever\fieldslibrary\controllers\PresetsCpController;
use celo4ever\fieldslibrary\controllers\PreviewController;
use celo4ever\fieldslibrary\fields\presetfield\CraftPresetLookup;
use celo4ever\fieldslibrary\fields\presetfield\PresetLookup;
use celo4ever\fieldslibrary\fields\presetfield\PresetValue;
use celo4ever\fieldslibrary\presets\Preset;
use celo4ever\fieldslibrary\services\PageLinks;
use celo4ever\fieldslibrary\templates\LinkLock;
use celo4ever\fieldslibrary\templates\PageContext;
use celo4ever\fieldslibrary\templates\TemplateSlots;
use yii\db\Schema;

/**
 * The v2 preset picker (docs/specs/P3-CONTRACTS.md §6.1): stores the uid of one preset of its component, or
 * nothing. A stored row id (an integer or a string of digits) normalizes to nothing.
 * @property-read PresetLookup $presetLookup
 */
class PresetField extends Field implements PreviewableFieldInterface
{
    // The input template and the editor build entry that enhances it (§7.5).
    public const INPUT_TEMPLATE = 'fields-library/_components/fieldtypes/PresetField/input';

    public const PICKER_ENTRY = 'picker';

    /** @var string|null The v2 component handle whose presets this field picks from. */
    public ?string $component = null;

    private ?PresetLookup $presetLookup = null;

    // Pre:  none
    // Post: returns the field type's name in the CP
    public static function displayName(): string
    {
        return Craft::t('fields-library', 'Fields Library Preset');
    }

    // Pre:  none
    // Post: returns the field type's CP icon
    public static function icon(): string
    {
        return 'palette';
    }

    // Pre:  none
    // Post: returns the PHP type of a normalized value
    public static function phpType(): string
    {
        return 'string|null';
    }

    // Pre:  none
    // Post: returns the content type: a short string (the uid)
    public static function dbType(): string
    {
        return Schema::TYPE_STRING;
    }

    // Pre:  none
    // Post: this field reads presets through $lookup instead of the installed plugin
    public function setPresetLookup(PresetLookup $lookup): void
    {
        $this->presetLookup = $lookup;
    }

    // Pre:  outside tests, the plugin is installed
    // Post: returns the lookup set by setPresetLookup(), else a CraftPresetLookup created once per field
    public function getPresetLookup(): PresetLookup
    {
        return $this->presetLookup ??= new CraftPresetLookup();
    }

    // Pre:  none
    // Post: returns the settings rules: component is required and must be a discovered component
    protected function defineRules(): array
    {
        $rules = parent::defineRules();
        $rules[] = [['component'], 'required'];
        $rules[] = [['component'], 'in', 'range' => fn () => array_keys($this->getPresetLookup()->components())];

        return $rules;
    }

    // Pre:  the plugin is installed (CP request)
    // Post: returns the settings form: a select of every discovered component
    public function getSettingsHtml(): ?string
    {
        $options = [['label' => Craft::t('fields-library', 'Select a component…'), 'value' => '']];
        foreach ($this->getPresetLookup()->components() as $handle => $name) {
            $options[] = ['label' => $name, 'value' => $handle];
        }

        return Cp::selectFieldHtml([
            'label' => Craft::t('fields-library', 'Component'),
            'instructions' => Craft::t('fields-library', 'The component whose presets this field picks from.'),
            'id' => 'component',
            'name' => 'component',
            'value' => $this->component,
            'options' => $options,
            'errors' => $this->getErrors('component'),
            'required' => true,
        ]);
    }

    // Pre:  none
    // Post: returns the preset uid for a uid string, and null for every other value (PresetValue::normalize())
    public function normalizeValue(mixed $value, ?ElementInterface $element): mixed
    {
        return PresetValue::normalize($value);
    }

    // Pre:  none
    // Post: returns the value to store: the uid string, or null (which Craft stores as no key)
    public function serializeValue(mixed $value, ?ElementInterface $element): mixed
    {
        return PresetValue::normalize($value);
    }

    // Pre:  CP request
    // Post: returns the picker (docs/specs/P4-CONTRACTS.md §7.5, E94): the plain select (a blank choice named by what an
    //       empty value draws, «Default · <the default preset>», or «From the preset» for a style, whose empty value
    //       takes its block preset's; then the component's presets grouped by variant; a value that is no preset of
    //       the component stays selected as a "missing preset" choice) inside a wrapper whose data-fl-preset-picker JSON
    //       (pickerData()) the editor build's 'picker' entry turns into a thumbnail combobox with search.
    //       The select stays the form field, so the stored value is unchanged and it is the no-JS fallback;
    //       thumbnails and edit links are offered only to users with the plugin permission, an edit link
    //       opening the editor in the component's section (editorBase())
    protected function inputHtml(mixed $value, ?ElementInterface $element, bool $inline): string
    {
        $value = PresetValue::normalize($value);
        $linked = $this->linkedHtml($value, $element);
        if ($linked !== null) {
            return $linked;
        }
        $missing = static fn (string $uid) => Craft::t('fields-library', 'Missing preset ({uid})', ['uid' => $uid]);
        $lookup = $this->getPresetLookup();
        $none = $this->component !== null && $lookup->inherits($this->component) ? Craft::t('fields-library', 'From the preset') : Craft::t('fields-library', 'Default');
        $options = PresetValue::options($this->component, $value, $lookup, $this->emptyLabel(), $missing);

        $select = Cp::selectHtml([
            'id' => $this->getInputId(),
            'describedBy' => $this->describedBy,
            'name' => $this->handle,
            'value' => $value ?? '',
            'options' => $options,
            'labelledBy' => $this->getLabelId(),
        ]);

        $view = Craft::$app->getView();
        $canPreview = Craft::$app->getUser()->checkPermission('accessPlugin-fields-library');
        if (is_file(dirname(__DIR__) . '/assetbundles/editor/' . self::PICKER_ENTRY . '.js')) {
            EditorAsset::registerEntry($view, self::PICKER_ENTRY);
        }
        $import = null;
        if ($canPreview && $this->component) {
            $components = BaseFields::componentsService();
            $import = $components->getImports()->importOf($this->component);
        }
        $picker = self::pickerData($this->component, $value, $this->getPresetLookup(), [
            'preview' => $canPreview ? UrlHelper::cpUrl(PreviewController::ROUTE_PREFIX) : null,
            'editor' => $canPreview ? UrlHelper::cpUrl(self::editorBase($import)) : null,
        ], [
            'none' => $none,
            'missing' => $missing('{uid}'),
            'search' => Craft::t('fields-library', 'Search presets'),
            'empty' => Craft::t('fields-library', 'No presets match.'),
            'choose' => Craft::t('fields-library', 'Choose a preset'),
            'edit' => Craft::t('fields-library', 'Edit preset'),
            'default' => Craft::t('fields-library', 'Default'),
        ], $canPreview ? self::pageContext($element) : null);

        return $view->renderTemplate(self::INPUT_TEMPLATE, [
            'select' => Template::raw($select),
            'picker' => $picker,
        ], View::TEMPLATE_MODE_CP);
    }

    // Pre:  $import is the fileKey of the Figma file the field's component was imported from, or null
    // Post: returns the CP path the picker's edit link appends '<component>/<uid>' to: the presets prefix for a
    //       library component, the component's Figma file under the imports prefix for an imported one, so
    //       the link opens its editor in its own section (PresetsCpController::componentPath())
    public static function editorBase(?string $import): string
    {
        return $import === null ? EditorController::ROUTE_PREFIX : PresetsCpController::IMPORTS_PREFIX . '/' . $import;
    }

    // Pre:  $element is the element the field is edited on, or null
    // Post: returns {value: 'entry:<id>', slot} for the picker's «Edit preset» in context (PAGE-TEMPLATES.md §4.4): the
    //       canonical page a block sits on (its root owner, the canonical entry of a draft) and the block's canonical id;
    //       null for an element that is no nested entry, a block the page does not draw (it or a block around it
    //       disabled), a block of a revision or of an unpublished draft, or a page with no URL
    public static function pageContext(?ElementInterface $element): ?array
    {
        if (!$element instanceof NestedElementInterface || $element->id === null) {
            return null;
        }
        $root = $element;
        while ($root instanceof NestedElementInterface && ($owner = $root->getOwner()) !== null) {
            if (!$root->enabled || !$root->getEnabledForSite()) {
                return null;
            }
            $root = $owner;
        }
        if (!$root instanceof Entry || $root === $element || $root->getIsRevision() || $root->getIsUnpublishedDraft()) {
            return null;
        }
        $page = $root->getIsDraft() ? $root->getCanonical() : $root;

        return $page->getUrl() === null ? null : ['value' => PageContext::ENTRY . ':' . $page->id, 'slot' => (string) $element->getCanonicalId()];
    }

    // Pre:  $value is a normalized value; $urls holds 'preview' and 'editor' (CP URL bases, or null when the
    //       user may not open them); $labels holds the UI strings none (what an empty value draws: «Default», or
    //       «From the preset» for a style), missing ('{uid}' marks the uid), search, empty, choose, edit and default;
    //       $context is pageContext()'s
    // Post: returns the picker's data: {component, value, options: [{uid, name, handle, variant,
    //       variantLabel, isDefault}] in the select's order (variant groups in manifest order), grouped
    //       (whether the select groups by variant), missing (value when it is no preset of the component,
    //       else null), fallback (the uid of the preset an empty value draws, fallbackPreset(); null for a style or
    //       without a default), urls, labels, context (the page the edit link opens the saved preset in, or null)}
    public static function pickerData(?string $component, ?string $value, PresetLookup $lookup, array $urls, array $labels, ?array $context = null): array
    {
        $presets = $component ? $lookup->presetsOf($component) : [];
        $variantLabels = $component ? $lookup->variantLabels($component) : [];
        $byVariant = [];
        foreach ($presets as $preset) {
            $byVariant[$preset->variant][] = $preset;
        }
        $order = array_merge(array_keys(array_intersect_key($variantLabels, $byVariant)), array_keys(array_diff_key($byVariant, $variantLabels)));
        $grouped = count($byVariant) > 1;

        $items = [];
        foreach ($grouped ? $order : array_keys($byVariant) as $variant) {
            foreach ($byVariant[$variant] as $preset) {
                $items[] = [
                    'uid' => $preset->uid,
                    'name' => $preset->name,
                    'handle' => $preset->handle,
                    'variant' => $preset->variant,
                    'variantLabel' => $variantLabels[$preset->variant] ?? ucfirst($preset->variant),
                    'isDefault' => $preset->isDefault,
                ];
            }
        }
        $known = array_column($items, 'uid');

        return [
            'component' => $component,
            'value' => $value,
            'options' => $items,
            'grouped' => $grouped,
            'missing' => $value !== null && !in_array($value, $known, true) ? $value : null,
            'fallback' => $component !== null && !$lookup->inherits($component) ? self::fallbackPreset($component, $lookup)?->uid : null,
            'urls' => ['preview' => $urls['preview'] ?? null, 'editor' => $urls['editor'] ?? null],
            'labels' => $labels,
            'context' => $context,
        ];
    }

    // Pre:  none
    // Post: returns the preset a block whose value is empty draws: the component's default (Renderer: the value, else
    //       the default preset); null without a component or a default
    public static function fallbackPreset(?string $component, PresetLookup $lookup): ?Preset
    {
        foreach ($component === null ? [] : $lookup->presetsOf($component) as $preset) {
            if ($preset->isDefault) {
                return $preset;
            }
        }

        return null;
    }

    // Pre:  $value is a normalized value; $element the element the field is edited on, or null
    // Post: returns the read-only view of a linked page's block (PAGE-TEMPLATES.md §4.6, decision 2), posting nothing so
    //       the stored value stays: «From the template <name>: <preset>» with «Edit preset» on the block's page for a slot
    //       value; «From the preset» for another preset field (a card) of a block that fills a slot; null for a free block
    private function linkedHtml(?string $value, ?ElementInterface $element): ?string
    {
        $lookup = $this->getPresetLookup();
        $ref = TemplateSlots::parse($value);
        if ($ref === null) {
            if ($element === null) {
                return null;
            }
            foreach ($element->getFieldLayout()?->getCustomFields() ?? [] as $field) {
                if ($field instanceof self && $field->handle !== $this->handle && TemplateSlots::parse($element->getFieldValue((string) $field->handle)) !== null) {
                    return Html::tag('p', Html::encode(Craft::t('fields-library', 'From the preset: this page follows a template.')), ['class' => 'fl-preset-linked', 'data-fl-preset-linked' => '']);
                }
            }

            return null;
        }
        $uid = $lookup->slotPreset($value);
        $preset = is_string($uid) ? $lookup->preset($uid) : null;
        $template = BaseFields::templatesService()->getManager()->byUid($ref['template']);
        $text = Craft::t('fields-library', 'From the template {template}: {preset}', [
            'template' => $template->name ?? Craft::t('fields-library', 'Missing template ({uid})', ['uid' => $ref['template']]),
            'preset' => $preset->name ?? $this->emptyLabel(),
        ]);
        $edit = '';
        if ($preset !== null && $this->component !== null && Craft::$app->getUser()->checkPermission('accessPlugin-fields-library')) {
            $import = BaseFields::componentsService()->getImports()->importOf($this->component);
            $context = self::pageContext($element);
            $query = $context === null ? [] : ['context' => $context['value'], 'slot' => $context['slot']];
            $edit = ' ' . Html::a(Craft::t('fields-library', 'Edit preset'), UrlHelper::cpUrl(self::editorBase($import) . "/{$this->component}/{$preset->uid}", $query), ['target' => '_blank', 'rel' => 'noopener', 'data-action' => 'edit-preset']);
        }

        Craft::$app->getView()->registerCss(TemplateField::LINKS_CSS, [], 'fl-page-template-links');

        return Html::tag('p', Html::encode($text) . $edit, ['class' => 'fl-preset-linked', 'data-fl-preset-linked' => $ref['slot']]);
    }

    // Pre:  $element is about to be saved
    // Post: keeps a linked page's block on its slot whatever the request sent, and refuses a slot value set by hand
    //       (LinkLock::presetValue()); the stored value is read only when the request changed the field
    public function beforeElementSave(ElementInterface $element, bool $isNew): bool
    {
        $handle = (string) $this->handle;
        if (!LinkLock::acting() && $element->duplicateOf === null && $element->isFieldDirty($handle)) {
            $new = $element->getFieldValue($handle);
            $kept = LinkLock::presetValue($new, $isNew ? null : PageLinks::storedValue($element, $handle), false);
            if ($kept !== $new) {
                $element->setFieldValue($handle, $kept);
            }
        }

        return parent::beforeElementSave($element, $isNew);
    }

    // Pre:  none
    // Post: returns the element rule that rejects a preset of another component (PresetValue::refusal())
    public function getElementValidationRules(): array
    {
        return [
            [
                function (ElementInterface $element): void {
                    $uid = $element->getFieldValue((string) $this->handle);
                    if (PresetValue::refusal(is_string($uid) ? $uid : null, $this->component, $this->getPresetLookup()) !== null) {
                        $element->addError((string) $this->handle, Craft::t('fields-library', '{attribute} must be a {component} preset.', ['attribute' => Craft::t('site', (string) $this->name), 'component' => (string) $this->component]));
                    }
                },
            ],
        ];
    }

    // Pre:  $value is a normalized value
    // Post: returns the element index cell and the card's line: the preset name, the raw uid when it is no stored
    //       preset, or what an empty value draws (emptyLabel()), as the picker names it
    public function getPreviewHtml(mixed $value, ElementInterface $element): string
    {
        return htmlspecialchars($this->presetLabel($value) ?? $this->emptyLabel(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    // Pre:  none
    // Post: returns what an empty value draws: «Default · <the default preset>», «From the preset» for a style whose empty
    //       value takes its block preset's, or «Default» when the component has no default preset; in English when no
    //       Craft application runs (a test)
    private function emptyLabel(): string
    {
        $lookup = $this->getPresetLookup();
        $inherits = $this->component !== null && $lookup->inherits($this->component);
        $fallback = $inherits ? null : self::fallbackPreset($this->component, $lookup);
        if (!class_exists(Craft::class, false) || Craft::$app === null) {
            return $inherits ? 'From the preset' : ($fallback === null ? 'Default' : "Default · {$fallback->name}");
        }
        if ($inherits) {
            return Craft::t('fields-library', 'From the preset');
        }

        return $fallback === null ? Craft::t('fields-library', 'Default') : Craft::t('fields-library', 'Default · {preset}', ['preset' => Craft::t('site', $fallback->name)]);
    }

    // Pre:  $value is a normalized value
    // Post: returns the search keywords: the preset name and handle, or the raw uid; a linked block's, its slot's preset's
    protected function searchKeywords(mixed $value, ElementInterface $element): string
    {
        $value = $this->getPresetLookup()->slotPreset($value);
        if (!is_string($value)) {
            return '';
        }
        $preset = $this->getPresetLookup()->preset($value);

        return $preset === null ? $value : $preset->name . ' ' . $preset->handle;
    }

    // Pre:  none
    // Post: returns the GraphQL definition: a String holding the preset uid, or the preset name with
    //       `label: true` (the Dropdown convention); a linked block answers its slot's preset, the one it draws
    public function getContentGqlType(): Type|array
    {
        return [
            'name' => $this->handle,
            'type' => Type::string(),
            'args' => [
                'label' => [
                    'name' => 'label',
                    'type' => Type::boolean(),
                    'description' => 'Whether to return the preset’s name instead of its uid.',
                ],
            ],
            'resolve' => function (mixed $source, array $arguments): ?string {
                $value = $this->getPresetLookup()->slotPreset($source instanceof ElementInterface ? $source->getFieldValue((string) $this->handle) : null);

                return empty($arguments['label']) ? (is_string($value) ? $value : null) : $this->presetLabel($value);
            },
        ];
    }

    // Pre:  $value is a normalized value
    // Post: returns the name of the preset with uid $value (a slot value's slot preset), the uid itself when no preset
    //       has it, or null for no value
    private function presetLabel(mixed $value): ?string
    {
        $value = $this->getPresetLookup()->slotPreset($value);
        if (!is_string($value)) {
            return null;
        }

        return $this->getPresetLookup()->preset($value)->name ?? $value;
    }
}
