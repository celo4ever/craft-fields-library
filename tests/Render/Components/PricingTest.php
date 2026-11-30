<?php

use celo4ever\fieldslibrary\tests\Render\Support\FakeElement;
use celo4ever\fieldslibrary\tests\Render\Support\FakeLink;
use celo4ever\fieldslibrary\tests\Render\Support\FakeQuery;
use celo4ever\fieldslibrary\tests\Render\Support\RenderHarness;

require_once dirname(__DIR__) . '/support.php';

// The Pricing templates (src/components/pricing/templates/): the featured plan through its own nodes, the features
// not included, the billing switch and its price hooks (resources/runtime/HOOKS.md §13), the yearly preview state,
// and the comparison table's headers.

const FL_RC_PRICING_CARDS = ['featured', 'detailed', 'monthly-yearly'];

// Pre:  $plans lists fl_pricing_plan blocks; $fields adds or replaces module fields
// Post: returns an fl_pricing_module block holding $plans, styled by preset $uid
function fl_rc_pricing_block(string $uid, array $plans, array $fields = []): FakeElement
{
    return new FakeElement(91, 'fl_pricing_module', $fields + [
        'fl_pricing_dropdown' => $uid,
        'fl_section_titles' => fl_rd_block(['fl_title_field' => fl_rd_block(['fl_inline_text' => fl_rd_inline('Plans')])]),
        'fl_pricing_plans' => new FakeQuery($plans),
        'monthlyLabel' => null,
        'yearlyLabel' => null,
        'yearlyNote' => null,
    ]);
}

// Pre:  $features lists [label, value, excluded, group]; $fields adds or replaces plan fields
// Post: returns one fl_pricing_plan block
function fl_rc_pricing_plan(string $name, array $features = [], array $fields = []): FakeElement
{
    return new FakeElement(null, 'fl_pricing_plan', $fields + [
        'planName' => $name, 'badge' => null, 'featured' => false, 'planDescription' => null,
        'price' => '$9', 'period' => '/month', 'yearlyPrice' => null, 'yearlyPeriod' => null,
        'fl_pricing_features' => new FakeQuery(array_map(static fn (array $f): FakeElement => new FakeElement(null, 'fl_pricing_feature', [
            'label' => $f[0], 'featureValue' => $f[1] ?? null, 'excluded' => $f[2] ?? false, 'featureGroup' => $f[3] ?? null,
        ]), $features)),
        'fl_link' => null,
    ]);
}

// Pre:  $x holds one rendered pricing block
// Post: returns the text of each element of node $id, in order (preview mode)
function fl_rc_pricing_texts(DOMXPath $x, string $id): array
{
    $texts = [];
    foreach ($x->query("//*[@data-fl-node='{$id}']") as $node) {
        $texts[] = trim(preg_replace('/\s+/', ' ', $node->textContent));
    }

    return $texts;
}

