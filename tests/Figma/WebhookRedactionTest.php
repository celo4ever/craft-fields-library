<?php

use craft\helpers\Inflector;
use celo4ever\fieldslibrary\BaseFields;

require_once dirname(__DIR__, 2) . '/vendor/yiisoft/yii2/Yii.php';

// Craft's log redacts the request context it records, the raw JSON body included, by the words in
// Security::$sensitiveKeywords (Security::isSensitive(), the rule copied below). Its defaults leave a Figma webhook's
// passcode whole (docs/figma/ASSEMBLY-LINE.md §13); the plugin's words cover it.

// Pre:  $keywords are sensitive words
// Post: returns whether Craft's rule redacts the value of $key under $keywords
function fl_whr_sensitive(array $keywords, string $key): bool
{
    $words = array_map(static fn (string $word): string => Inflector::camel2words($word, false), $keywords);

    return preg_match('/\b(' . implode('|', $words) . ')\b/', Inflector::camel2words($key, false)) === 1;
}

it('redacts a Figma webhook\'s passcode, which Craft\'s own words leave in its log', function () {
    $defaults = (require dirname(__DIR__, 2) . '/vendor/craftcms/cms/src/config/app.php')['components']['security']['sensitiveKeywords'];
    $plugin = [...$defaults, ...BaseFields::SENSITIVE_KEYWORDS];

    expect(fl_whr_sensitive($defaults, 'passcode'))->toBeFalse()
        ->and(fl_whr_sensitive($plugin, 'passcode'))->toBeTrue()
        ->and([fl_whr_sensitive($plugin, 'event_type'), fl_whr_sensitive($plugin, 'webhook_id')])->toBe([false, false]);
});
