<?php

use celo4ever\fieldslibrary\animation\Snippet;

// An animation pasted from a design tool (docs/specs/ANIMATIONS.md): HTML and its CSS, kept only as the sanitizer writes
// them back. Nothing that runs, links or loads from outside passes; the scene's own colours are listed for the Brand.

// Pre:  none
// Post: returns the artifact's palette scene, HTML and its <style>, as Claude Design gives it
function fl_an_pchip(): string
{
    return (string) file_get_contents(dirname(__DIR__) . '/fixtures/animation/pchip.html');
}

describe('the artifact\'s palette scene', function () {
    it('passes whole: its ten chips with their stagger index, its rules and its keyframes', function () {
        $parsed = Snippet::parse(fl_an_pchip());

        expect(substr_count($parsed['html'], '<span class="pchip" style="--i: '))->toBe(10)
            ->and($parsed['html'])->toContain('<div class="viz" aria-hidden="true">')
            ->and($parsed['html'])->toContain('<span class="pchip" style="--i: 9"><b>form</b>Formulario</span>')
            ->and($parsed['css'])->toContain('@keyframes pchip {')
            ->and($parsed['css'])->toContain('animation-delay: calc(var(--i) * .6s);')
            ->and($parsed['css'])->toContain('.pchip b {')
            ->and($parsed['css'])->toContain('@media (prefers-reduced-motion: reduce) {');
    });

    it('turns its page root into the scene\'s root, drops its dark theme and lists its colours with their values', function () {
        $parsed = Snippet::parse(fl_an_pchip());

        expect($parsed['css'])->toContain(".fl-scene { --panel: #FFFFFF;")
            ->and($parsed['css'])->not->toContain(':root')
            ->and($parsed['css'])->not->toContain(':host')
            ->and($parsed['css'])->not->toContain('prefers-color-scheme')
            ->and($parsed['css'])->not->toContain('data-theme')
            ->and($parsed['colors'])->toBe([
                ['var' => '--panel', 'value' => '#FFFFFF'],
                ['var' => '--line', 'value' => '#D9DEE8'],
                ['var' => '--struct', 'value' => '#2E55F5'],
                ['var' => '--struct-soft', 'value' => '#E2E8FF'],
            ])
            ->and($parsed['removed'])->toBe(['dark-theme']);
    });

    it('reads back what it wrote the same', function () {
        $once = Snippet::parse(fl_an_pchip());
        $twice = Snippet::parse($once['html'] . "\n<style>\n" . $once['css'] . "\n</style>");

        expect($twice['html'])->toBe($once['html'])
            ->and($twice['css'])->toBe($once['css'])
            ->and($twice['colors'])->toBe($once['colors']);
    });
});

describe('HTML', function () {
    it('removes what runs or links, with its content, and says so', function () {
        $parsed = Snippet::parse('<div class="a" onclick="steal()"><script>steal()</script><iframe src="https://e.test"></iframe><img src="https://e.test/x.png" alt="x"><a href="javascript:steal()" class="l">Link</a><form><input name="q"></form><b>kept</b></div>');

        expect($parsed['html'])->toBe('<div class="a"><span class="l">Link</span><b>kept</b></div>')
            ->and($parsed['removed'])->toBe(['event', 'script', 'frame', 'media', 'link', 'form']);
    });

    it('keeps a page\'s other containers as boxes and its inline elements as text, with their classes', function () {
        $parsed = Snippet::parse('<section class="s"><article class="c"><button class="b" type="button">Go</button><label class="t">Name</label></article></section>');

        expect($parsed['html'])->toBe('<div class="s"><div class="c"><span class="b">Go</span><span class="t">Name</span></div></div>');
    });

    it('keeps an inline SVG\'s shapes and drawing attributes, and no event', function () {
        $parsed = Snippet::parse('<svg viewBox="0 0 16 16" class="ico" onload="steal()"><path d="M5 3.5l7 4.5" stroke="currentColor" stroke-width="2"/><circle cx="8" cy="8" r="2" fill="none"/></svg>');

        expect($parsed['html'])->toBe('<svg viewBox="0 0 16 16" class="ico"><path d="M5 3.5l7 4.5" stroke="currentColor" stroke-width="2"></path><circle cx="8" cy="8" r="2" fill="none"></circle></svg>')
            ->and($parsed['removed'])->toBe(['event']);
    });

    it('escapes text and attribute values, and keeps a style attribute\'s safe declarations only', function () {
        $parsed = Snippet::parse('<p class="a&quot;b" style="--i:2; color: red; background: url(https://e.test/x.png); behavior: url(x.htc)">1 &lt; 2 &amp; &quot;3&quot;</p>');

        expect($parsed['html'])->toBe('<p class="a&quot;b" style="--i: 2; color: red">1 &lt; 2 &amp; "3"</p>')
            ->and($parsed['removed'])->toBe(['external', 'script']);
    });
});

