<?php

use craft\base\Element;
use craft\base\FieldInterface;
use craft\fields\ContentBlock;
use craft\fields\PlainText;
use craft\models\FieldLayout;
use celo4ever\fieldslibrary\render\SiteReader;
use celo4ever\fieldslibrary\tests\Render\Support\FakeLink;

// A Craft element built without the application: its fields are $fields (handle => field), and each read records
// whether it had other elements of its query result at that moment.
final class FlSrtCraftElement extends Element
{
    /** @var array<string, bool> */
    public array $readWithSiblings = [];

    // Pre:  $fields maps handles to fields built without the application
    // Post: the element is ready, with no constructor of Craft's run
    public function __construct(private readonly array $fields)
    {
    }

    // Pre:  none
    // Post: returns a layout whose fields are $fields
    public function getFieldLayout(): ?FieldLayout
    {
        return new class ($this->fields) extends FieldLayout {
            public function __construct(private readonly array $byHandle)
            {
            }

            public function getFieldByHandle(string $handle): ?FieldInterface
            {
                return $this->byHandle[$handle] ?? null;
            }
        };
    }

    // Pre:  none
    // Post: records whether the element had siblings when $fieldHandle was read; returns its handle
    public function getFieldValue(string $fieldHandle): mixed
    {
        $this->readWithSiblings[$fieldHandle] = $this->elementQueryResult !== null;

        return $fieldHandle;
    }
}

// Pre:  $fields maps the handles of the element's field layout to their values; $attributes are its own
// Post: returns an element-like object: its attributes as public properties, its custom fields through
//       getFieldLayout()->getFieldByHandle() and getFieldValue(), as Craft's elements expose them
function fl_srt_element(array $attributes, array $fields): object
{
    $element = new class ($fields) {
        public ?string $name = null;
        public ?string $title = null;

        public function __construct(private readonly array $fields)
        {
        }

        public function getFieldLayout(): object
        {
            return new class ($this->fields) {
                public function __construct(private readonly array $fields)
                {
                }

                public function getFieldByHandle(string $handle): ?object
                {
                    return array_key_exists($handle, $this->fields) ? new \stdClass() : null;
                }
            };
        }

        public function getFieldValue(string $handle): mixed
        {
            return $this->fields[$handle] ?? null;
        }
    };
    foreach ($attributes as $key => $value) {
        $element->$key = $value;
    }

    return $element;
}

describe('SiteReader::attribute', function () {
    it('reads a custom field ahead of an element attribute of the same name', function () {
        $company = fl_srt_element(['name' => 'Company'], ['name' => 'Estudio Vela']);

        expect((new SiteReader())->attribute($company, 'name'))->toBe('Estudio Vela');
    });

    it('gives an empty custom field as empty, not the attribute it shadows', function () {
        $company = fl_srt_element(['name' => 'Company'], ['name' => null]);

        expect((new SiteReader())->attribute($company, 'name'))->toBeNull();
    });

    it('reads the attribute when the field layout has no field of that handle', function () {
        $entry = fl_srt_element(['title' => 'About'], ['fl_simpleLabel' => 'Label']);

        expect((new SiteReader())->attribute($entry, 'title'))->toBe('About')
            ->and((new SiteReader())->attribute($entry, 'fl_simpleLabel'))->toBe('Label');
    });

    it('reads a ContentBlock field of an element alone, and gives the element its query result back', function () {
        $field = static fn (string $class): object => (new \ReflectionClass($class))->newInstanceWithoutConstructor();
        $section = new FlSrtCraftElement(['fl_titles' => $field(ContentBlock::class), 'fl_label' => $field(PlainText::class)]);
        $other = new FlSrtCraftElement([]);
        $section->elementQueryResult = [$section, $other];
        $reader = new SiteReader();

        expect($reader->attribute($section, 'fl_titles'))->toBe('fl_titles')
            ->and($reader->attribute($section, 'fl_label'))->toBe('fl_label')
            // Craft's batch read of its siblings' ContentBlocks builds each block without its owner (six queries a
            // block); read alone, one query.
            ->and($section->readWithSiblings)->toBe(['fl_titles' => false, 'fl_label' => true])
            ->and($section->elementQueryResult)->toBe([$section, $other]);
    });

    it('reads @global paths through the same rule', function () {
        $company = fl_srt_element(['name' => 'Company'], ['name' => '']);
        $reader = new SiteReader(static fn (string $handle): ?object => $handle === 'fl_company' ? $company : null);

        expect($reader->read(null, '@global:fl_company.name'))->toBe('');
    });

    it('reads an attribute a global set has only through its getter: its site\'s name, the nav\'s home link without a logo', function () {
        $company = new class () {
            public function getSite(): object
            {
                return (object) ['name' => 'Estudio Vela'];
            }
        };
        $reader = new SiteReader(static fn (string $handle): ?object => $handle === 'fl_company' ? $company : null);

        expect($reader->read(null, '@global:fl_company.site.name'))->toBe('Estudio Vela');
    });
});

