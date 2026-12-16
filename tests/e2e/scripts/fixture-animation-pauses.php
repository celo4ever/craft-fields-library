<?php

use celo4ever\fieldslibrary\BaseFields;
use craft\elements\Entry;

// The blocks of /fixture-animation whose scene's pause control sits inside a box that clips it, beside the page's own:
// a Content block on Card and a Features block on Split showcase, each with the palette scene in its Animation field.
// The preview draws no animation, so H-focus measures these presets' pause controls on this page. A file of its own,
// which the seed requires, so a check can add them to the fixture site's page with the seed's own code.

// Pre:  Craft is bootstrapped; $page is /fixture-animation's entry, saved
// Post: $page holds its sections as they were, then a Section with a Content block on Card and a Section with a Features
//       block on Split showcase, each block with the palette scene; saved, or exits 1 naming the errors
function fl_e2e_animation_pause_sections(Entry $page): void
{
    $presets = BaseFields::getInstance()->get('presets');
    $section = $presets->getByHandle('section', 'vertical-default')->uid;
    $scene = (string) file_get_contents(dirname(__DIR__, 2) . '/fixtures/animation/pchip.html');
    $title = static fn (string $value): array => ['fields' => ['fl_inline_text' => '<p>' . htmlspecialchars($value, ENT_QUOTES) . '</p>']];
    $own = Entry::find()->owner($page)->field('fl_sections_engine')->status(null)->ids();
    $page->setFieldValue('fl_sections_engine', ['sortOrder' => [...$own, 'card', 'showcase'], 'entries' => [
        'card' => ['type' => 'fl_section_module', 'enabled' => true, 'fields' => [
            'fl_section_dropdown' => $section,
            'fl_modules_engine' => ['sortOrder' => ['module'], 'entries' => ['module' => ['type' => 'fl_content_module', 'enabled' => true, 'fields' => [
                'fl_content_dropdown' => $presets->getByHandle('content', 'card')->uid,
                'fl_titles' => ['fields' => ['fl_title_field' => $title('A scene on a card')]],
                'fl_animation' => ['paste' => $scene, 'label' => 'The palette lights up its elements on a card'],
            ]]]],
        ]],
        'showcase' => ['type' => 'fl_section_module', 'enabled' => true, 'fields' => [
            'fl_section_dropdown' => $section,
            'fl_modules_engine' => ['sortOrder' => ['module'], 'entries' => ['module' => ['type' => 'fl_features_module', 'enabled' => true, 'fields' => [
                'fl_feature_style' => $presets->getByHandle('feature', 'split-showcase')->uid,
                'fl_section_titles' => ['fields' => ['fl_title_field' => $title('A scene beside the features')]],
                'fl_animation' => ['paste' => $scene, 'label' => 'The palette lights up its elements beside the features'],
                'fl_features' => ['sortOrder' => ['first', 'second'], 'entries' => [
                    'first' => ['type' => 'fl_feature', 'enabled' => true, 'fields' => ['fl_simpleLabel' => 'Elements', 'fl_simple_rich_text' => '<p>Every element a block can hold.</p>']],
                    'second' => ['type' => 'fl_feature', 'enabled' => true, 'fields' => ['fl_simpleLabel' => 'Colours', 'fl_simple_rich_text' => '<p>The Brand\'s colours, one by one.</p>']],
                ]],
            ]]]],
        ]],
    ]]);
    if (!Craft::$app->getElements()->saveElement($page)) {
        echo 'ERROR adding the pause sections to the fixture animation page: ' . json_encode($page->getErrors()) . "\n";
        exit(1);
    }
}
