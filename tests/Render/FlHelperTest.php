<?php

use celo4ever\fieldslibrary\render\HtmlAttributes;
use celo4ever\fieldslibrary\render\SiteReader;
use celo4ever\fieldslibrary\render\TrustedHtml;
use celo4ever\fieldslibrary\render\views\AssetView;
use celo4ever\fieldslibrary\tests\Render\Support\ArrayAssetSource;
use celo4ever\fieldslibrary\tests\Render\Support\RenderHarness;

require_once __DIR__ . '/support.php';

// The 'fl' helper (P3-CONTRACTS §2.4): attrs(), cls(), svg().

// Pre:  none
// Post: returns [helper, NodeClasses] of section 'vertical-none' in $mode, its content given a bg hover (asset
//       FL_RD_SECTION_HOVER_ASSET)
function fl_rd_section(string $mode, array $assets = []): array
{
    $h = RenderHarness::make(['assets' => new ArrayAssetSource($assets)]);
    $vars = $h->engine->context('section', null, ['mode' => $mode, 'settings' => fl_rd_section_hover($h)])['vars'];

    return [$vars['fl'], $vars['c']];
}

describe('fl.attrs', function () {
    it('merges node classes with static tokens, deduplicated, class first', function () {
        $h = RenderHarness::make();
        $vars = $h->engine->context('hero', $h->presets->byHandle('hero', 'full-screen'), ['mode' => 'site'])['vars'];
        $out = (string) $vars['fl']->attrs($vars['c'], 'section', ['class' => 'relative flex extra-token', 'id' => 'x']);

        expect($out)->toBe('class="data-[fl-media=video]:pb-15 ml-[50%] w-screen min-h-screen relative isolate flex justify-center items-center bg-cover bg-center bg-no-repeat -translate-x-1/2 extra-token" id="x"')
            ->and($vars['fl']->cls($vars['c'], 'section'))->toBe('data-[fl-media=video]:pb-15 ml-[50%] w-screen min-h-screen relative isolate flex justify-center items-center bg-cover bg-center bg-no-repeat -translate-x-1/2');
    });

    it('merges the node bg variables with a given style and adds data-fl-node in preview only', function () {
        [$fl, $c] = fl_rd_section('preview', [FL_RD_SECTION_HOVER_ASSET => new AssetView('/h.jpg')]);
        $preview = (string) $fl->attrs($c, 'content', ['style' => 'max-height: 0px;']);
        [$siteFl, $siteC] = fl_rd_section('site');
        $site = (string) $siteFl->attrs($siteC, 'content', ['style' => 'max-height: 0px;']);

        expect($preview)->toEndWith('style="--fl-bg-hover:url(&#039;/h.jpg&#039;); max-height: 0px;" data-fl-node="content" data-fl-static=""')
            ->and($site)->toContain('style="--fl-bg-hover:none; max-height: 0px;"')
            ->and($site)->not->toContain('data-fl-node');
    });

    it('keeps the position of class and style when the caller places them', function () {
        [$fl, $c] = fl_rd_section('site');

        expect((string) $fl->attrs(null, null, ['src' => '/a.jpg', 'alt' => '', 'width' => null, 'class' => 'block']))->toBe('src="/a.jpg" alt="" class="block"');
    });

    it('escapes values, renders booleans bare, skips null, false and empty class or style', function () {
        expect(HtmlAttributes::render(['class' => ' ', 'style' => '', 'title' => 'a "b" <c> & \'d\'', 'data-fl-faq-toggle' => true, 'hidden' => false, 'x' => null, 'aria' => ['label' => 'L']]))
            ->toBe('title="a &quot;b&quot; &lt;c&gt; &amp; &#039;d&#039;" data-fl-faq-toggle aria-label="L"');
    });

    it('renders template-only elements without a node', function () {
        [$fl] = fl_rd_section('preview');

        expect((string) $fl->attrs(null, null, ['class' => 'absolute inset-0']))->toBe('class="absolute inset-0"')
            ->and($fl->cls(null, 'x'))->toBe('');
    });
});