describe('the report', function () {
    it('names what it leaves out by the contract\'s codes, each once, whatever the element, attribute or rule', function () {
        $parsed = Snippet::parse('<div class="a" onclick="x()" onmouseover="y()"><script>x()</script><noscript>x</noscript><iframe></iframe><object></object><img src="x.png"><video></video><canvas></canvas><form><input></form><a href="/x">x</a><link rel="stylesheet" href="x.css"><meta charset="utf-8"><math></math><marquee>x</marquee></div><style>@import "x.css"; @charset "utf-8"; .a { background: url(x.png); }</style>');

        expect($parsed['removed'])->toBe(['event', 'script', 'frame', 'media', 'form', 'link', 'external', 'page', 'unknown', 'at-rule'])
            ->and(array_diff($parsed['removed'], Snippet::ISSUES))->toBe([]);
    });

    it('says the dark theme, the unused CSS, a nested block, a host rule and an attribute\'s !important, each by its code', function () {
        $parsed = Snippet::parse('<div class="a" style="color: red !important"></div><style>@media (prefers-color-scheme: dark) { .a { color: blue; } } .gone { color: red; } :host { contain: none; } @media a { @media b { @media c { @media d { .a { gap: 1px; } } } } } .a { gap: 2px; }</style>');

        expect($parsed['removed'])->toBe(['important', 'dark-theme', 'host', 'nesting', 'unused'])
            ->and(Snippet::ISSUES)->toBe(['script', 'event', 'frame', 'media', 'form', 'link', 'external', 'page', 'at-rule', 'host', 'important', 'nesting', 'smil', 'reuse', 'part-motion', 'font', 'unknown', 'unused', 'dark-theme']);
    });
});

