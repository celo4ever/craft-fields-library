<?php

namespace celo4ever\fieldslibrary\render;

use Twig\Markup;

/**
 * HTML the plugin trusts: a rich text as the renderer resolves it (a field's value, a preview's sample) and as
 * fl.richText() writes it back. Craft turns a plain Twig\Markup into a string when a template passes it to a method
 * (craft\helpers\Template::attribute()), so fl.richText(p.text, c) would read the HTML as plain text and escape it; a
 * subclass passes through as it is, as CKEditor's own HtmlFieldData does.
 *
 * @internal
 */
final class TrustedHtml extends Markup
{
}
