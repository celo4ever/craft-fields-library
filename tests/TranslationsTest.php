<?php

use celo4ever\fieldslibrary\BaseFields;
use celo4ever\fieldslibrary\controllers\PresetsCpController;
use celo4ever\fieldslibrary\line\Problem;
use celo4ever\fieldslibrary\line\Station;
use celo4ever\fieldslibrary\tests\Render\Support\Translations;

// The plugin's translation category, 'fields-library': its source-language catalogue
// (src/translations/en/fields-library.php) holds exactly the messages the plugin translates, each mapped to
// itself. A message is a literal passed to Craft::t('fields-library', …) or to |t('fields-library'), or to a
// translator closure $t(…), which the import line's console reports take so they are tested without Craft
// (FigmaController::translator()); or a preset category label (PresetsCpController::CATEGORIES), a subnav label
// (BaseFields::subnav()), a station label (line\Station::LABELS) or a problem target label
// (line\Problem::TARGETS), the last four translated through a variable.

// Pre:  none
// Post: returns message => the first file under src/ that translates it, the built editor bundle left out
function fl_tr_messages(): array
{
    $root = dirname(__DIR__) . '/src';
    $patterns = [
        "/'((?:[^'\\\\]|\\\\.)*)'\\s*\\|\\s*t\\(\\s*'fields-library'/",
        '/"((?:[^"\\\\]|\\\\.)*)"\\s*\\|\\s*t\\(\\s*\'fields-library\'/',
        "/Craft::t\\(\\s*'fields-library'\\s*,\\s*'((?:[^'\\\\]|\\\\.)*)'/",
        "/\\\$t\\(\\s*'((?:[^'\\\\]|\\\\.)*)'/",
    ];
    $messages = [];
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) {
        $path = $file->getPathname();
        if (str_contains($path, '/assetbundles/') || !preg_match('/\.(php|twig)$/', $path)) {
            continue;
        }
        $source = (string) file_get_contents($path);
        foreach ($patterns as $pattern) {
            preg_match_all($pattern, $source, $found);
            foreach ($found[1] as $message) {
                $messages[stripslashes($message)] ??= substr($path, strlen($root) + 1);
            }
        }
    }
    foreach (PresetsCpController::CATEGORIES as $label) {
        $messages[$label] ??= 'controllers/PresetsCpController.php';
    }
    foreach (BaseFields::subnav() as $item) {
        $messages[$item['label']] ??= 'BaseFields.php';
    }
    foreach (Station::LABELS as $label) {
        $messages[$label] ??= 'line/Station.php';
    }
    foreach (Problem::TARGETS as $label) {
        $messages[$label] ??= 'line/Problem.php';
    }
    ksort($messages, SORT_STRING);

    return $messages;
}

describe('the fields-library catalogue', function () {
    it('holds every message the plugin translates, and no other', function () {
        $catalogue = Translations::catalogue();
        $messages = fl_tr_messages();

        expect(array_diff_key($messages, $catalogue))->toBe([], 'Messages missing from src/translations/en/fields-library.php.')
            ->and(array_keys(array_diff_key($catalogue, $messages)))->toBe([], 'Catalogue entries nothing translates.')
            ->and(count($messages))->toBeGreaterThan(40);
    });

    it('maps every message to itself, the source language', function () {
        foreach (Translations::catalogue() as $message => $translation) {
            expect($translation)->toBe($message);
        }
    });

    it('fills placeholders and refuses a message it lacks, as the render tests translate', function () {
        expect(Translations::translate('© {year} {holder}. All rights reserved.', 'fields-library', ['year' => 2026, 'holder' => 'Acme']))
            ->toBe('© 2026 Acme. All rights reserved.')
            ->and(Translations::translate('Hello {who}', ['who' => 'site']))->toBe('Hello site')
            ->and(fn () => Translations::translate('Not catalogued', 'fields-library'))->toThrow(RuntimeException::class);
    });
});