describe('SVG, from the allowlist Craft applies to uploaded SVGs', function () {
    it('keeps its references to ids of its own: a clip path, a mask, a gradient, a filter and a text path', function () {
        $svg = '<svg viewBox="0 0 10 10"><defs><clipPath id="c" clipPathUnits="userSpaceOnUse"><rect width="10" height="10"></rect></clipPath><linearGradient id="g" x1="0" x2="1"><stop offset="0" stop-color="#fff"></stop></linearGradient><mask id="m"><rect width="10" height="10" fill="#fff"></rect></mask><filter id="f"><feGaussianBlur stdDeviation="1"></feGaussianBlur></filter></defs><g clip-path="url(#c)" mask="url(#m)" filter="url(#f)"><rect id="r" width="10" height="10" fill="url(#g)"></rect><path id="line" d="M0 5h10"></path><text><textPath href="#line">Go</textPath></text></g></svg>';
        $parsed = Snippet::parse($svg . '<style>#r { clip-path: url(#c); stroke: url("#g"); }</style>');

        expect($parsed['html'])->toBe($svg)
            ->and($parsed['css'])->toBe('#r { clip-path: url(#c); stroke: url("#g"); }')
            ->and($parsed['removed'])->toBe([]);
    });

    it('refuses a reference out of the scene, in an attribute, a link or its CSS', function () {
        $parsed = Snippet::parse('<svg viewBox="0 0 10 10"><text><textPath href="other.svg#x">a</textPath><textPath xlink:href="javascript:alert(1)">b</textPath></text><rect width="1" height="1" fill="url(https://e.test/x.svg#a)" style="clip-path: url(https://e.test/c.svg#c); opacity: .5"></rect><rect id="ok" width="2" height="2" mask="url(#ok) url(x.svg)"></rect></svg><style>#ok { fill: url(https://e.test/p.svg#p); stroke: red; }</style>');

        expect($parsed['html'])->toBe('<svg viewBox="0 0 10 10"><text><textPath>a</textPath><textPath>b</textPath></text><rect width="1" height="1" style="opacity: .5"></rect><rect id="ok" width="2" height="2"></rect></svg>')
            ->and($parsed['css'])->toBe('#ok { stroke: red; }')
            ->and($parsed['removed'])->toBe(['external']);
    });

    it('leaves out what the contract does not draw, SVG animations, images and fonts, keeps a link\'s drawing without it, and says each once', function () {
        $parsed = Snippet::parse('<svg viewBox="0 0 10 10"><rect width="1" height="1"><animate attributeName="x" values="0;5" dur="1s"></animate><set attributeName="fill" to="red"></set></rect><animateTransform attributeName="transform" type="rotate"></animateTransform><a href="https://e.test"><text>Go</text></a><image href="https://e.test/x.png"></image><foreignObject><div>x</div></foreignObject><font></font></svg>');

        expect($parsed['html'])->toBe('<svg viewBox="0 0 10 10"><rect width="1" height="1"></rect><text>Go</text></svg>')
            ->and($parsed['removed'])->toBe(['smil', 'link', 'media', 'unknown', 'font']);
    });

    it('keeps an id it can write as one word, on SVG and HTML alike', function () {
        $parsed = Snippet::parse('<div id="box" class="a"><span id="bad id">x</span><span id="1st">y</span></div>');

        expect($parsed['html'])->toBe('<div id="box" class="a"><span>x</span><span>y</span></div>');
    });
});

describe('CSS', function () {
    it('removes what loads from outside: @import, @font-face and every url(), and expression()', function () {
        $parsed = Snippet::parse('<div class="a"></div><style>@import url(https://e.test/x.css); @font-face { font-family: X; src: url(x.woff2); } .a { background: url(https://e.test/x.png) no-repeat; color: expression(alert(1)); width: 10px; }</style>');

        expect($parsed['css'])->toBe(".a { width: 10px; }")
            ->and($parsed['removed'])->toBe(['external', 'script']);
    });

    it('keeps @keyframes, @media and @supports, and drops any other at-rule', function () {
        $parsed = Snippet::parse('<div class="a" style="animation: spin 1s"></div><style>@charset "utf-8"; @supports (display: grid) { .a { display: grid; } } @media (min-width: 600px) { .a { gap: 4px; } } @-webkit-keyframes spin { to { transform: rotate(1turn); } } @page { margin: 0; }</style>');

        expect($parsed['css'])->toBe("@supports (display: grid) {\n.a { display: grid; }\n}\n@media (min-width: 600px) {\n.a { gap: 4px; }\n}\n@-webkit-keyframes spin {\nto { transform: rotate(1turn); }\n}")
            ->and($parsed['removed'])->toBe(['at-rule']);
    });

    it('turns the page\'s root, html and body into the scene\'s root, and refuses a selector that could leave its block', function () {
        $parsed = Snippet::parse('<div class="a"></div><div class="b"></div><div class="c"></div><style>html, body { margin: 0; } :root { --x: 1px; } .a } .b { color: red; } .c { color: blue; padding: var(--x); }</style>');

        expect($parsed['css'])->toContain(".fl-scene, .fl-scene { margin: 0; }")
            ->and($parsed['css'])->toContain(".fl-scene { --x: 1px; }")
            ->and($parsed['css'])->toContain(".c { color: blue; padding: var(--x); }")
            ->and($parsed['css'])->not->toContain('red');
    });

    it('lists the root\'s colour variables only, in order, whatever the colour\'s notation', function () {
        $parsed = Snippet::parse('<div class="a"></div><style>:root { --a: #fff; --b: rgb(0 0 0 / .5); --gap: 8px; --c: hsl(220 80% 50%); --font: Inter, sans-serif; } .a { --d: #000; color: var(--a); background: var(--b); gap: var(--gap); border-color: var(--c); font-family: var(--font); outline-color: var(--d); }</style>');

        expect(array_column($parsed['colors'], 'var'))->toBe(['--a', '--b', '--c']);
    });
});