describe('pricing cards in preview mode', function () {
    it('renders the featured plan through its own nodes and the others through the card\'s', function (string $handle) {
        $h = RenderHarness::make();
        $html = (string) $h->engine->renderPreset('pricing', $h->presets->byHandle('pricing', $handle), ['mode' => 'preview']);
        $x = fl_rd_dom($html);

        expect(fl_rc_pricing_texts($x, 'name'))->toBe(['Solo', 'Agency'])
            ->and(fl_rc_pricing_texts($x, 'featuredName'))->toBe(['Team'])
            ->and(fl_rc_pricing_texts($x, 'featuredBadge'))->toBe(['Most popular'])
            ->and(fl_rc_pricing_texts($x, 'badge'))->toBe([])
            ->and($x->query('//div[@data-fl-node="plans"]/div')->length)->toBe(3)
            ->and($x->query('//div[@data-fl-node="plans"]/div[2]')->item(0)->getAttribute('data-fl-node'))->toBe('featuredCard')
            ->and($x->query('//div[@data-fl-node="featuredCard"]//a[@data-fl-node="featuredButton"]')->item(0)?->textContent)->toContain('Start with Team')
            ->and($html)->not->toContain('<script')
            ->and($html)->not->toContain('<style');
    })->with(FL_RC_PRICING_CARDS);

    it('draws a feature not included as a dash named for a screen reader, and an included one as a check', function () {
        $h = RenderHarness::make();
        $x = fl_rd_dom((string) $h->engine->renderPreset('pricing', $h->presets->byHandle('pricing', 'featured'), ['mode' => 'preview']));
        $solo = $x->query('//div[@data-fl-node="card"]')->item(0);

        expect(array_map(static fn (DOMElement $li): string => $li->getAttribute('data-fl-node'), iterator_to_array($x->query('.//ul[@role="list"]/li', $solo))))->toBe(['feature', 'feature', 'excludedFeature', 'excludedFeature', 'feature'])
            ->and(trim(preg_replace('/\s+/', ' ', $x->query('.//li[@data-fl-node="excludedFeature"]', $solo)->item(0)->textContent)))->toBe('Figma imports (Not included)')
            ->and($x->query('.//li[@data-fl-node="excludedFeature"]/span/span[@class="sr-only"]', $solo)->length)->toBe(2)
            ->and($x->query('.//li/svg[@aria-hidden="true"]', $solo)->length)->toBe(5)
            ->and($x->query('.//li[@data-fl-node="feature"]/span[@data-fl-node="featureValue"]', $solo)->item(0)?->textContent)->toBe('1');
    });

    it('leaves the switch, the yearly rows and the price hooks out where the preset hides the switch', function (string $handle) {
        $h = RenderHarness::make();
        $x = fl_rd_dom((string) $h->engine->renderPreset('pricing', $h->presets->byHandle('pricing', $handle), ['mode' => 'preview']));

        expect($x->query('//*[@data-fl-pricing] | //*[@data-fl-pricing-switch] | //*[@data-fl-pricing-price] | //*[@data-fl-node="yearlyPricing"]')->length)->toBe(0)
            ->and(fl_rc_pricing_texts($x, 'price'))->toBe(['$9', 'Custom'])
            ->and($x->query('//div[@data-fl-node="pricing" and @hidden]')->length)->toBe(0);
    })->with(['featured', 'detailed']);

    it('renders the switch hidden for the runtime, monthly pressed, and a yearly row only for a plan with a yearly price', function () {
        $h = RenderHarness::make();
        $x = fl_rd_dom((string) $h->engine->renderPreset('pricing', $h->presets->byHandle('pricing', 'monthly-yearly'), ['mode' => 'preview']));
        $switch = $x->query('//div[@data-fl-pricing-switch]')->item(0);
        $buttons = $x->query('.//button[@data-fl-pricing-period]', $switch);

        expect($x->query('/html/body/div[@id="r"]/div')->item(0)->hasAttribute('data-fl-pricing'))->toBeTrue()
            ->and([$switch->getAttribute('role'), $switch->getAttribute('aria-label'), $switch->hasAttribute('hidden')])->toBe(['group', 'Billing period', true])
            ->and(array_map(static fn (DOMElement $b): array => [$b->getAttribute('type'), $b->getAttribute('data-fl-pricing-period'), $b->getAttribute('aria-pressed'), $b->hasAttribute('data-active'), $b->textContent], iterator_to_array($buttons)))->toBe([
                ['button', 'monthly', 'true', true, 'Monthly'],
                ['button', 'yearly', 'false', false, 'Yearly'],
            ])
            ->and(fl_rc_pricing_texts($x, 'switchNote'))->toBe(['Two months free'])
            ->and(array_map(static fn (DOMElement $row): array => [$row->getAttribute('data-fl-node'), $row->getAttribute('data-fl-pricing-price'), $row->hasAttribute('hidden')], iterator_to_array($x->query('//*[@data-fl-node="pricing" or @data-fl-node="yearlyPricing" or @data-fl-node="featuredPricing" or @data-fl-node="featuredYearlyPricing"]'))))->toBe([
                ['pricing', 'monthly', false], ['yearlyPricing', 'yearly', true],
                ['featuredPricing', 'monthly', false], ['featuredYearlyPricing', 'yearly', true],
                ['pricing', '', false],
            ])
            ->and(fl_rc_pricing_texts($x, 'yearlyPrice'))->toBe(['$90']);
    });

    it('shows the yearly rows while the yearly state is on where the preset hides the switch, with no hooks', function () {
        $h = RenderHarness::make();
        $x = fl_rd_dom((string) $h->engine->renderPreset('pricing', $h->presets->byHandle('pricing', 'featured'), ['mode' => 'preview', 'states' => ['yearly']]));

        expect(fl_rc_pricing_texts($x, 'yearlyPrice'))->toBe(['$90'])
            ->and(fl_rc_pricing_texts($x, 'featuredYearlyPrice'))->toBe(['$290'])
            ->and($x->query('//*[@data-fl-node="yearlyPricing" or @data-fl-node="featuredYearlyPricing"][not(@hidden)]')->length)->toBe(2)
            ->and($x->query('//*[@data-fl-node="pricing" or @data-fl-node="featuredPricing"][@hidden]')->length)->toBe(2)
            ->and($x->query('//*[@data-fl-pricing] | //*[@data-fl-pricing-price] | //*[@data-fl-pricing-switch]')->length)->toBe(0);
    });

    it('previews the yearly side while the yearly state is on, the state the runtime shows after a press', function () {
        $h = RenderHarness::make();
        $x = fl_rd_dom((string) $h->engine->renderPreset('pricing', $h->presets->byHandle('pricing', 'monthly-yearly'), ['mode' => 'preview', 'states' => ['yearly']]));

        expect(array_map(static fn (DOMElement $b): string => $b->getAttribute('aria-pressed') . ($b->hasAttribute('data-active') ? '+active' : ''), iterator_to_array($x->query('//button[@data-fl-pricing-period]'))))->toBe(['false', 'true+active'])
            ->and($x->query('//*[@data-fl-pricing-price="monthly"][@hidden]')->length)->toBe(2)
            ->and($x->query('//*[@data-fl-pricing-price="yearly"][not(@hidden)]')->length)->toBe(2)
            ->and($x->query('//div[@data-fl-node="pricing"][not(@data-fl-pricing-price)][not(@hidden)]')->length)->toBe(1);
    });
});

