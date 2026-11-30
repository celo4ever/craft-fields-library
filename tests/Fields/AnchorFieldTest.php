<?php

use craft\elements\Entry;
use craft\fields\PlainText;
use celo4ever\fieldslibrary\fields\AnchorField;

require_once dirname(__DIR__, 2) . '/vendor/yiisoft/yii2/Yii.php';
require_once dirname(__DIR__, 2) . '/vendor/craftcms/cms/src/Craft.php';

// A Section's anchor (fl_anchor): the word a link jumps to, rendered as the Section's id. It is stored as plain text and
// refused on save unless a link can write it as typed.

describe('AnchorField', function () {
    it('is Craft\'s plain text, which stores it trimmed, or nothing when blank', function () {
        expect(new AnchorField(['handle' => 'anchor', 'name' => 'Anchor']))->toBeInstanceOf(PlainText::class);
    });

    it('accepts lowercase words of letters and numbers joined by hyphens, starting with a letter, and no anchor', function (?string $anchor) {
        expect(AnchorField::accepts($anchor))->toBeTrue();
    })->with(['contact', 'our-team', 'section-2', 'faq', 'flow', null]);

    it('refuses what a link cannot write as typed, and the plugin\'s own ids', function (string $anchor) {
        expect(AnchorField::accepts($anchor))->toBeFalse();
    })->with(['Contact', 'our team', '#contact', '-contact', 'contact-', 'our--team', '2024', 'contáct', 'fl-nav-1-menu', 'fl-']);

    it('keeps the plain text\'s length rule before its own', function () {
        $rules = (new AnchorField(['handle' => 'anchor', 'name' => 'Anchor', 'charLimit' => 60]))->getElementValidationRules();

        expect($rules)->toHaveCount(2)
            ->and($rules[0])->toMatchArray([0 => 'string', 'max' => 60]);
    });

    it('reports a refused anchor on its field when Craft validates the element, and nothing for one a link can write', function (?string $value, int $errors) {
        $field = new AnchorField(['handle' => 'anchor', 'name' => 'Anchor']);
        $element = $this->createMock(Entry::class);
        $element->method('getFieldValue')->with('anchor')->willReturn($value);
        $element->expects($this->exactly($errors))->method('addError')->with('field:anchor', $this->stringContains('takes lowercase letters, numbers and hyphens'));

        ($field->getElementValidationRules()[1][0])($element);
    })->with([['Contact', 1], ['fl-nav', 1], ['our team', 1], ['contact', 0], [null, 0]]);

    it('refuses an anchor another Section of the same page already uses, and lets each Section keep its own (launch decision 11)', function () {
        expect(AnchorField::taken('pricing', ['overview', 'pricing']))->toBeTrue()
            ->and(AnchorField::taken('faq', ['overview', 'pricing']))->toBeFalse();

        $field = new AnchorField(['handle' => 'anchor', 'name' => 'Anchor']);
        $matrix = (new ReflectionClass(craft\fields\Matrix::class))->newInstanceWithoutConstructor();
        $matrix->handle = 'sections';
        $section = function (?int $id, ?string $anchor) {
            $entry = $this->createMock(Entry::class);
            $entry->id = $id;
            $entry->method('getFieldValue')->with('anchor')->willReturn($anchor);
            $entry->method('getCanonicalId')->willReturn($id);

            return $entry;
        };
        $other = $section(2, 'pricing');
        $element = $section(3, 'pricing');
        $page = $this->createMock(Entry::class);
        $page->method('getFieldValue')->with('sections')->willReturn([$section(1, 'overview'), $other, $element]);
        $element->method('getOwner')->willReturn($page);
        $element->method('getField')->willReturn($matrix);
        $element->expects($this->once())->method('addError')->with('field:anchor', $this->stringContains('#pricing'));

        ($field->getElementValidationRules()[1][0])($element);

        $alone = $section(4, 'faq');
        $alone->method('getOwner')->willReturn($page);
        $alone->method('getField')->willReturn($matrix);
        $alone->expects($this->never())->method('addError');

        ($field->getElementValidationRules()[1][0])($alone);
    });
});