describe('the stored value and the capsule', function () {
    it('keeps a colour\'s Brand choice while the variable is there, and nothing for an empty paste', function () {
        $parsed = Snippet::parse(fl_an_pchip());
        $value = Snippet::value(['html' => $parsed['html'], 'css' => $parsed['css'], 'colors' => [['var' => '--struct', 'brand' => 'primary-600'], ['var' => '--gone', 'brand' => 'neutral-200']], 'label' => '  The palette lights up  ']);

        expect($value['schema'])->toBe(Snippet::SCHEMA)
            ->and(array_column($value['colors'], 'brand', 'var'))->toBe(['--panel' => null, '--line' => null, '--struct' => 'primary-600', '--struct-soft' => null])
            ->and($value['label'])->toBe('The palette lights up')
            ->and(Snippet::value(['html' => '   ', 'css' => '.a { color: red; }']))->toBeNull()
            ->and(Snippet::value(['html' => '<script>x()</script>', 'css' => '']))->toBeNull();
    });

    it('writes the capsule\'s own rules first, then the scene\'s, then each Brand colour over its variable', function () {
        $value = Snippet::value(['html' => '<div class="a"></div>', 'css' => ':root { --struct: #2E55F5; } .a { color: var(--struct); }', 'colors' => [['var' => '--struct', 'brand' => 'primary-600']]]);
        $css = Snippet::capsuleCss($value, static fn (string $slug): ?string => $slug === 'primary-600' ? '--fl-primary-600' : null);

        expect($css)->toStartWith(Snippet::CAPSULE_CSS)
            ->and($css)->toContain(".a { color: var(--struct); }")
            ->and($css)->toEndWith("@layer fl-capsule {\n.fl-scene { --struct: var(--fl-primary-600) !important; }\n}")
            ->and(Snippet::capsuleCss(['css' => '', 'colors' => [['var' => '--x;} * {display:none', 'brand' => 'primary-600']]], static fn (): string => '--fl-primary-600'))->toBe(Snippet::CAPSULE_CSS)
            ->and(Snippet::sceneHtml($value))->toBe('<div class="fl-scene"><div class="a"></div></div>')
            ->and(Snippet::capsuleCss($value, static fn (): ?string => null))->not->toContain('--fl-primary-600')
            ->and(Snippet::CAPSULE_CSS)->toContain('contain: layout paint')
            ->and(Snippet::CAPSULE_CSS)->toContain(':host([data-fl-animation="paused"]) *')
            ->and(Snippet::CAPSULE_CSS)->not->toContain('<');
    });

    it('stills the scene while the runtime marks it paused, and for a reader who asks for less motion until they play it, from a cascade layer declared first', function () {
        expect(Snippet::CAPSULE_CSS)->toStartWith('@layer fl-capsule {')
            ->and(Snippet::CAPSULE_CSS)->toEndWith('}')
            ->and(Snippet::CAPSULE_CSS)->toContain(':host([data-fl-animation="paused"]) *, :host([data-fl-animation="paused"]) *::before, :host([data-fl-animation="paused"]) *::after { animation-play-state: paused !important; }')
            ->and(Snippet::CAPSULE_CSS)->toContain('@media (prefers-reduced-motion: reduce) {')
            ->and(Snippet::CAPSULE_CSS)->toContain(':host(:not([data-fl-animation="playing"])) *');
    });
});

