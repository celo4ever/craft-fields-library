<?php

use celo4ever\fieldslibrary\install\ContentModel;
use celo4ever\fieldslibrary\packages\PackageModel;
use celo4ever\fieldslibrary\richtext\CkeditorUpgrade;
use celo4ever\fieldslibrary\richtext\RichTextFields;

// CKEditor for Craft as the site's choice (docs/internal/records/LICENCES.md): the kit's rich text fields as plain text without it
// (RichTextFields), their text as the HTML a CKEditor field holds, and the migration that gives them CKEditor once the
// site installs it (CkeditorUpgrade).

describe('the kit rich text fields', function () {
    it('declares a plain text for every CKEditor field the content model ships, the kit\'s rich text and inline text', function () {
        $model = ContentModel::load();
        $ckeditor = array_column(array_filter($model->items(ContentModel::FIELDS), static fn (array $item): bool => $item['type'] === RichTextFields::CKEDITOR_FIELD), 'handle');
        sort($ckeditor);
        $fallback = array_keys(RichTextFields::FALLBACK);
        sort($fallback);

        expect($ckeditor)->toBe($fallback)
            ->and(array_keys(RichTextFields::FALLBACK))->toBe([PackageModel::KIT['richText'], PackageModel::KIT['inlineText']]);
    });

    it('makes each a multi-line plain text under its uid, handle and name, the content model otherwise unchanged', function () {
        $model = ContentModel::load();
        $plain = RichTextFields::plainModel($model);
        foreach (array_keys(RichTextFields::FALLBACK) as $handle) {
            $uid = $model->uidOf(ContentModel::FIELDS, $handle);
            $item = $plain->item(ContentModel::FIELDS, (string) $uid);

            expect($plain->uidOf(ContentModel::FIELDS, $handle))->toBe($uid)
                ->and($item['type'])->toBe(RichTextFields::PLAIN_TEXT)
                ->and([$item['handle'], $item['name']])->toBe([$handle, $model->item(ContentModel::FIELDS, (string) $uid)['name']])
                ->and($item['settings'])->toMatchArray(['multiline' => true, 'initialRows' => RichTextFields::FALLBACK[$handle]['initialRows'], 'code' => false])
                ->and((string) $item['instructions'])->not->toContain('Styles');
        }
        foreach (ContentModel::KINDS as $kind) {
            foreach ($model->items($kind) as $uid => $item) {
                if (!isset(RichTextFields::FALLBACK[$item['handle']])) {
                    expect($plain->item($kind, (string) $uid))->toBe($item);
                }
            }
        }
    });

    it('tells a kit field\'s plain text from any other type', function () {
        expect(RichTextFields::isPlain('fl_inline_text', RichTextFields::PLAIN_TEXT))->toBeTrue()
            ->and(RichTextFields::isPlain('fl_inline_text', RichTextFields::CKEDITOR_FIELD))->toBeFalse()
            ->and(RichTextFields::isPlain('fl_excerpt', RichTextFields::PLAIN_TEXT))->toBeFalse()
            ->and(RichTextFields::isPlain('fl_simple_rich_text', null))->toBeFalse();
    });
});

describe('plain text and HTML', function () {
    it('turns a plain text into the HTML a CKEditor field holds: escaped, a paragraph per blank line, a <br> per line break', function () {
        expect(RichTextFields::toHtml("R&D <b>team</b>"))->toBe('<p>R&amp;D &lt;b&gt;team&lt;/b&gt;</p>')
            ->and(RichTextFields::toHtml("One\r\ntwo\n\n\n  Three  "))->toBe('<p>One<br>two</p><p>Three</p>')
            ->and(RichTextFields::toHtml("It's \"quoted\""))->toBe('<p>It\'s "quoted"</p>')
            ->and(RichTextFields::toHtml(" \n "))->toBe('');
    });

    it('turns a rich text\'s HTML into its text for a plain text field: line breaks and paragraphs kept, no tag, entities decoded', function () {
        expect(RichTextFields::toPlain('Less setup.<br>More <span class="fl-mark-accent">possibility.</span>'))->toBe("Less setup.\nMore possibility.")
            ->and(RichTextFields::toPlain('<p>R&amp;D&nbsp;team</p><p>Second</p>'))->toBe("R&D team\n\nSecond")
            ->and(RichTextFields::toPlain('<ul><li>One</li><li>Two</li></ul><p>After</p>'))->toBe("One\nTwo\n\nAfter");
    });

    it('reads back the same text it wrote, so a plain text keeps its content across both forms', function () {
        $plain = "First line\nsecond line\n\nA < B & C";

        expect(RichTextFields::toPlain(RichTextFields::toHtml($plain)))->toBe($plain);
    });
});

describe('the CKEditor migration', function () {
    it('is named after its moment and found again in the migrations folder', function () {
        $dir = sys_get_temp_dir() . '/fl-cke-' . uniqid();
        mkdir($dir);
        $class = CkeditorUpgrade::className(new DateTimeImmutable('2026-11-13 09:08:07'));
        $none = CkeditorUpgrade::existing($dir);
        file_put_contents("{$dir}/m261101_000000_fl_import_hero.php", '<?php');
        file_put_contents("{$dir}/{$class}.php", CkeditorUpgrade::source($class));

        expect($class)->toBe('m261113_090807_fl_ckeditor_fields')
            ->and($none)->toBeNull()
            ->and(CkeditorUpgrade::existing($dir))->toBe("{$class}.php");
        array_map('unlink', glob("{$dir}/*") ?: []);
        rmdir($dir);
    });

    it('writes a content migration that runs the upgrade and refuses to go down', function () {
        $class = CkeditorUpgrade::className(new DateTimeImmutable('2026-11-13 09:08:07'));
        $source = CkeditorUpgrade::source($class);
        $file = sys_get_temp_dir() . "/{$class}.php";
        file_put_contents($file, $source);
        exec('php -l ' . escapeshellarg($file) . ' 2>&1', $lint, $code);
        unlink($file);

        expect($code)->toBe(0, implode("\n", $lint))
            ->and($source)->toContain('namespace craft\\contentmigrations;', "class {$class} extends Migration", 'return CkeditorUpgrade::run(')
            ->and(preg_match('/public function safeDown\(\): bool\s*\{.*?return false;\s*\}/s', $source))->toBe(1);
    });
});
