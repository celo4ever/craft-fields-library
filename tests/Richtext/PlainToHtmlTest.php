<?php

use celo4ever\fieldslibrary\richtext\PlainToHtml;
use celo4ever\fieldslibrary\richtext\RichTextFields;

// A stored value keeps its meaning when its reader becomes HTML (SECURITY-REVIEW-2026-11.md F2, F17): a kit rich text
// field that was plain text (its type changed, or a layout element now pointing at it) reads its stored strings as
// HTML, so they are escaped as toHtml() writes them, at the moment Craft applies the change on every environment.

const FL_PH_PLAIN = 'craft\\fields\\PlainText';
const FL_PH_CK = 'craft\\ckeditor\\Field';
const FL_PH_LINK = 'craft\\fields\\Link';

// Pre:  $elements maps a layout element uid => its field uid
// Post: returns a field layout config holding them as custom field elements, in one tab
function fl_ph_layout(array $elements): array
{
    $list = [];
    foreach ($elements as $uid => $fieldUid) {
        $list[] = ['type' => 'craft\\fieldlayoutelements\\CustomField', 'fieldUid' => $fieldUid, 'uid' => $uid];
    }

    return ['tabs' => [['name' => 'Content', 'elements' => [...$list, ['type' => 'craft\\fieldlayoutelements\\entries\\EntryTitleField', 'uid' => 'title-uid']]]]];
}

// Pre:  none
// Post: returns a field lookup of four fields: fl_excerpt and fl_simpleLabel plain text, fl_inline_text and
//       fl_simple_rich_text as $kit (CKEditor's by default), fl_link a link
function fl_ph_fields(string $kit = FL_PH_CK): Closure
{
    $fields = [
        'f-excerpt' => ['fl_excerpt', FL_PH_PLAIN],
        'f-label' => ['fl_simpleLabel', FL_PH_PLAIN],
        'f-inline' => ['fl_inline_text', $kit],
        'f-rich' => ['fl_simple_rich_text', $kit],
        'f-link' => ['fl_link', FL_PH_LINK],
    ];

    return static fn (string $uid): ?array => $fields[$uid] ?? null;
}

describe('when a stored value\'s reader becomes HTML', function () {
    it('is a kit rich text field\'s type going from plain text to CKEditor\'s', function () {
        expect(PlainToHtml::becomesHtml('fl_inline_text', FL_PH_PLAIN, FL_PH_CK))->toBeTrue()
            ->and(PlainToHtml::becomesHtml('fl_simple_rich_text', FL_PH_PLAIN, FL_PH_CK))->toBeTrue()
            ->and(PlainToHtml::becomesHtml('fl_inline_text', FL_PH_CK, FL_PH_CK))->toBeFalse()
            ->and(PlainToHtml::becomesHtml('fl_inline_text', null, FL_PH_CK))->toBeFalse()
            ->and(PlainToHtml::becomesHtml('fl_excerpt', FL_PH_PLAIN, FL_PH_CK))->toBeFalse()
            ->and(PlainToHtml::becomesHtml('fl_inline_text', FL_PH_CK, FL_PH_PLAIN))->toBeFalse();
    });

    it('is a layout element moving from a plain text field to a kit rich text field', function () {
        $old = fl_ph_layout(['e-title' => 'f-label', 'e-text' => 'f-excerpt', 'e-body' => 'f-rich', 'e-cta' => 'f-label']);
        $new = fl_ph_layout(['e-title' => 'f-inline', 'e-text' => 'f-rich', 'e-body' => 'f-inline', 'e-cta' => 'f-link', 'e-new' => 'f-inline']);

        expect(PlainToHtml::switched($old, $new, fl_ph_fields()))->toBe(['e-title', 'e-text']);
    });

    it('is no move to a kit rich text field that is still plain text (a site without CKEditor)', function () {
        $old = fl_ph_layout(['e-title' => 'f-label']);
        $new = fl_ph_layout(['e-title' => 'f-inline']);

        expect(PlainToHtml::switched($old, $new, fl_ph_fields(FL_PH_PLAIN)))->toBe([]);
    });
});

