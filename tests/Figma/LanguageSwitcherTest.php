<?php

use celo4ever\fieldslibrary\figma\interpret\LanguageSwitcher;
use celo4ever\fieldslibrary\figma\validate\ContractValidator;
use celo4ever\fieldslibrary\render\views\LinkView;
use celo4ever\fieldslibrary\twig\FlHelper;

require_once __DIR__ . '/support.php';

describe('LanguageSwitcher hreflang and current state', function () {
    it('propagates hreflang and aria-current in LinkView::attrs()', function () {
        $view = new LinkView('https://example.com/es/', 'ES', null, [
            'hreflang' => 'es',
            'aria-current' => 'true',
        ]);

        $attrs = $view->attrs(['class' => 'px-2']);
        expect($attrs['href'])->toBe('https://example.com/es/')
            ->and($attrs['hreflang'])->toBe('es')
            ->and($attrs['aria-current'])->toBe('true')
            ->and($attrs['class'])->toBe('px-2');
    });

    it('returns preview language links with lowercase hreflang and aria-current on the first item', function () {
        $helper = new FlHelper(static function (): never {
            throw new \RuntimeException('engine should not be initialized');
        });
        $links = $helper->languageLinks(null, 'code', ['EN', 'ES']);

        expect($links)->toHaveCount(2)
            ->and($links[0]->label)->toBe('EN')
            ->and($links[0]->attrs()['hreflang'])->toBe('en')
            ->and($links[0]->attrs()['aria-current'])->toBe('true')
            ->and($links[1]->label)->toBe('ES')
            ->and($links[1]->attrs()['hreflang'])->toBe('es')
            ->and($links[1]->attrs())->not->toHaveKey('aria-current');
    });

    it('collapses a named language switcher into one link template with current state diff', function () {
        $nodes = [
            'section' => [
                'id' => 'section',
                'label' => 'Language switcher',
                'role' => 'container',
                'tag' => 'div',
                'parent' => null,
                'children' => ['en', 'es'],
                'figmaId' => ['lg' => '1:1'],
            ],
            'en' => [
                'id' => 'en',
                'label' => 'EN',
                'role' => 'container',
                'tag' => 'div',
                'parent' => 'section',
                'children' => ['enText'],
                'figmaId' => ['lg' => '1:2'],
                'paint' => ['lg' => ['fills' => [['type' => 'solid', 'hex' => '#111111', 'opacity' => 1.0, 'variable' => 'v:black']], 'strokes' => [], 'strokeWidths' => [0, 0, 0, 0], 'radius' => [999, 999, 999, 999], 'effects' => [], 'opacity' => 1.0]],
            ],
            'enText' => [
                'id' => 'enText',
                'label' => 'Label',
                'role' => 'text',
                'tag' => 'p',
                'parent' => 'en',
                'children' => [],
                'content' => 'EN',
                'figmaId' => ['lg' => '1:3'],
                'text' => ['lg' => ['color' => ['type' => 'solid', 'hex' => '#ffffff', 'opacity' => 1.0, 'variable' => 'v:white']]],
            ],
            'es' => [
                'id' => 'es',
                'label' => 'ES',
                'role' => 'container',
                'tag' => 'div',
                'parent' => 'section',
                'children' => ['esText'],
                'figmaId' => ['lg' => '1:4'],
                'paint' => ['lg' => ['fills' => [], 'strokes' => [], 'strokeWidths' => [0, 0, 0, 0], 'radius' => [0, 0, 0, 0], 'effects' => [], 'opacity' => 1.0]],
            ],
            'esText' => [
                'id' => 'esText',
                'label' => 'Label',
                'role' => 'text',
                'tag' => 'p',
                'parent' => 'es',
                'children' => [],
                'content' => 'ES',
                'figmaId' => ['lg' => '1:5'],
                'text' => ['lg' => ['color' => ['type' => 'solid', 'hex' => '#111111', 'opacity' => 1.0, 'variable' => 'v:black']]],
            ],
        ];

        $out = LanguageSwitcher::collapse($nodes, []);

        expect($out['section']['languageSwitcher'])->toBe(['labels' => ['EN', 'ES'], 'link' => 'es'])
            ->and($out['section']['children'])->toBe(['es'])
            ->and($out['es']['tag'])->toBe('a')
            ->and($out['es']['languageLink'])->toBeTrue()
            ->and($out['es']['current']['breakpoint'])->toBe('lg')
            ->and($out['es']['current']['paint']['fills'][0]['hex'])->toBe('#111111')
            ->and($out)->not->toHaveKey('en')
            ->and($out)->not->toHaveKey('enText')
            ->and($out)->not->toHaveKey('esText');
    });

    it('does not emit contract.button on frames inside a language switcher', function () {
        $snapshot = [
            'source' => ['fileKey' => 'f', 'fileName' => 'F', 'nodeId' => '1:1'],
            'root' => [
                'id' => '1:1',
                'type' => 'COMPONENT_SET',
                'name' => 'Header',
                'properties' => ['Breakpoint' => ['Desktop', 'Mobile']],
                'definitions' => [],
            ],
            'components' => [],
            'componentSets' => [],
            'styles' => [],
            'variants' => [
                [
                    'nodeId' => '1:2',
                    'name' => 'Breakpoint=Desktop',
                    'properties' => ['Breakpoint' => 'Desktop'],
                    'image' => '',
                    'tree' => [
                        'id' => '1:2',
                        'type' => 'COMPONENT',
                        'name' => 'Breakpoint=Desktop',
                        'layoutMode' => 'HORIZONTAL',
                        'absoluteBoundingBox' => ['x' => 0, 'y' => 0, 'width' => 1440, 'height' => 80],
                        'children' => [
                            [
                                'id' => '1:3',
                                'type' => 'FRAME',
                                'name' => 'Language switcher',
                                'layoutMode' => 'HORIZONTAL',
                                'absoluteBoundingBox' => ['x' => 0, 'y' => 0, 'width' => 80, 'height' => 32],
                                'children' => [
                                    [
                                        'id' => '1:4',
                                        'type' => 'FRAME',
                                        'name' => 'EN',
                                        'layoutMode' => 'HORIZONTAL',
                                        'fills' => [['type' => 'SOLID', 'color' => ['r' => 0, 'g' => 0, 'b' => 0], 'opacity' => 1, 'visible' => true]],
                                        'absoluteBoundingBox' => ['x' => 0, 'y' => 0, 'width' => 40, 'height' => 32],
                                        'children' => [
                                            ['id' => '1:5', 'type' => 'TEXT', 'name' => 'Label', 'characters' => 'EN', 'absoluteBoundingBox' => ['x' => 0, 'y' => 0, 'width' => 24, 'height' => 16]],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
                [
                    'nodeId' => '1:6',
                    'name' => 'Breakpoint=Mobile',
                    'properties' => ['Breakpoint' => 'Mobile'],
                    'image' => '',
                    'tree' => [
                        'id' => '1:6',
                        'type' => 'COMPONENT',
                        'name' => 'Breakpoint=Mobile',
                        'layoutMode' => 'HORIZONTAL',
                        'absoluteBoundingBox' => ['x' => 0, 'y' => 0, 'width' => 390, 'height' => 80],
                        'children' => [
                            [
                                'id' => '1:7',
                                'type' => 'FRAME',
                                'name' => 'Language switcher',
                                'layoutMode' => 'HORIZONTAL',
                                'absoluteBoundingBox' => ['x' => 0, 'y' => 0, 'width' => 80, 'height' => 32],
                                'children' => [
                                    [
                                        'id' => '1:8',
                                        'type' => 'FRAME',
                                        'name' => 'EN',
                                        'layoutMode' => 'HORIZONTAL',
                                        'fills' => [['type' => 'SOLID', 'color' => ['r' => 0, 'g' => 0, 'b' => 0], 'opacity' => 1, 'visible' => true]],
                                        'absoluteBoundingBox' => ['x' => 0, 'y' => 0, 'width' => 40, 'height' => 32],
                                        'children' => [
                                            ['id' => '1:9', 'type' => 'TEXT', 'name' => 'Label', 'characters' => 'EN', 'absoluteBoundingBox' => ['x' => 0, 'y' => 0, 'width' => 24, 'height' => 16]],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];

        $issues = (new ContractValidator())->validate($snapshot);
        $buttonIssues = array_values(array_filter($issues, static fn (array $i): bool => $i['code'] === 'contract.button'));

        expect($buttonIssues)->toBe([]);
    });
});