describe('fl.svg', function () {
    it('inlines an SVG asset with the node classes merged into its own class (K5)', function () {
        $h = RenderHarness::make();
        $vars = $h->engine->context('hero', $h->presets->byHandle('hero', 'split'), ['mode' => 'preview'])['vars'];
        $asset = new AssetView('/logo.svg', 'Logo', 361, 81, 'image', true, null, static fn (): string => '<?xml?><svg width="361" height="81" class="bi"><path d="M0"/></svg>');
        $out = (string) $vars['fl']->svg($vars['c'], 'image', $asset, ['class' => 'extra']);

        expect($out)->toBe('<?xml?><svg width="361" height="81" class="bi w-full h-auto relative rounded-[var(--fl-radius-lg)] object-contain object-center fl-role-media extra" data-fl-node="image" data-fl-static="bi extra"><path d="M0"/></svg>')
            ->and((string) $vars['fl']->svg($vars['c'], 'image', null))->toBe('');
    });

    it('adds a class attribute to an SVG without one', function () {
        expect(HtmlAttributes::onSvg('<svg viewBox="0 0 1 1"/>', ['class' => 'h-6']))->toBe('<svg viewBox="0 0 1 1" class="h-6"/>');
    });

    it('sanitizes raw SVG strings via Craft Html::svg() and drops scripts, event handlers and non-SVG strings', function () {
        [$fl, $c] = fl_rd_section('site');
        $dirty = '<svg viewBox="0 0 16 16" onload="alert(1)"><script>alert(1)</script><path d="M0" onclick="alert(2)"/></svg>';
        $out = (string) $fl->svg($c, 'content', $dirty);

        expect($out)->toContain('<svg')
            ->and($out)->toContain('<path d="M0"')
            ->and($out)->not->toContain('<script')
            ->and($out)->not->toContain('onload')
            ->and($out)->not->toContain('onclick')
            ->and((string) $fl->svg($c, 'content', 'not an svg <script>alert(1)</script>'))->toBe('')
            ->and((string) $fl->svg($c, 'content', '@app/nonexistent.svg'))->toBe('');
    });
});

describe('fl.link', function () {
    it('wraps a hard-coded href as a link view', function () {
        [$fl] = fl_rd_section('site');

        expect($fl->link('/')->url)->toBe('/')
            ->and($fl->link(''))->toBeNull();
    });
});

describe('fl.inline', function () {
    it('joins the paragraphs of a rich text Markup with line breaks, for a heading, and leaves other block Markup as it is', function () {
        $fl = RenderHarness::make()->engine->helper();

        expect((string) $fl->inline(new Twig\Markup("<p>Web for <strong>growing</strong></p>\n<p class=\"x\">teams</p>", 'UTF-8')))->toBe('Web for <strong>growing</strong><br>teams')
            ->and((string) $fl->inline(new Twig\Markup('<ul><li>a</li></ul>', 'UTF-8')))->toBe('<ul><li>a</li></ul>')
            ->and((string) $fl->inline(new Twig\Markup('<p>a</p><blockquote>b</blockquote>', 'UTF-8')))->toBe('<p>a</p><blockquote>b</blockquote>')
            ->and((string) $fl->inline(null))->toBe('');
    });

    it('keeps a title the renderer resolves as HTML through Craft\'s method call, and escapes plain strings that are not Markup', function () {
        $fl = RenderHarness::make()->engine->helper();
        // craft\helpers\Template::attribute() turns an argument of exactly Twig\Markup into its string; a subclass passes.
        $asCraftPasses = static fn (mixed $value): mixed => is_object($value) && get_class($value) === Twig\Markup::class ? (string) $value : $value;
        $title = SiteReader::richText(new Twig\Markup('<p>Web for <strong>growing</strong></p>', 'UTF-8'));

        expect($title)->toBeInstanceOf(TrustedHtml::class)
            ->and((string) $fl->inline($asCraftPasses($title)))->toBe('Web for <strong>growing</strong>')
            ->and((string) $fl->inline('Fish <b>&amp;</b> chips'))->toBe('Fish &lt;b&gt;&amp;&lt;/b&gt; chips')
            ->and((string) $fl->inline('<script>alert(1)</script>'))->toBe('&lt;script&gt;alert(1)&lt;/script&gt;')
            ->and((string) $fl->inlineIn('<img src=x onerror=alert(1)>', null, null))->toBe('&lt;img src=x onerror=alert(1)&gt;');
    });

    it('keeps bare <br> line breaks and pre-escaped entities from Twig nl2br while escaping attributes and raw tags', function () {
        $fl = RenderHarness::make()->engine->helper();
        $nl2br = "A new way to build<br />\nCraft CMS websites";
        $entities = "Design &amp; Build<br />\nCraft&#039;s &lt;b&gt;bold&lt;/b&gt;";

        expect((string) $fl->inline($nl2br))->toBe("A new way to build<br>\nCraft CMS websites")
            ->and((string) $fl->inlineIn($nl2br, null, null))->toBe("A new way to build<br>\nCraft CMS websites")
            ->and((string) $fl->inline($entities))->toBe("Design &amp; Build<br>\nCraft&#039;s &lt;b&gt;bold&lt;/b&gt;")
            ->and((string) $fl->inline('A & B'))->toBe('A &amp; B')
            ->and((string) $fl->inline('<br onload="alert(1)">'))->toBe('&lt;br onload=&quot;alert(1)&quot;&gt;')
            ->and((string) $fl->inline('<br/onerror=alert(1)>'))->toBe('&lt;br/onerror=alert(1)&gt;');

        $split = \celo4ever\fieldslibrary\render\HeadlineSplit::split((string) $fl->inline($nl2br), 'words');
        expect($split)->toContain('<br>')
            ->and($split)->not->toContain('&lt;br');
    });
});