describe('the comparison table in preview mode', function () {
    it('heads a column per plan, the featured one through its own nodes, and a row per feature in its group', function () {
        $h = RenderHarness::make();
        $html = (string) $h->engine->renderPreset('pricing', $h->presets->byHandle('pricing', 'comparison'), ['mode' => 'preview', 'blockId' => 'p9']);
        $x = fl_rd_dom($html);
        $heads = $x->query('//table/thead/tr/th[@scope="col"]');

        expect($x->query('//div[@data-fl-node="scroller"][@role="region"][@tabindex="0"][@aria-labelledby="fl-pricing-p9-caption"]/table/caption[@id="fl-pricing-p9-caption"][contains(concat(" ", @class, " "), " sr-only ")]')->item(0)?->textContent)->toBe('A plan for every size of team')
            ->and($x->query('//table/thead/tr/td[@data-fl-node="corner"][@rowspan="2"]')->length)->toBe(1)
            ->and(array_map(static fn (DOMElement $th): string => trim(preg_replace('/\s+/', ' ', $th->textContent)), iterator_to_array($heads)))->toBe(['Solo', 'Most popular Team', 'Agency'])
            ->and(array_map(static fn (DOMElement $td): string => $td->getAttribute('data-fl-node') . ':' . trim(preg_replace('/\s+/', ' ', $td->textContent)), iterator_to_array($x->query('//table/thead/tr[@data-fl-node="priceRow"]/td'))))->toBe([
                'planCell:$9 /month Start with Solo', 'featuredPlanCell:$29 /month Start with Team', 'planCell:Custom Talk to us',
            ])
            ->and(array_map(static fn (DOMElement $th): string => $th->getAttribute('data-fl-node'), iterator_to_array($heads)))->toBe(['planHead', 'featuredPlanHead', 'planHead'])
            ->and(fl_rc_pricing_texts($x, 'featuredPlanBadge'))->toBe(['Most popular'])
            ->and(array_map(static fn (DOMElement $th): array => [trim($th->textContent), $th->getAttribute('scope'), $th->getAttribute('colspan')], iterator_to_array($x->query('//table/tbody/tr/th[@data-fl-node="groupLabel"]'))))->toBe([
                ['Basics', 'rowgroup', '4'], ['Imports', 'rowgroup', '4'], ['Support', 'rowgroup', '4'],
            ])
            ->and(fl_rc_pricing_texts($x, 'rowLabel'))->toBe(['Sites', 'Editor and presets', 'Figma imports', 'Review line', 'Email support', 'A named contact'])
            ->and($x->query('//th[@data-fl-node="rowLabel"][@scope="row"]')->length)->toBe(6)
            ->and($x->query('//table/tbody')->length)->toBe(3);
    });

    it('fills a cell with the plan\'s value, a check or a dash, each named for a screen reader', function () {
        $h = RenderHarness::make();
        $x = fl_rd_dom((string) $h->engine->renderPreset('pricing', $h->presets->byHandle('pricing', 'comparison'), ['mode' => 'preview']));
        $row = static fn (int $n): array => array_map(static fn (DOMElement $td): string => $td->getAttribute('data-fl-node') . ':' . trim(preg_replace('/\s+/', ' ', $td->textContent)), iterator_to_array($x->query("(//tr[@data-fl-node='row'])[{$n}]/td")));

        expect($row(1))->toBe(['cell:1', 'featuredCell:5', 'cell:Unlimited'])
            ->and($row(3))->toBe(['cell:Not included', 'featuredCell:Included', 'cell:Included'])
            ->and($row(6))->toBe(['cell:Not included', 'featuredCell:Not included', 'cell:Included'])
            ->and($x->query("(//tr[@data-fl-node='row'])[3]/td[1]/svg[@data-fl-node='cellDash'][@aria-hidden='true']")->length)->toBe(1)
            ->and($x->query("(//tr[@data-fl-node='row'])[3]/td[2]/svg[@data-fl-node='featuredCellCheck']")->length)->toBe(1);
    });
});

