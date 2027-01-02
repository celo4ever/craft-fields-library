<?php
// Seeds a test site of bin/test-sites from inside it (ddev exec php): a page of the Pages section whose one Section,
// titled and anchored so a Table of contents lists it, holds a block of every type the Modules field offers, each on
// its default preset, with its required fields, its title where it has one and one item in each list, a post, and the
// Company global's name, which the footer prints. It reads the content model from Craft, so a module the plugin adds is
// seeded too. Prints what it made as JSON: on every site, its home, the page and the post, each with the texts the
// smoke looks for on it.

declare(strict_types=1);

use craft\base\Element;
use craft\elements\Entry;
use craft\elements\GlobalSet;
use craft\fields\ContentBlock;
use craft\fields\Date;
use craft\fields\Link;
use craft\fields\Matrix;
use craft\fields\PlainText;
use craft\models\EntryType;
use craft\models\FieldLayout;

require __DIR__ . '/bootstrap.php';
$app = require CRAFT_VENDOR_PATH . '/craftcms/cms/bootstrap/console.php';

// Pre:  a layout
// Post: the handles from it down to the inline text of a heading's title (fl_title_field › fl_inline_text), or null
function titlePath(FieldLayout $layout): ?array
{
    foreach ($layout->getCustomFields() as $field) {
        if ($field->handle === 'fl_inline_text') {
            return [$field->handle];
        }
        if ($field instanceof ContentBlock && ($inner = titlePath($field->getFieldLayout())) !== null) {
            return [$field->handle, ...$inner];
        }
    }

    return null;
}

// Pre:  a layout, a title
// Post: the field value that gives the layout's heading that title, keyed by its top field's handle; [] without one
function titleValue(FieldLayout $layout, string $text): array
{
    $path = titlePath($layout);
    if ($path === null) {
        return [];
    }
    $value = $text;
    foreach (array_reverse(array_slice($path, 1)) as $handle) {
        $value = ['fields' => [$handle => $value]];
    }

    return [$path[0] => $value];
}

// Pre:  an entry type, the text its fields take, how deep in lists it sits
// Post: field values that save: the required ones filled, a list's first item type once (two lists deep at most), the
//       title where the layout has one
function values(EntryType $type, string $text, int $depth): array
{
    $values = [];
    $layout = $type->getFieldLayout();
    foreach ($layout->getCustomFieldElements() as $element) {
        $field = $element->getField();
        if ($field instanceof Matrix && $depth < 2 && ($item = $field->getEntryTypes()[0] ?? null) !== null) {
            $entry = ['type' => $item->handle, 'enabled' => true, 'fields' => values($item, "{$text} item", $depth + 1)];
            if ($item->hasTitleField) {
                $entry['title'] = "{$text} item";
            }
            $values[$field->handle] = ['sortOrder' => ['new1'], 'entries' => ['new1' => $entry]];
            continue;
        }
        if (!$element->required) {
            continue;
        }
        $value = match (true) {
            $field instanceof Date => new DateTime('+30 days'),
            $field instanceof Link => ['type' => 'url', 'value' => 'https://example.com/', 'label' => 'Example'],
            $field instanceof PlainText => $text,
            default => null,
        };
        if ($value !== null) {
            $values[$field->handle] = $value;
        }
    }
    return $values + titleValue($layout, $text);
}

// Pre:  an element, saved or not
// Post: true when Craft saved it; else its errors printed as the script's JSON, and the script ends with 1
function save(Element $element): bool
{
    if (Craft::$app->getElements()->saveElement($element)) {
        return true;
    }
    echo json_encode(['ok' => false, 'element' => (string) $element, 'errors' => $element->getErrors()], JSON_PRETTY_PRINT), "\n";
    exit(1);
}

$entries = Craft::$app->getEntries();
$modules = Craft::$app->getFields()->getFieldByHandle('fl_modules_engine');
$pages = $entries->getSectionByHandle('pages');
$posts = $entries->getSectionByHandle('posts');
if (!$modules instanceof Matrix || $pages === null || $posts === null) {
    echo json_encode(['ok' => false, 'errors' => ['the Pages and Posts sections and the Modules field are not all installed']]), "\n";
    exit(1);
}

$blocks = [];
$titles = ['fl_section_module' => 'Test section'];
foreach ($modules->getEntryTypes() as $i => $type) {
    $title = "Test {$type->name}";
    $fields = values($type, $title, 1);
    if (titlePath($type->getFieldLayout()) !== null) {
        $titles[$type->handle] = $title;
    }
    $blocks["new{$i}"] = ['type' => $type->handle, 'enabled' => true, 'fields' => $fields];
}

$page = new Entry([
    'sectionId' => $pages->id,
    'typeId' => $pages->getEntryTypes()[0]->id,
    'title' => 'Test page',
    'slug' => 'test-page',
]);
$sectionType = $entries->getEntryTypeByHandle('fl_section_module');
$page->setFieldValue('fl_sections_engine', ['sortOrder' => ['new1'], 'entries' => ['new1' => [
    'type' => 'fl_section_module',
    'enabled' => true,
    'fields' => [
        'fl_anchor' => 'test-section',
        'fl_modules_engine' => ['sortOrder' => array_keys($blocks), 'entries' => $blocks],
    ] + ($sectionType ? titleValue($sectionType->getFieldLayout(), 'Test section') : []),
]]]);
save($page);

$post = new Entry([
    'sectionId' => $posts->id,
    'typeId' => $posts->getEntryTypes()[0]->id,
    'title' => 'Test post',
    'slug' => 'test-post',
]);
$post->setFieldValue('fl_simple_rich_text', 'A test post, its body one paragraph.');
save($post);

// Each site translates fl_simpleLabel independently, so set the Company name on every site: a site whose pages lack it reads no global set.
foreach (Craft::$app->getSites()->getAllSites() as $site) {
    $company = GlobalSet::find()->handle('fl_company')->siteId($site->id)->one();
    if ($company === null) {
        echo json_encode(['ok' => false, 'errors' => ["the Company global set is not installed on site {$site->handle}"]]), "\n";
        exit(1);
    }
    $company->setFieldValue('name', 'Test company');
    save($company);
}

// The page and the post on every site, by their URI there: one missing from a site is a section without settings for
// it, which the plugin's install gives every site that exists.
$paths = [];
foreach (Craft::$app->getSites()->getAllSites() as $site) {
    $base = rtrim((string) parse_url((string) $site->getBaseUrl(), PHP_URL_PATH), '/') . '/';
    $paths[] = ['path' => $base, 'expect' => []];
    foreach ([[$page, array_values($titles)], [$post, ['Test post']]] as [$entry, $expect]) {
        $uri = Entry::find()->id($entry->id)->siteId($site->id)->status(null)->one()?->uri;
        if ($uri === null) {
            echo json_encode(['ok' => false, 'errors' => ["{$entry->title} is not on the site {$site->handle}"]]), "\n";
            exit(1);
        }
        $paths[] = ['path' => $base . $uri, 'expect' => [...$expect, 'Test company']];
    }
}

echo json_encode(['ok' => true, 'paths' => $paths], JSON_PRETTY_PRINT), "\n";