describe('its size', function () {
    it('reads nothing of a paste that keeps more than its limit, or holds twice it, and says which and how big', function () {
        $scene = Snippet::parse('<div class="a">' . str_repeat('x', Snippet::MAX_BYTES) . '</div>');
        $paste = Snippet::parse('<div class="a">x</div><!--' . str_repeat(' ', 2 * Snippet::MAX_BYTES) . '-->');

        expect($scene)->toBe(['html' => '', 'css' => '', 'colors' => [], 'removed' => [], 'tooLong' => ['what' => 'scene', 'bytes' => Snippet::MAX_BYTES + 21, 'limit' => Snippet::MAX_BYTES]])
            ->and($paste['tooLong'])->toBe(['what' => 'paste', 'bytes' => 2 * Snippet::MAX_BYTES + 29, 'limit' => 2 * Snippet::MAX_BYTES])
            ->and(Snippet::parse('<div class="a">x</div><!--' . str_repeat(' ', Snippet::MAX_BYTES) . '-->'))->toMatchArray(['html' => '<div class="a">x</div>', 'tooLong' => null]);
    });
});

describe('how a scene is written back', function () {
    it('writes each rule on a line of its own and each block\'s rules after it, with no indentation', function () {
        $parsed = Snippet::parse('<div class="a" style="animation: k 1s"></div><style>.a{color:red;gap:4px} @media (min-width: 600px) { .a { gap: 8px } } @keyframes k { 0%, 50% { opacity: 0 } to { opacity: 1 } }</style>');

        expect($parsed['css'])->toBe(".a { color: red; gap: 4px; }\n@media (min-width: 600px) {\n.a { gap: 8px; }\n}\n@keyframes k {\n0%, 50% { opacity: 0; }\nto { opacity: 1; }\n}");
    });

    it('turns the indentation between elements into one line break, and keeps a space between words', function () {
        $parsed = Snippet::parse("<div class=\"a\">\n      <span>one</span> <span>two</span>\n      <svg viewBox=\"0 0 4 4\">\n        <rect width=\"4\" height=\"4\"/>\n      </svg>\n    </div>");

        expect($parsed['html'])->toBe("<div class=\"a\">\n<span>one</span> <span>two</span>\n<svg viewBox=\"0 0 4 4\">\n<rect width=\"4\" height=\"4\"></rect>\n</svg>\n</div>");
    });
});