describe('the values converted', function () {
    it('escapes each stored string as toHtml() writes it, and leaves what toHtml() wrote, and anything not a string', function () {
        $rows = [
            ['elementId' => 1, 'siteId' => 1, 'layoutElementUid' => 'e-title', 'raw' => 'Fast <img src=x onerror=alert(1)> builds'],
            ['elementId' => 2, 'siteId' => 1, 'layoutElementUid' => 'e-title', 'raw' => '<p>Already &lt;b&gt; escaped</p>'],
            ['elementId' => 3, 'siteId' => 1, 'layoutElementUid' => 'e-title', 'raw' => null],
            ['elementId' => 4, 'siteId' => 1, 'layoutElementUid' => 'e-title', 'raw' => ['not', 'text']],
        ];

        expect(PlainToHtml::writes($rows))->toBe([
            ['elementId' => 1, 'siteId' => 1, 'layoutElementUid' => 'e-title', 'html' => '<p>Fast &lt;img src=x onerror=alert(1)&gt; builds</p>'],
        ]);
    });

    it('writes nothing on its own output, so a second apply changes nothing', function () {
        $once = PlainToHtml::writes([['elementId' => 1, 'siteId' => 1, 'layoutElementUid' => 'e', 'raw' => "One\n\nTwo <script>"]]);
        $again = PlainToHtml::writes([['elementId' => 1, 'siteId' => 1, 'layoutElementUid' => 'e', 'raw' => $once[0]['html']]]);

        expect($once[0]['html'])->toBe('<p>One</p><p>Two &lt;script&gt;</p>')
            ->and($again)->toBe([]);
    });

    it('tells a long text toHtml() wrote, where one regex over it would run out of JIT stack', function () {
        $long = RichTextFields::toHtml(str_repeat('word & more ', 1000) . "\n\n" . implode("\n\n", array_fill(0, 100, 'A short paragraph <b>.')));

        expect(strlen($long))->toBeGreaterThan(14000)
            ->and(RichTextFields::isTextHtml($long))->toBeTrue()
            ->and(PlainToHtml::writes([['elementId' => 1, 'siteId' => 1, 'layoutElementUid' => 'e', 'raw' => $long]]))->toBe([]);
    });

    it('takes CKEditor\'s field by its name, whether its package loads or not', function () {
        expect(PlainToHtml::holdsHtml(RichTextFields::CKEDITOR_FIELD))->toBeTrue()
            ->and(PlainToHtml::holdsHtml(FL_PH_PLAIN))->toBeFalse();
    });

    it('tells the HTML toHtml() writes from any other', function () {
        foreach (['', '<p>a</p>', '<p>a<br>b</p><p>c &amp; d &lt;e&gt; "f" \'g\'</p>'] as $html) {
            expect(RichTextFields::isTextHtml($html))->toBeTrue();
        }
        foreach (['plain', 'a & b', '<p onclick="x">a</p>', '<p><strong>a</strong></p>', '<p>a</p><script>x</script>', '<p>&nbsp;</p>', '<p>a</p>b<p>c</p>', '<p>a<br/></p>'] as $value) {
            expect(RichTextFields::isTextHtml($value))->toBeFalse();
        }
    });
});

describe('the listeners', function () {
    it('sit on Craft\'s two before events, whether CKEditor is installed or not', function () {
        $source = (string) file_get_contents(dirname(__DIR__, 2) . '/src/BaseFields.php');
        $ckeditorOnly = substr($source, (int) strpos($source, 'if (RichTextFields::enabled())'), 400);

        expect($source)->toContain('Fields::EVENT_BEFORE_APPLY_FIELD_SAVE, [PlainToHtml::class, \'onFieldApply\']')
            ->and($source)->toContain('Fields::EVENT_BEFORE_SAVE_FIELD_LAYOUT, [PlainToHtml::class, \'onLayoutSave\']')
            ->and($ckeditorOnly)->not->toContain('PlainToHtml');
    });
});
