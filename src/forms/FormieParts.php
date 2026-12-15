<?php

namespace celo4ever\fieldslibrary\forms;

// The form parts a preset styles (FormProvider::PARTS) as Formie 4's theme config (docs/integrations/
// FORMS-PRESET-LOOK.md): each part names the slots of Formie's markup it dresses, whose classes Formie adds to its own
// and whose other keys it renders as attributes. A part a preset leaves without classes writes no slot, so the form
// renders as Formie draws it, but for the inline submit's hook, which the runtime lines up with its field (HOOKS.md §12).
/** @internal */
final class FormieParts
{
    // The field types whose input slot is a text input, a select or a text area, by their theme config key. A field
    // type's own key is used, never the generic fieldInput, which also reaches the checkboxes and radios, whose real
    // input Formie keeps hidden while it draws the box on their label. Formie's widget fields (dates, uploads,
    // signatures, calculations, element pickers, quizzes and surveys) keep its look; FormiePartsTest pins every list
    // against the installed fields.
    public const TEXT_TYPES = ['singleLineText', 'emailAddress', 'phoneNumber', 'number', 'password', 'name', 'nameFirst', 'nameMiddle', 'nameLast', 'address1', 'address2', 'address3', 'addressAutoComplete', 'addressCity', 'addressState', 'addressZip'];

    public const SELECT_TYPES = ['dropdown', 'addressCountry', 'namePrefix'];

    public const TEXTAREA_TYPES = ['multiLineText'];

    public const CHOICE_TYPES = ['checkboxes', 'radioButtons', 'agree'];

    // Slots Formie's script also dresses when it shows an error or a message in the browser, taking the configured
    // classes in place of its own (config/browser-theme-state.json): their classes keep Formie's, which its CSS and
    // script read.
    public const MIRRORED = [
        'fieldError' => 'formie-field-error',
        'messageSuccess' => 'formie-message formie-message-success',
        'messageError' => 'formie-message formie-message-error',
    ];

    // The text parts Formie always draws on the server. A Brand text style (fl-text-<slot>,
    // brand\TextStyles) would beat Formie's line height with its slot's, and Formie sizes its fields and
    // aligns its checkboxes to its own, so such a part whose classes carry one takes fl-plugin-leading, which leaves
    // the line height to Formie's own layer, whatever its version draws, unless the preset sets one. The errors and
    // messages Formie's script also shows in the browser take classes only, so they keep the style's in both places.
    public const PLUGIN_LEADING = ['label', 'instructions', 'input', 'textarea', 'select', 'option'];

    // Each part's slots: a slot path, and whether it takes the part's attributes (the editor's hooks go on one element
    // per part instance, so a field's content, inside its layout, takes only the classes).
    private const SLOTS = [
        'rows' => [['rows', true]],
        'row' => [['row', true]],
        'field' => [['fieldLayout', true], ['fieldContent', false]],
        'label' => [['fieldLabel', true]],
        'required' => [['fieldRequired', true]],
        'instructions' => [['fieldInstructions', true]],
        'error' => [['fieldError', true]],
        'rowButtons' => [['rowSubmitButton', true]],
        'buttons' => [['buttonContainer', true]],
        'submit' => [['submitButton', true]],
        'success' => [['messageSuccess', true]],
        'failure' => [['messageError', true]],
    ];

    // Pre:  none
    // Post: returns each part's slots as [path, takes attributes], a per-type part once per field type
    public static function slots(string $part): array
    {
        $typed = match ($part) {
            'input' => [self::TEXT_TYPES, 'fieldInput'],
            'select' => [self::SELECT_TYPES, 'fieldInput'],
            'textarea' => [self::TEXTAREA_TYPES, 'fieldInput'],
            'options' => [self::CHOICE_TYPES, 'fieldOptions'],
            'option' => [self::CHOICE_TYPES, 'fieldOptionLabel'],
            default => null,
        };

        return $typed === null
            ? self::SLOTS[$part] ?? []
            : array_map(static fn (string $type): array => ["{$type}.{$typed[1]}", true], $typed[0]);
    }

    // Pre:  $parts is FormProvider::render()'s
    // Post: returns the theme config of $parts: every slot of a part with classes takes them (after Formie's own for a
    //       MIRRORED slot) and, for a PLUGIN_LEADING part whose classes carry a Brand text style, fl-plugin-leading,
    //       and its attributes when it takes them; a slot with neither is left out, but rowSubmitButton, which always
    //       takes the hook data-fl-form-inline (FormieTheme::styles() lines it up once the runtime has placed it), and
    //       each CHOICE_TYPES field's fieldInput, which always takes FormProvider::CHOICE_MARK (Formie renders it just
    //       before the option's label, fieldOptionLabel)
    public static function themeConfig(array $parts): array
    {
        $config = [];
        foreach ($parts as $part => $dress) {
            $classes = trim((string) ($dress['classes'] ?? ''));
            $attributes = is_array($dress['attributes'] ?? null) ? $dress['attributes'] : [];
            if (in_array($part, self::PLUGIN_LEADING, true) && preg_match('/(?:^|\s|:)fl-text-/', $classes) === 1) {
                $classes .= ' fl-plugin-leading';
            }
            foreach (self::slots((string) $part) as [$path, $hooks]) {
                $slot = ($classes === '' ? [] : ['class' => trim((self::MIRRORED[$path] ?? '') . ' ' . $classes)]) + ($hooks ? $attributes : []);
                if ($slot === []) {
                    continue;
                }
                [$root, $key] = str_contains($path, '.') ? explode('.', $path, 2) : [$path, null];
                if ($key === null) {
                    $config[$root] = $slot;
                } else {
                    $config[$root][$key] = $slot;
                }
            }
        }
        $config['rowSubmitButton'] = ($config['rowSubmitButton'] ?? []) + ['data-fl-form-inline' => true];
        foreach (self::CHOICE_TYPES as $type) {
            $config[$type]['fieldInput'] = ($config[$type]['fieldInput'] ?? []) + [FormProvider::CHOICE_MARK => true];
        }

        return $config;
    }
}
