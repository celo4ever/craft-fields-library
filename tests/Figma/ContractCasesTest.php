<?php

use celo4ever\fieldslibrary\figma\Pipeline;

require_once __DIR__ . '/support.php';

// Real designs that break the design contract (docs/figma/DESIGN-CONTRACT.md), frozen as they were pulled under
// tests/fixtures/figma/contract/<case>/: each plans with the error that stops its import, where once it planned
// clean and lost something on the way (docs/internal/figma/IMPORTER-DIRECTION.md). They build no package, so they have no
// goldens and the bench does not measure them.

// Pre:  $case is a folder of tests/fixtures/figma/contract; $system the design system it was pulled in
//       (fl_fg_system()); $handle and $name the component it was imported as
// Post: returns its plan (Pipeline::run()), read with that system's foundations and map, as the site planned it
function fl_fcc_plan(string $case, string $system, string $handle, string $name): array
{
    $context = fl_fg_system($system);

    return (new Pipeline($context['vocabulary'], $context['mapping'], $context['figma']))->run(fl_fg_snapshot("contract/{$case}"), $handle, $name);
}

describe('home-pricing (fields-library-web\'s home page, 2026-11-09)', function () {
    // Two «Pricing card» instances side by side, Style=Default and Style=Featured: a list's items share one style
    // template, so the import kept Basic's look for Premium.
    $issues = static fn (): array => fl_fcc_plan('home-pricing', 'editor-style-guide', 'home-pricing', 'Home · Pricing')['structure']['issues'];

    it('reports the run of two Pricing card styles as the error contract.list on its list', function () use ($issues) {
        $lists = array_values(array_filter($issues(), static fn (array $i): bool => $i['code'] === 'contract.list'));

        expect($lists)->toHaveCount(1)
            ->and($lists[0]['severity'])->toBe('error')
            ->and($lists[0]['node'])->toBe('pricingCard')
            ->and($lists[0]['data'])->toMatchArray(['rule' => 'C6', 'step' => 'S6', 'styles' => ['Pricing card|Style=Default', 'Pricing card|Style=Featured']])
            ->and($lists[0]['message'])->toStartWith('C6 · S6: ');
    });

    it('leaves its Features list, four instances of one component, a list without an error', function () use ($issues) {
        $nodes = array_column(array_filter($issues(), static fn (array $i): bool => $i['code'] === 'interpret.list.found'), 'node');

        expect($nodes)->toContain('feature')
            ->and(array_column(array_filter($issues(), static fn (array $i): bool => $i['severity'] === 'error'), 'node'))->not->toContain('feature');
    });
});
