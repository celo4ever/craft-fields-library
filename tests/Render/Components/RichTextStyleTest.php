<?php

use celo4ever\fieldslibrary\render\RenderEngine;
use celo4ever\fieldslibrary\tests\Render\Support\FakeElement;
use celo4ever\fieldslibrary\tests\Render\Support\RenderHarness;
use Twig\Markup;

require_once dirname(__DIR__) . '/support.php';

// The Rich text style (src/components/rich-text-style, P15): a long rich text whose every element is the element of
// its node, as a site template renders it from an entry (a post's body).

const FL_RTS_BODY = '<p>Intro with <a href="/about">a link</a> and <span class="fl-mark-accent">marked words</span>.</p>'
    . '<h2>Heading</h2><ul><li>One</li><li>Two<ul><li>Inside</li></ul></li></ul><ol><li>Step</li></ol>'
    . '<blockquote><p>Quoted</p></blockquote><h5>Other</h5>';

// Pre:  $mode is a RenderEngine mode
// Post: returns the Article style rendered for a post whose body is FL_RTS_BODY
function fl_rts_render(string $mode = RenderEngine::MODE_SITE): DOMXPath
{
    $h = RenderHarness::make();
    $post = new FakeElement(901, 'fl_post', ['fl_simple_rich_text' => new Markup(FL_RTS_BODY, 'UTF-8')]);

    return fl_rd_dom((string) $h->engine->renderPreset('rich-text-style', null, ['source' => $post, 'mode' => $mode]));
}

// Pre:  $x is a render; $query an XPath query
// Post: returns the class tokens of the element it finds first, sorted
function fl_rts_classes(DOMXPath $x, string $query): array
{
    $tokens = preg_split('/\s+/', trim((string) $x->query($query)->item(0)?->getAttribute('class')), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    sort($tokens);

    return $tokens;
}

it('gives each element of the text its node\'s classes, the stylesheet\'s look until 2.19.0, by default', function () {
    $x = fl_rts_render();

    expect(fl_rts_classes($x, '//div[@id="r"]/div'))->toBe(['fl-text-body-md', 'text-[var(--fl-ink-body)]'])
        ->and(fl_rts_classes($x, '//div[@id="r"]/div/p[1]'))->toBe(['first:mt-0', 'mt-[var(--fl-spacing-md)]'])
        ->and(fl_rts_classes($x, '//h2'))->toBe(['first:mt-0', 'fl-text-h2', 'mt-[var(--fl-spacing-xl)]', 'text-[var(--fl-ink-strong)]', 'text-balance'])
        ->and(fl_rts_classes($x, '//div[@id="r"]/div/ul'))->toBe(['first:mt-0', 'list-disc', 'mt-[var(--fl-spacing-md)]', 'ps-[1.5em]'])
        ->and(fl_rts_classes($x, '//li/ul'))->toBe(['list-disc', 'mt-[var(--fl-spacing-xs)]', 'ps-[1.5em]'])
        ->and(fl_rts_classes($x, '//ol'))->toBe(['first:mt-0', 'list-decimal', 'mt-[var(--fl-spacing-md)]', 'ps-[1.5em]'])
        ->and(fl_rts_classes($x, '//li'))->toBe(['first:mt-0', 'mt-[var(--fl-spacing-xs)]'])
        ->and(fl_rts_classes($x, '//blockquote'))->toBe(['border-[var(--fl-ink-accent)]', 'border-l-4', 'border-solid', 'first:mt-0', 'mt-[var(--fl-spacing-md)]', 'ps-[1em]', 'text-[var(--fl-ink-soft)]'])
        ->and(fl_rts_classes($x, '//blockquote/p'))->toBe(['first:mt-0', 'mt-[var(--fl-spacing-md)]'])
        // A link shows the focus ring and its hover colour on focus.
        ->and(fl_rts_classes($x, '//a'))->toBe(['focus-visible:outline-2', 'focus-visible:outline-[var(--fl-ink-accent)]', 'focus-visible:outline-offset-2', 'focus-visible:outline-solid', 'focus-visible:text-[var(--fl-ink-accent-strong)]', 'hover:text-[var(--fl-ink-accent-strong)]', 'text-[var(--fl-ink-accent)]', 'underline', 'underline-offset-[0.2em]']);
});

it('keeps the text, its links\' targets and its marks, and leaves an element of no node as it was', function () {
    $x = fl_rts_render();

    expect($x->query('//a')->item(0)?->getAttribute('href'))->toBe('/about')
        ->and(fl_rts_classes($x, '//span'))->toBe(['fl-mark-accent'])
        ->and($x->query('//h5')->item(0)?->hasAttribute('class'))->toBeFalse()
        ->and($x->query('//li/ul/li')->item(0)?->textContent)->toBe('Inside')
        ->and($x->query('//*[@data-fl-node]')->length)->toBe(0);
});

it('marks each element with its node in the preview, so the editor selects it', function () {
    $x = fl_rts_render(RenderEngine::MODE_PREVIEW);

    expect($x->query('//h2')->item(0)?->getAttribute('data-fl-node'))->toBe('heading2')
        ->and($x->query('//li/ul')->item(0)?->getAttribute('data-fl-node'))->toBe('nestedList')
        ->and($x->query('//span')->item(0)?->getAttribute('data-fl-static'))->toBeNull()
        ->and($x->query('//a')->item(0)?->getAttribute('data-fl-node'))->toBe('link');
});

it('prints a plain text as its paragraphs, each its node\'s, and nothing for no text', function () {
    $h = RenderHarness::make();
    $plain = new FakeElement(902, 'fl_post', ['fl_simple_rich_text' => "First\n\nSecond"]);
    $x = fl_rd_dom((string) $h->engine->renderPreset('rich-text-style', null, ['source' => $plain]));
    $none = (string) $h->engine->renderPreset('rich-text-style', null, ['source' => new FakeElement(903, 'fl_post', ['fl_simple_rich_text' => null])]);

    expect($x->query('//p')->length)->toBe(2)
        ->and(fl_rts_classes($x, '//p[2]'))->toBe(['first:mt-0', 'mt-[var(--fl-spacing-md)]'])
        ->and(trim(strip_tags($none)))->toBe('');
});