describe('SiteReader: an entry type a Matrix field aliases (Craft 5.6+)', function () {
    // An aliased type is a clone carrying the alias's handle, with the global type it came from as $original.
    $global = (object) ['handle' => 'fl_cta_module', 'original' => null];
    $alias = (object) ['handle' => 'promo', 'original' => $global];

    it('finds the block\'s component by the global handle, through getType() or a type property', function () use ($alias) {
        $byGetter = new class ($alias) {
            public function __construct(private readonly object $type)
            {
            }

            public function getType(): object
            {
                return $this->type;
            }
        };

        expect((new SiteReader())->entryTypeHandle($byGetter))->toBe('fl_cta_module')
            ->and((new SiteReader())->entryTypeHandle((object) ['type' => $alias]))->toBe('fl_cta_module');
    });

    it('reads a type.handle path as the global handle, and an unaliased type as it is', function () use ($global, $alias) {
        expect((new SiteReader())->read((object) ['type' => $alias], 'type.handle'))->toBe('fl_cta_module')
            ->and((new SiteReader())->read((object) ['type' => $global], 'type.handle'))->toBe('fl_cta_module')
            ->and(SiteReader::originalType('text'))->toBe('text');
    });
});

describe('SiteReader::icon', function () {
    it('inlines a site icon by its plain file name only', function () {
        $loaded = [];
        $reader = new SiteReader(iconLoader: static function (string $name) use (&$loaded): string {
            $loaded[] = $name;

            return $name === 'arrow-right.svg' ? '<svg class="bi"></svg>' : '';
        });

        expect($reader->icon('arrow-right.svg'))->toBe('<svg class="bi"></svg>')
            ->and($reader->icon('../secret.svg'))->toBe('')
            ->and($reader->icon('icons/arrow.svg'))->toBe('')
            ->and($reader->icon('arrow.png'))->toBe('')
            ->and($reader->icon('missing.svg'))->toBe('')
            ->and($loaded)->toBe(['arrow-right.svg', 'missing.svg'])
            ->and((new SiteReader())->icon('arrow-right.svg'))->toBe('');
    });
});

describe('SiteReader::link', function () {
    it('gives no link for an element, whose text is its title and not a URL', function () {
        $block = new FlSrtCraftElement([]);
        $block->title = 'Content Block 897';

        expect((new SiteReader())->link($block))->toBeNull();
    });

    it('gives the link of a URL string and of a LinkData value', function () {
        $reader = new SiteReader();

        expect($reader->link('https://example.com/contacto')?->url)->toBe('https://example.com/contacto')
            ->and($reader->link(new FakeLink('https://example.com/contacto', 'Hablemos'))?->label)->toBe('Hablemos');
    });
});

describe('SiteReader AssetQuery secondary-site fallback', function () {
    $makeAssetQuery = static fn (int|string|null $siteId, array $currentItems, array $allItems): object => new class ($siteId, $currentItems, $allItems) {
        public bool $isAssetQuery = true;

        public bool $uniqueCalled = false;

        /** @var list<int|string|null> */
        public array $siteIdCalls = [];

        public function __construct(
            public int|string|null $siteId,
            private readonly array $currentItems,
            private readonly array $allItems,
        ) {
        }

        public function siteId(int|string|null $value): static
        {
            $this->siteIdCalls[] = $value;
            $this->siteId = $value;

            return $this;
        }

        public function unique(bool $value = true): static
        {
            $this->uniqueCalled = $value;

            return $this;
        }

        public function all(): array
        {
            return $this->siteId === '*' ? $this->allItems : $this->currentItems;
        }

        public function one(): mixed
        {
            $items = $this->all();

            return $items[0] ?? null;
        }
    };

    it('falls back to siteId("*") and unique() when a secondary-site AssetQuery is empty', function () use ($makeAssetQuery) {
        $asset = (object) ['id' => 47];
        $q = $makeAssetQuery(2, [], [$asset]);
        $reader = new SiteReader();

        expect($reader->all($q))->toBe([$asset])
            ->and($reader->one($q))->toBe($asset)
            ->and($q->siteId)->toBe(2)
            ->and($q->siteIdCalls)->toBe([]);
    });

    it('keeps current-site results without falling back when already populated', function () use ($makeAssetQuery) {
        $translated = (object) ['id' => 99];
        $fallback = (object) ['id' => 47];
        $q = $makeAssetQuery(2, [$translated], [$fallback]);
        $reader = new SiteReader();

        expect($reader->all($q))->toBe([$translated])
            ->and($reader->one($q))->toBe($translated);
    });
});
