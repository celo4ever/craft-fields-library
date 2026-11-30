<?php

use celo4ever\fieldslibrary\figma\Rebuild;
use celo4ever\fieldslibrary\packages\ContentModelApplier;

// An imported global reads apart from the library's header and footer in Craft's Globals: its name carries its
// design system's prefix («Figma ·» when the import gives none), and a note above its fields says it was imported and
// how the site chooses the global it shows (Fields Library › Settings, or a page template).

it('names an imported global «Figma · …» when its name has no design system\'s prefix', function () {
    $global = static fn (string $name): array => ['root' => ['name' => $name, 'description' => "Header of every page.\nCMS: global"]];

    expect(Rebuild::defaultName($global('Navigation / Header #nav')))->toBe('Figma · Header')
        ->and(Rebuild::defaultName($global('Acme · Header')))->toBe('Acme · Header')
        ->and(Rebuild::defaultName(['root' => ['name' => 'Sections / Hero', 'description' => null]]))->toBe('Hero');
});

it('notes in an imported global that it comes from Figma and where the site shows it', function () {
    expect(ContentModelApplier::globalTip('home-nav'))->toBe('Imported from Figma. The site shows it on every page once Fields Library › Settings chooses it as the header or footer, and on the pages whose template names `home-nav`.');
});
