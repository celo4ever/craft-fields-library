<?php

namespace celo4ever\fieldslibrary\tests\Render\Support;

use celo4ever\fieldslibrary\forms\FormProvider;
use celo4ever\fieldslibrary\render\HtmlAttributes;
use Twig\Markup;

/**
 * A forms plugin in memory: its forms by handle => title, each rendered as a form marked with its handle that holds one
 * element per part it was given, with that part's classes and attributes and the tag a forms plugin draws it with, so a
 * render test sees where a form goes and what its parts take, without Formie.
 */
final class ArrayFormProvider implements FormProvider
{
    // The element a forms plugin draws each part as.
    private const TAGS = ['label' => 'label', 'required' => 'span', 'input' => 'input', 'textarea' => 'textarea', 'select' => 'select', 'option' => 'label', 'submit' => 'button'];

    /** @var list<string> */
    public array $rendered = [];

    /** @var list<array<string, array{classes: string, attributes: array}>> the parts of each render, in order */
    public array $parts = [];

    /** @var list<?string> the sample of each render, in order */
    public array $samples = [];

    // Pre:  $forms maps handle => title
    // Post: the provider has those forms
    public function __construct(private readonly array $forms = ['contact' => 'Contact'])
    {
    }

    // Pre:  none
    // Post: returns 'memory'
    public static function plugin(): string
    {
        return 'memory';
    }

    // Pre:  none
    // Post: returns 'Memory'
    public static function name(): string
    {
        return 'Memory';
    }

    // Pre:  none
    // Post: returns the forms, handle => title
    public function forms(): array
    {
        return $this->forms;
    }

    // Pre:  none
    // Post: returns ['memory-forms']
    public function cssLayers(): array
    {
        return ['memory-forms'];
    }

    // Pre:  none
    // Post: returns '<form data-form="<handle>">' (data-inline="" when $inline, data-sample="<sample>" with $sample)
    //       holding an element per part of $parts (data-part="<part>", its TAGS tag, else a div) with its classes and
    //       attributes, for a form it has, else null; records the handle asked for, '<handle> inline' when $inline, the
    //       parts and the sample
    public function render(string $handle, bool $inline = false, array $parts = [], ?string $sample = null): ?Markup
    {
        $this->rendered[] = $inline ? "{$handle} inline" : $handle;
        $this->parts[] = $parts;
        $this->samples[] = $sample;
        if (!array_key_exists($handle, $this->forms)) {
            return null;
        }
        $inner = '';
        foreach ($parts as $part => $dress) {
            $tag = self::TAGS[$part] ?? 'div';
            $inner .= "<{$tag} " . HtmlAttributes::render(['data-part' => (string) $part, 'class' => $dress['classes']] + $dress['attributes']) . ($tag === 'input' ? '>' : "></{$tag}>");
        }
        $mark = ($inline ? ' data-inline=""' : '') . ($sample === null ? '' : ' data-sample="' . $sample . '"');

        return new Markup('<form data-form="' . htmlspecialchars($handle, ENT_QUOTES) . '"' . $mark . '>' . $inner . '</form>', 'UTF-8');
    }
}
