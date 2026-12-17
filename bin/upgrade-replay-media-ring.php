<?php
// The media ring's class tokens, as this checkout's Compiler writes Registry::MEDIA_RING: one line per side, the side,
// a tab, then its tokens. bin/upgrade-replay holds a control over media that an upgrade command gives a ring to them,
// from the registry itself, so no preset's or page's value stands in for the ring. It runs in the site's container,
// through the site's autoloader, which loads this checkout (bin/upgrade-replay refuses a site that does not).
//
// Usage: php upgrade-replay-media-ring.php

require dirname(__DIR__, 3) . '/vendor/autoload.php';

$registry = \celo4ever\fieldslibrary\controls\Registry::fromArray(json_decode((string) file_get_contents(dirname(__DIR__) . '/schemas/controls.json'), true, flags: JSON_THROW_ON_ERROR));
$compiler = new \celo4ever\fieldslibrary\controls\Compiler($registry);
foreach (\celo4ever\fieldslibrary\controls\Registry::MEDIA_RING as $side => $ring) {
    echo $side, "\t", $compiler->compileNode(['style' => array_map(static fn (string $value): array => ['focus' => $value], $ring)]), "\n";
}
