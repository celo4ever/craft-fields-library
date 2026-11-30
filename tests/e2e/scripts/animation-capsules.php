<?php

// The fidelity bench's capsules (animation-bench.mjs): every corpus scene as its paste and as the sanitizer writes it
// into its capsule (animation\Snippet's capsule rules and scene root, as _fragments/image.twig prints them), as JSON on
// standard output. Usage: php tests/e2e/scripts/animation-capsules.php

use celo4ever\fieldslibrary\animation\Snippet;

$root = dirname(__DIR__, 3);
require $root . '/vendor/autoload.php';
require $root . '/tests/Animation/support.php';

$out = [];
foreach (fl_corpus() as $name => [$paste, $meta]) {
    $value = Snippet::value(['html' => $paste, 'css' => '']);
    $parsed = Snippet::parse($paste);
    $out[$name] = [
        'paste' => $paste,
        'accepted' => $value !== null,
        'bytes' => $value === null ? ($parsed['tooLong']['bytes'] ?? 0) : strlen($value['html']) + strlen($value['css']),
        'removed' => $parsed['removed'],
        'known' => $meta['known'] ?? null,
        'css' => $value === null ? '' : Snippet::capsuleCss($value, static fn (): ?string => null),
        'html' => $value === null ? '' : Snippet::sceneHtml($value),
    ];
}
echo json_encode($out, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
