<?php

// The UI-kit licence audit (docs/internal/records/UI-KITS-AUDIT.md): PrebuiltUI's licence
// forbids its components, or modified derivatives, in a component library, so nothing the audit found of it, nor
// Lucide's star (ISC, no notice), may come back into what the plugin ships. The editor bundle is left out, since its
// build rewrites it from resources/, and so are the editor's tests, which the Composer archive does not carry.

// Pre:  $needle is a non-empty string
// Post: returns the plugin-relative paths under src/ and resources/ whose text holds it, src/assetbundles/ and
//       resources/editor/tests/ left out
function fl_ukr_files_holding(string $needle): array
{
    $root = dirname(__DIR__, 2);
    $found = [];
    foreach (['src', 'resources'] as $dir) {
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$root/$dir", FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            $path = substr($file->getPathname(), strlen($root) + 1);
            if (str_starts_with($path, 'src/assetbundles/') || str_starts_with($path, 'resources/editor/tests/')) {
                continue;
            }
            if (str_contains((string) file_get_contents($file->getPathname()), $needle)) {
                $found[] = $path;
            }
        }
    }

    return $found;
}

it('ships nothing the licence audit found of another UI kit', function (string $needle) {
    expect(fl_ukr_files_holding($needle))->toBe([]);
})->with([
    'the CTA title' => 'Unlock Your Potential',
    'the CTA description' => 'Achieve your goals faster with personalized strategies',
    'an FAQ question' => 'What payment methods do you accept',
    'an FAQ answer' => 'offer a 14-day free trial',
    'the Columns subtitle' => 'Built for modern teams',
    'the quote icon' => 'M7 13.056c.464',
    'Lucide\'s star' => 'M11.525 2.295a.53.53',
    'the menu button' => 'md:hidden flex flex-col gap-1.5 cursor-pointer bg-transparent border-0 p-1',
    'the dropdown trigger' => 'flex items-center gap-1.5 cursor-pointer bg-transparent border-0 py-2',
]);
