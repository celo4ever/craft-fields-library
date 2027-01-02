<?php

use celo4ever\fieldslibrary\figma\toolkit\Issues;
use celo4ever\fieldslibrary\figma\validate\ContractValidator;
use celo4ever\fieldslibrary\figma\validate\PreflightSpec;
use celo4ever\fieldslibrary\figma\validate\PrepareReport;

describe('PreflightSpec', function () {
    it('exports the canonical contract spec from ContractValidator and PrepareReport', function () {
        $spec = PreflightSpec::contract(['map' => true]);

        expect($spec['schema'])->toBe(PreflightSpec::SCHEMA)
            ->and($spec['severities'])->toBe([Issues::ERROR, Issues::WARNING, Issues::INFO])
            ->and($spec['rules'])->toBe(ContractValidator::RULES)
            ->and($spec['codes'])->toBe(ContractValidator::CODES)
            ->and($spec['widths'])->toBe(ContractValidator::WIDTHS)
            ->and($spec['styleNames'])->toBe(ContractValidator::STYLE_NAMES)
            ->and($spec['steps'])->toBe(PrepareReport::STEPS)
            ->and($spec['capabilities'])->toMatchArray([
                'anchorField' => true,
                'globalPreset' => true,
                'domMarkers' => true,
                'languageSwitcher' => true,
                'sticky' => true,
                'variantSamples' => true,
                'wrappedOddFull' => true,
            ])
            ->and($spec['project'])->toBe(['map' => true]);
    });

    it('evaluates a plan report with severity counts, conflicts, steps, and normalized issues', function () {
        $report = [
            'failed' => true,
            'conflicts' => ['Duplicate field handle'],
            'issues' => [
                [
                    'code' => 'contract.layout',
                    'severity' => Issues::ERROR,
                    'node' => 'hero',
                    'message' => 'C8 · S2: missing auto layout.',
                    'data' => ['rule' => 'C8', 'step' => 'S2', 'fix' => 'Enable auto layout.', 'figmaId' => '1:2'],
                ],
                [
                    'code' => 'contract.button',
                    'severity' => Issues::WARNING,
                    'node' => 'badge',
                    'message' => 'C5 · S6: check badge.',
                    'data' => ['rule' => 'C5', 'step' => 'S6', 'fix' => 'Confirm it is a badge.'],
                ],
                [
                    'code' => 'contract.hover',
                    'severity' => Issues::INFO,
                    'node' => null,
                    'message' => 'C9 · S8: default hover timing.',
                    'data' => ['rule' => 'C9', 'step' => 'S8', 'fix' => 'Add prototype timing.'],
                ],
            ],
            'plan' => [
                'structure' => [
                    'nodes' => [['id' => 'hero', 'label' => 'Hero']],
                    'issues' => [
                        [
                            'code' => 'contract.layout',
                            'severity' => Issues::ERROR,
                            'node' => 'hero',
                            'message' => 'C8 · S2: missing auto layout.',
                            'data' => ['rule' => 'C8', 'step' => 'S2', 'fix' => 'Enable auto layout.', 'figmaId' => '1:2'],
                        ],
                    ],
                ],
                'styles' => ['issues' => []],
                'content' => ['issues' => []],
            ],
        ];

        $eval = PreflightSpec::evaluate('hero', $report);

        expect($eval['schema'])->toBe(PreflightSpec::SCHEMA)
            ->and($eval['handle'])->toBe('hero')
            ->and($eval['ok'])->toBeFalse()
            ->and($eval['counts'])->toBe(['error' => 1, 'warning' => 1, 'info' => 1])
            ->and($eval['conflicts'])->toBe(['Duplicate field handle'])
            ->and($eval['issues'])->toHaveCount(3)
            ->and($eval['issues'][0])->toMatchArray([
                'code' => 'contract.layout',
                'severity' => 'error',
                'rule' => 'C8',
                'step' => 'S2',
                'figmaId' => '1:2',
            ])
            ->and($eval['steps'])->toHaveKey('S2');
    });
});