describe('fl.siteGlobals', function () {
    it('gives the header and footer every page shows, the library\'s unless the settings name others', function () {
        $settings = static fn (mixed $globals): array => (new \celo4ever\fieldslibrary\models\Settings(['globals' => $globals]))->siteGlobals();

        expect(RenderHarness::make()->engine->helper()->siteGlobals())->toBe(['nav' => 'nav', 'footer' => 'footer'])
            ->and($settings(['nav' => 'home-nav', 'footer' => false]))->toBe(['nav' => 'home-nav', 'footer' => false])
            ->and($settings(['nav' => 'home-nav']))->toBe(['nav' => 'home-nav', 'footer' => 'footer'])
            ->and($settings(['nav' => '', 'footer' => 3, 'aside' => 'x']))->toBe(['nav' => 'nav', 'footer' => 'footer'])
            ->and($settings(false))->toBe(['nav' => 'nav', 'footer' => 'footer']);
    });
});

describe('fl.richText', function () {
    it('prints a rich text as the components do: HTML as it is, a plain text as escaped paragraphs, nothing for none', function () {
        $fl = RenderHarness::make()->engine->helper();

        expect((string) $fl->richText(new Twig\Markup('<h2>Why</h2><p>Because</p>', 'UTF-8')))->toBe('<h2>Why</h2><p>Because</p>')
            ->and((string) $fl->richText("First <b>line</b>\n\nSecond"))->toBe('<p>First &lt;b&gt;line&lt;/b&gt;</p><p>Second</p>')
            ->and((string) $fl->richText('  '))->toBe('')
            ->and((string) $fl->richText(null))->toBe('');
    });

    it('keeps the rich text the renderer resolves as HTML through Craft\'s method call, a plain text escaped once', function () {
        $fl = RenderHarness::make()->engine->helper();
        // craft\helpers\Template::attribute(): a template's method argument of exactly Twig\Markup becomes its string,
        // which fl.richText() reads as plain text; a subclass is passed as it is.
        $asCraftPasses = static fn (mixed $value): mixed => is_object($value) && get_class($value) === Twig\Markup::class ? (string) $value : $value;
        $field = SiteReader::richText(new Twig\Markup('<h2>Why</h2><p>Because</p>', 'UTF-8'));
        $plain = SiteReader::richText('First <b>line</b>');
        $preview = RenderHarness::make()->engine->renderWithNotes('rich-text-style', null, ['mode' => 'preview'])['html'] ?? '';

        expect($field)->toBeInstanceOf(TrustedHtml::class)
            ->and((string) $fl->richText($asCraftPasses($field)))->toBe('<h2>Why</h2><p>Because</p>')
            ->and((string) $fl->richText($asCraftPasses($plain)))->toBe('<p>First &lt;b&gt;line&lt;/b&gt;</p>')
            ->and($fl->richText($asCraftPasses($field)))->toBeInstanceOf(TrustedHtml::class)
            ->and($preview)->toContain('<h2')->not->toContain('&lt;h2&gt;');
    });
});