describe('the CSS a scene uses', function () {
    it('keeps only the custom properties the scene reads, through each other too, so it lists only its own colours', function () {
        $parsed = Snippet::parse('<div class="a" style="background: var(--inline)"></div><style>:root { --used: #F00; --unused: #0F0; --chain: var(--deep); --deep: #00F; --inline: #FFF; --alone: 4px; } .a { color: var(--used); border-color: var(--chain); }</style>');

        expect($parsed['css'])->toBe(".fl-scene { --used: #F00; --chain: var(--deep); --deep: #00F; --inline: #FFF; }\n.a { color: var(--used); border-color: var(--chain); }")
            ->and(array_column($parsed['colors'], 'var'))->toBe(['--used', '--deep', '--inline'])
            ->and($parsed['removed'])->toBe(['unused']);
    });

    it('keeps of a page\'s whole style sheet only the rules and keyframes its scene uses, and says so', function () {
        $others = '';
        for ($n = 0; $n < 300; $n++) {
            $others .= ".scene{$n} .item{$n} { color: red; animation: move{$n} 2s infinite; } @keyframes move{$n} { to { opacity: 0; } } @media (min-width: {$n}px) { .scene{$n} { gap: 4px; } }\n";
        }
        $alone = Snippet::parse(fl_an_pchip());
        $withPage = Snippet::parse(str_replace('</style>', $others . '</style>', fl_an_pchip()));

        expect($withPage['css'])->toBe($alone['css'])
            ->and($withPage['html'])->toBe($alone['html'])
            ->and($withPage['colors'])->toBe($alone['colors'])
            ->and($withPage['removed'])->toBe(['dark-theme', 'unused'])
            ->and($alone['removed'])->not->toContain('unused CSS');
    });

    it('tests a rule by its element, whatever state or part it styles, and keeps one it cannot test', function () {
        $parsed = Snippet::parse('<div class="card"><span class="dot"></span></div><style>.card:hover .dot { color: red; } .dot::before { content: ""; } .card > :focus-visible { outline: 0; } .gone:hover { color: red; } .card:has(.dot) { gap: 1px; } .card:unknown-thing { gap: 2px; } * { box-sizing: border-box; } :root { --ink: #000; }</style>');

        expect($parsed['css'])->toBe(".card:hover .dot { color: red; }\n.dot::before { content: \"\"; }\n.card > :focus-visible { outline: 0; }\n.card:has(.dot) { gap: 1px; }\n.card:unknown-thing { gap: 2px; }\n* { box-sizing: border-box; }");
    });

    it('keeps a keyframes block a kept rule or a style attribute names, a media block only while it keeps a rule', function () {
        $parsed = Snippet::parse('<div class="a" style="animation: spin 1s linear infinite"></div><style>.a { animation-name: fade, grow; } @keyframes fade { to { opacity: 0; } } @keyframes grow { to { scale: 2; } } @keyframes spin { to { rotate: 1turn; } } @keyframes unused { to { opacity: 1; } } @media (min-width: 600px) { .gone { color: red; } } @media (min-width: 900px) { .a { gap: 2px; } @keyframes inner { to { opacity: 0; } } }</style>');

        expect($parsed['css'])->toContain('@keyframes fade {')
            ->and($parsed['css'])->toContain('@keyframes grow {')
            ->and($parsed['css'])->toContain('@keyframes spin {')
            ->and($parsed['css'])->toContain('@media (min-width: 900px) {')
            ->and($parsed['css'])->not->toContain('unused')
            ->and($parsed['css'])->not->toContain('inner')
            ->and($parsed['css'])->not->toContain('600px');
    });

    it('trims a long style sheet in linear time', function () {
        $html = str_repeat('<div class="row"><span class="cell"></span></div>', 1000);
        $css = '';
        for ($n = 0; $n < 2000; $n++) {
            $css .= ".x{$n} .y{$n} { color: red; }\n";
        }
        $start = microtime(true);
        $parsed = Snippet::parse("{$html}<style>{$css} .row .cell { color: blue; }</style>");

        expect($parsed['css'])->toBe(".row .cell { color: blue; }")
            ->and(microtime(true) - $start)->toBeLessThan(2.0);
    });
});

