<?php

use celo4ever\fieldslibrary\install\ContentModel;

describe('multi-site defaults', function () {
    it('sets PropagationMethod::All explicitly when creating the bundled volume', function () {
        $source = (string) file_get_contents(dirname(__DIR__, 2) . '/src/install/SiteInstaller.php');

        expect($source)->toContain("'propagationMethod' => PropagationMethod::All");
    });

    it('propagates sample and demo assets across all sites on upload', function () {
        $source = (string) file_get_contents(dirname(__DIR__, 2) . '/src/packages/SampleAssets.php');

        expect($source)->toContain('$asset->propagateAll = true;');
    });

    it('sets translationMethod to site for editorial kit fields and keeps structural fields none', function () {
        $model = ContentModel::load();
        $byHandle = [];
        foreach ($model->items(ContentModel::FIELDS) as $field) {
            if (is_array($field) && isset($field['handle'])) {
                $byHandle[$field['handle']] = $field['translationMethod'] ?? null;
            }
        }

        foreach (['fl_category', 'fl_excerpt', 'fl_form', 'fl_inline_text', 'fl_link', 'fl_simpleLabel', 'fl_simple_rich_text', 'fl_simple_url'] as $handle) {
            expect($byHandle[$handle] ?? null)->toBe('site', "Expected {$handle} to use translationMethod 'site'");
        }

        foreach (['fl_anchor', 'fl_page_template', 'fl_image', 'fl_hero_dropdown', 'fl_section_dropdown'] as $handle) {
            expect($byHandle[$handle] ?? null)->toBe('none', "Expected {$handle} to keep translationMethod 'none'");
        }
    });
});
