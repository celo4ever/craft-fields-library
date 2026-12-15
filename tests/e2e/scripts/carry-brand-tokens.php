<?php
// Copies Brand tokens from one Brand file into another, inside the fixture site's container (seed-fixture-site.sh),
// where both files were just written: each argument after the two paths is <kind>/<slug>, a key of the Brand's
// slug-keyed maps (spacing, textStyles…). A token the source lacks stops the seed here, with its name, rather
// than at the presets' install.
//
// Usage: php carry-brand-tokens.php <from.json> <to.json> <kind>/<slug>…

[$from, $to] = [$argv[1] ?? '', $argv[2] ?? ''];
$source = json_decode((string) file_get_contents($from), true, flags: JSON_THROW_ON_ERROR);
$target = json_decode((string) file_get_contents($to), true, flags: JSON_THROW_ON_ERROR);
foreach (array_slice($argv, 3) as $token) {
    [$kind, $slug] = array_pad(explode('/', $token, 2), 2, '');
    $value = $source['brand'][$kind][$slug] ?? null;
    if ($value === null) {
        fwrite(STDERR, "$from has no $kind token $slug\n");
        exit(65);
    }
    $target['brand'][$kind][$slug] = $value;
}
file_put_contents($to, json_encode($target, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n");