describe('what keeps a scene in its capsule (the security review of 2026-11-26)', function () {
    it('refuses a selector that names the capsule\'s host, which could undo its containment or its pause', function () {
        $parsed = Snippet::parse('<div class="o">Session expired</div><style>:host { contain: none; } :HOST(.x) .o { color: red; } :host-context(body) .o { color: red; } .o { position: fixed; inset: 0; }</style>');

        expect($parsed['css'])->toBe(".o { position: fixed; inset: 0; }")
            ->and($parsed['removed'])->toBe(['host']);
    });

    it('keeps a rule\'s !important, which the capsule\'s layer outranks, and writes none in a style attribute, which a layer cannot', function () {
        $parsed = Snippet::parse('<div class="a" style="animation-play-state: running !important; color: red"></div><style>.a { animation-play-state: running!important; opacity: .5 ! IMPORTANT; } .b { color: red !important blue; }</style>');

        expect($parsed['html'])->toBe('<div class="a" style="animation-play-state: running; color: red"></div>')
            ->and($parsed['css'])->toBe(".a { animation-play-state: running !important; opacity: .5 !important; }")
            ->and($parsed['removed'])->toBe(['important']);
    });

    it('refuses a layer of the scene\'s that would join the capsule\'s, and keeps its others', function () {
        $parsed = Snippet::parse('<div class="a"></div><style>@layer fl-capsule { .a { color: red; } } @layer base, fl-x { .a { gap: 1px; } } @layer scene { .a { color: blue; } }</style>');

        expect($parsed['css'])->toBe("@layer scene {\n.a { color: blue; }\n}")
            ->and($parsed['removed'])->toBe(['at-rule']);
    });

    it('reads at-rules three deep at most, and a paste of thousands nested in linear time', function () {
        $three = Snippet::parse('<div class="a" style="animation: k 1s"></div><style>@media (min-width: 1px) { @supports (display: grid) { @keyframes k { to { opacity: 0; } } @media (min-width: 2px) { @media print { .a { color: red; } } } } }</style>');
        $start = microtime(true);
        $deep = Snippet::parse('<div>x</div><style>' . str_repeat('@media a{', 8000) . 'x{a:b}' . str_repeat('}', 8000) . '</style>');

        expect($three['css'])->toContain('@keyframes k {')
            ->and($three['css'])->not->toContain('print')
            ->and($three['removed'])->toBe(['nesting'])
            ->and($deep['removed'])->toBe(['nesting'])
            ->and(microtime(true) - $start)->toBeLessThan(1.0);
    });

    it('refuses what an engine could load from outside, src() and element(), and ends the sheet where a comment never closes', function () {
        $parsed = Snippet::parse('<div class="a"></div><style>.a { background-image: src("https://e.test/t.png"); background: -moz-element(#nav); width: 1px /* ; color: red; } .b { height: 2px; }</style>');

        expect($parsed['css'])->toBe(".a { width: 1px; }")
            ->and($parsed['removed'])->toBe(['external']);
    });
});

