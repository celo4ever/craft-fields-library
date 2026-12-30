<?php

// Host CLI: builds the control registry from src/controls/ with the default token sets and writes
// schemas/controls.json and tests/fixtures/compile-vocabulary.json (docs/specs/P1-CONTRACTS.md §2, §5).
// Usage: php scripts/build-controls.php

use celo4ever\fieldslibrary\controls\Compiler;
use celo4ever\fieldslibrary\controls\FixtureGenerator;
use celo4ever\fieldslibrary\controls\RegistryBuilder;
use celo4ever\fieldslibrary\controls\TokenSets;

$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';

// Pre:  $path's parent directory exists or can be created
// Post: $path holds exactly $contents; exits with status 1 if writing fails
$write = static function (string $path, string $contents): void {
    $dir = dirname($path);
    if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
        fwrite(STDERR, "Cannot create {$dir}\n");
        exit(1);
    }
    if (file_put_contents($path, $contents) !== strlen($contents)) {
        fwrite(STDERR, "Cannot write {$path}\n");
        exit(1);
    }
};

try {
    $registry = RegistryBuilder::build(RegistryBuilder::loadSources($root . '/src/controls'), TokenSets::defaults());
    $generator = new FixtureGenerator($registry);
    $fixture = $generator->generate();
} catch (\Throwable $e) {
    fwrite(STDERR, get_class($e) . ': ' . $e->getMessage() . "\n");
    exit(1);
}

$write($root . '/schemas/controls.json', $registry->toCoreJson());
$write($root . '/schemas/controls-display.json', $registry->toDisplayJson());
$write($root . '/tests/fixtures/compile-vocabulary.json', $generator->toJson());

$values = 0;
$multiToken = 0;
foreach ($registry->order() as $group) {
    foreach ($registry->group($group)['values'] as $entry) {
        $values++;
        $multiToken += count(Compiler::splitTokens($entry['class'])) > 1 ? 1 : 0;
    }
}
$errors = count(array_filter($fixture['normalize'], static fn (array $case) => isset($case['errorPath'])));

printf("schemas/controls.json                  hash %s\n", $registry->hash());
printf("schemas/controls-display.json          %d bytes\n", strlen($registry->toDisplayJson()));
printf("  groups %d, values %d (multi-token %d), profiles %d, sections %d, breakpoints %d, states %d\n",
    count($registry->order()), $values, $multiToken, count($registry->profiles()), count($registry->sections()),
    count($registry->breakpoints()), count($registry->states()));
printf("tests/fixtures/compile-vocabulary.json\n");
printf("  compile cases %d, normalize cases %d (errors %d)\n", count($fixture['cases']), count($fixture['normalize']), $errors);
