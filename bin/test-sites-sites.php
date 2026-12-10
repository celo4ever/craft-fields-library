<?php
// Adds the languages of a test site of bin/test-sites (its "sites" in bin/test-sites.json) from inside it (ddev exec
// php), before the plugins are installed, as a multilingual project does: the plugin's install enables its sections on
// the sites that exist. Each site joins the primary site's group at $PRIMARY_SITE_URL/<handle>/. A script never reaches
// the end of a request, where Craft saves Project Config, so it saves it itself; project-config/write writes the YAML.
//
// Usage: php .fl-test-sites.php <handle> <language> [<handle> <language>…]

declare(strict_types=1);

use craft\models\Site;

require __DIR__ . '/bootstrap.php';
$app = require CRAFT_VENDOR_PATH . '/craftcms/cms/bootstrap/console.php';

$sites = Craft::$app->getSites();
$primary = $sites->getPrimarySite();
foreach (array_chunk(array_slice($argv, 1), 2) as [$handle, $language]) {
    $site = new Site([
        'groupId' => $primary->groupId,
        'name' => "{$primary->getName()} {$handle}",
        'handle' => $handle,
        'language' => $language,
        'hasUrls' => true,
        'baseUrl' => "\$PRIMARY_SITE_URL/{$handle}/",
    ]);
    if (!$sites->saveSite($site)) {
        fwrite(STDERR, "{$handle}: " . json_encode($site->getErrors()) . "\n");
        exit(1);
    }
    echo "{$handle}: {$language} at {$site->getBaseUrl()}\n";
}
Craft::$app->getProjectConfig()->saveModifiedConfigData();