describe('the second security review (2026-11-26)', function () {
    it('tests a rule by its last element only, so a deep selector over a deep tree reads in linear time', function () {
        $deep = str_repeat('<div>', 500) . 'x' . str_repeat('</div>', 500);
        $kept = str_repeat('<div>', 45) . 'x' . str_repeat('</div>', 45) . '<span class="a">' . str_repeat('<div>', 7) . str_repeat('</div>', 7) . '</span>';
        $start = microtime(true);
        $one = Snippet::parse("{$deep}<style>.nomatch div div div { color: red; }</style>");
        $two = Snippet::parse("{$kept}<style>.a div div div div div div div { color: red; } .a:is(:not(.b)) div { gap: 1px; }</style>");

        expect(microtime(true) - $start)->toBeLessThan(1.0)
            ->and($two['css'])->toBe(".a div div div div div div div { color: red; }\n.a:is(:not(.b)) div { gap: 1px; }");
    });

    it('reads a stored scene back without trimming it again', function () {
        $value = Snippet::value(['html' => '<div class="a"></div>', 'css' => '.gone { color: red; } .a { gap: 1px; }'], false);

        expect($value['css'])->toBe(".gone { color: red; }\n.a { gap: 1px; }")
            ->and(Snippet::value(['html' => '<div class="a"></div>', 'css' => '.gone { color: red; } .a { gap: 1px; }'])['css'])->toBe('.a { gap: 1px; }');
    });

    it('leaves out SVG copies, use and markers, whose copies of copies can freeze a page', function () {
        $parsed = Snippet::parse('<svg viewBox="0 0 4 4"><defs><marker id="m"><path d="M0 0" marker-mid="url(#m)"></path></marker><symbol id="s"><rect width="1" height="1"></rect></symbol></defs><use href="#s"></use><polyline class="p" points="0,0 1,1" marker-mid="url(#m)" style="marker-end: url(#m); opacity: .5"></polyline></svg><style>.p { marker: url(#m); stroke: red; }</style>');

        expect($parsed['html'])->toBe('<svg viewBox="0 0 4 4"><defs><symbol id="s"><rect width="1" height="1"></rect></symbol></defs><polyline class="p" points="0,0 1,1" style="opacity: .5"></polyline></svg>')
            ->and($parsed['css'])->toBe('.p { stroke: red; }')
            ->and($parsed['removed'])->toBe(['reuse']);
    });

    it('refuses a selector or an at-rule\'s condition nested more than eight deep', function () {
        $parsed = Snippet::parse('<div class="x"></div><style>' . str_repeat(':is(', 20) . '.x' . str_repeat(')', 20) . ' { color: red; } .x:is(:not(.y)) { gap: 1px; } @media ' . str_repeat('(', 12) . 'min-width: 1px' . str_repeat(')', 12) . ' { .x { gap: 2px; } }</style>');

        expect($parsed['css'])->toBe('.x:is(:not(.y)) { gap: 1px; }')
            ->and($parsed['removed'])->toBe(['nesting']);
    });

    it('leaves out motion on a part the pause cannot stop, ::marker, ::first-letter and the like, and keeps the part\'s look', function () {
        $parsed = Snippet::parse('<ul><li class="x">a</li></ul><style>li::marker { animation: blink 1s infinite; color: red; } .x::first-letter { animation-name: blink; } .x:first-line { animation-duration: 1s; font-weight: 700; } .x::before { content: ""; animation: blink 1s; } @keyframes blink { 50% { opacity: 0; } }</style>');

        expect($parsed['css'])->toBe("li::marker { color: red; }\n.x:first-line { font-weight: 700; }\n.x::before { content: \"\"; animation: blink 1s; }\n@keyframes blink {\n50% { opacity: 0; }\n}")
            ->and($parsed['removed'])->toBe(['part-motion']);
    });

    it('keeps no focus stop, role or namespaced attribute in its SVG, which the capsule hides', function () {
        $parsed = Snippet::parse('<svg viewBox="0 0 4 4" tabindex="1" role="img" xml:space="preserve" xmlns:xlink="http://www.w3.org/1999/xlink"><rect xml:id="a" xlink:title="t" width="1" height="1"></rect></svg>');

        expect($parsed['html'])->toBe('<svg viewBox="0 0 4 4"><rect width="1" height="1"></rect></svg>');
    });

    it('writes the Brand\'s colours in the capsule\'s layer, !important, so a scene\'s own !important cannot keep its colour', function () {
        $value = Snippet::value(['html' => '<div class="a"></div>', 'css' => ':root { --c: #000 !important; } .a { color: var(--c); }', 'colors' => [['var' => '--c', 'brand' => 'primary-600']]]);

        expect(Snippet::capsuleCss($value, static fn (): string => '--fl-primary-600'))->toEndWith("@layer fl-capsule {\n.fl-scene { --c: var(--fl-primary-600) !important; }\n}");
    });
});

describe('what the capsule wraps', function () {
    it('lets nothing close the style element or the template the scene is written in', function () {
        // As in a browser, the HTML parser ends a <style> at its first </style>, a CSS string's included: what follows
        // is text, escaped, or markup, sanitized.
        $parsed = Snippet::parse('<div class="a">&lt;/template&gt;&lt;script&gt;x()&lt;/script&gt;</div><style>.a::before { content: "</style><script>x()</script>"; color: red; } .b</style><script>x()</script><style> { color: blue; } .c[title="</style>"] { color: green; }</style>');

        expect($parsed['html'])->toStartWith('<div class="a">&lt;/template&gt;&lt;script&gt;x()&lt;/script&gt;</div>')
            ->and($parsed['html'])->not->toMatch('/<\/?(?:script|style|template)/i')
            ->and($parsed['css'])->not->toContain('<');
    });
});
