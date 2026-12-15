<?php

namespace celo4ever\fieldslibrary\forms;

use Twig\Markup;

// The forms plugin a site's forms come from (docs/internal/integrations/FORMS-PLUGINS.md §18.5). Each plugin gets an adapter of
// its own, built on that plugin's own way of doing things, never one generic solution for all. A block names its form
// by handle, which the plugins' environment moves keep where their database ids change.
//
// The core speaks to an adapter only through this contract, in neutral terms: the parts of a form a preset styles
// (PARTS, docs/integrations/FORMS-PRESET-LOOK.md) and the cascade layers of the plugin's stylesheets. Only the adapter
// knows its plugin's markup and theme.
/** @internal */
interface FormProvider
{
    // The parts of a form a preset styles, each an element of the form fragment (FormFragment): the rows, a row, a field,
    // its label, required mark, instructions, text input, text area, select, choice options, one option and error, the
    // buttons where they end the last row (a newsletter on one line), the buttons below the rows, the submit button, and
    // the form's success and failure messages. The two button places are apart because a preset lines up the first with
    // the row's field, which would move the second.
    public const PARTS = ['rows', 'row', 'field', 'label', 'required', 'instructions', 'input', 'textarea', 'select', 'options', 'option', 'error', 'rowButtons', 'buttons', 'submit', 'success', 'failure'];

    // The mark of a choice's own control (a checkbox or a radio button), which an adapter renders just before its option,
    // whatever the preset styles: an option's Option focus look reads it, as a plugin may draw the control on the option
    // and hide it.
    public const CHOICE_MARK = 'data-fl-choice';

    // The states of a form the preview shows without a submission: its errors, as a submit with every field empty or
    // invalid shows them, and its success message.
    public const SAMPLE_INVALID = 'invalid';

    public const SAMPLE_SENT = 'sent';

    // A form's handle as the plugins name their forms (a Craft handle, or one with hyphens): what a preset's form sample
    // holds, the form its preview shows.
    public const HANDLE_PATTERN = '[A-Za-z][A-Za-z0-9_-]{0,254}';

    // Pre:  none
    // Post: returns the handle of the Craft plugin the adapter adapts
    public static function plugin(): string;

    // Pre:  none
    // Post: returns the plugin's name, for a person
    public static function name(): string;

    // Pre:  none
    // Post: returns the forms a block may show, handle => title, in the plugin's order
    public function forms(): array;

    // Pre:  none
    // Post: returns the cascade layers the plugin's stylesheets declare, in their order ([] for none); the site orders
    //       them below its utilities (css\LayerOrder), so a preset's classes win over the plugin's theme
    public function cssLayers(): array;

    // Pre:  $parts maps names of PARTS to ['classes' => string, 'attributes' => array<string, string|true>]; $sample is
    //       null, SAMPLE_INVALID or SAMPLE_SENT, and only given with $inline
    // Post: returns form $handle rendered by the plugin, or null when it has no such form; every element of a part in
    //       $parts takes its classes beside the plugin's own and its attributes, and a part left out keeps the plugin's
    //       look; $inline carries the form's stylesheets in the markup and leaves its script out, for a document that
    //       prints no page head (the editor's preview, which shows the look and sends nothing); $sample shows the form
    //       in that state, with the plugin's own messages, saving nothing
    public function render(string $handle, bool $inline = false, array $parts = [], ?string $sample = null): ?Markup;
}