describe('pricing on the site', function () {
    it('renders each plan block with its fields, the featured one apart, and the labels the switch falls back to', function () {
        $h = RenderHarness::make();
        $block = fl_rc_pricing_block($h->presets->byHandle('pricing', 'monthly-yearly')->uid, [
            fl_rc_pricing_plan('Starter', [['Projects', '3'], ['Exports', null, true]], ['yearlyPrice' => '$90', 'yearlyPeriod' => '/year']),
            fl_rc_pricing_plan('Studio', [['Projects', 'Unlimited']], ['featured' => true, 'badge' => 'Best value', 'fl_link' => new FakeLink('https://example.com/studio', 'Choose Studio')]),
        ]);
        $x = fl_rd_dom((string) $h->engine->renderBlock($block));

        expect($x->query('//*[@data-fl-node]')->length)->toBe(0)
            ->and($x->query('//div[@data-fl-pricing]')->length)->toBe(1)
            ->and(array_map(static fn (DOMElement $b): string => $b->textContent, iterator_to_array($x->query('//button[@data-fl-pricing-period]'))))->toBe(['Monthly', 'Yearly'])
            ->and($x->query('//span[contains(., "Two months free")]')->length)->toBe(0)
            ->and($x->query('//h3')->item(0)->textContent)->toBe('Starter')
            ->and($x->query('//*[@data-fl-pricing-price="yearly"]')->length)->toBe(1)
            ->and(trim($x->query('//*[@data-fl-pricing-price="yearly"]')->item(0)->textContent))->toMatch('/^\$90\s+\/year$/')
            ->and($x->query('//li[span[@class="sr-only"]] | //li/span[span[@class="sr-only"]]')->length)->toBe(1)
            ->and($x->query('//a[@href="https://example.com/studio"]')->item(0)?->textContent)->toContain('Choose Studio')
            ->and($x->query('//span[.="Best value"]')->length)->toBe(1)
            ->and($x->query('//h2')->item(0)->textContent)->toBe('Plans');
    });

    it('pivots the plan blocks into the comparison table, a missing feature not included', function () {
        $h = RenderHarness::make();
        $block = fl_rc_pricing_block($h->presets->byHandle('pricing', 'comparison')->uid, [
            fl_rc_pricing_plan('Starter', [['Projects', '3', false, 'Work']]),
            fl_rc_pricing_plan('Studio', [['Projects', 'Unlimited', false, 'Work'], ['Reviews', null, false, 'Work']], ['featured' => true]),
        ]);
        $x = fl_rd_dom((string) $h->engine->renderBlock($block));

        expect(array_map(static fn (DOMElement $th): string => trim(preg_replace('/\s+/', ' ', $th->textContent)), iterator_to_array($x->query('//thead//th[@scope="col"]'))))->toBe(['Starter', 'Studio'])
            ->and(array_map(static fn (DOMElement $td): string => trim(preg_replace('/\s+/', ' ', $td->textContent)), iterator_to_array($x->query('//thead/tr[2]/td'))))->toBe(['$9 /month', '$9 /month'])
            ->and($x->query('//caption')->item(0)?->textContent)->toBe('Plans')
            ->and(array_map(static fn (DOMElement $td): string => trim($td->textContent), iterator_to_array($x->query('//tbody/tr[th[.="Reviews"]]/td'))))->toBe(['Not included', 'Included'])
            ->and($x->query('//tbody/tr/th[@scope="rowgroup"][.="Work"][@colspan="3"]')->length)->toBe(1);
    });

    it('names the table by its title as the heading prints it, its entities printed once', function () {
        $h = RenderHarness::make();
        $block = fl_rc_pricing_block($h->presets->byHandle('pricing', 'comparison')->uid, [fl_rc_pricing_plan('Starter', [['Projects', '3']])], [
            'fl_section_titles' => fl_rd_block(['fl_title_field' => fl_rd_block(['fl_inline_text' => fl_rd_inline('Plans &amp; <strong>prices</strong>')])]),
        ]);
        $html = (string) $h->engine->renderBlock($block);
        $x = fl_rd_dom($html);

        expect($x->query('//caption')->item(0)?->textContent)->toBe('Plans & prices')
            ->and($html)->not->toContain('&amp;amp;')
            ->and($x->query('//div[@role="region"]')->item(0)->getAttribute('aria-labelledby'))->toBe($x->query('//caption')->item(0)->getAttribute('id'));
    });

    it('renders the heading alone for a block without plans', function (string $handle) {
        $h = RenderHarness::make();
        $x = fl_rd_dom((string) $h->engine->renderBlock(fl_rc_pricing_block($h->presets->byHandle('pricing', $handle)->uid, [])));

        expect($x->query('//table | //h3 | //*[@data-fl-pricing-price]')->length)->toBe(0)
            ->and($x->query('//h2')->item(0)->textContent)->toBe('Plans');
    })->with(['featured', 'comparison']);
});
