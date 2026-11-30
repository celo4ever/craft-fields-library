<?php

use craft\elements\GlobalSet;
use craft\fields\Matrix;

// A double of Craft's fields, entries and globals services over a site's objects, which records every save and
// delete: the tests of what a package owns and removes (ContentModelApplier) use it.

require_once dirname(__DIR__, 2) . '/vendor/yiisoft/yii2/Yii.php';
require_once dirname(__DIR__, 2) . '/vendor/craftcms/cms/src/Craft.php';

// Pre:  $objects are the site's objects [kind (field, matrix (a Matrix field), entryType or globalSet), uid, handle, and
//       for an entry type optionally its layout's custom field elements: their uids, or element uid => field uid]
// Post: Craft::$app is a double of the fields, entries and globals services over them; returns the list each save
//       and delete is recorded in, as "<method> <handle>"
function fl_cma_craft(array $objects): ArrayObject
{
    $calls = new ArrayObject();
    $make = static function (string $kind, string $uid, string $handle, ?array $layout): object {
        if ($layout !== null) {
            return new class ($uid, $handle, $layout) {
                // Pre:  $layout are its layout's custom field element uids
                public function __construct(public string $uid, public string $handle, private readonly array $layout)
                {
                }

                public function getFieldLayout(): object
                {
                    return new class ($this->layout) {
                        public function __construct(private readonly array $elements)
                        {
                        }

                        public function getCustomFieldElements(): array
                        {
                            $list = array_is_list($this->elements) ? array_fill_keys($this->elements, null) : $this->elements;

                            return array_map(static fn (string $uid, ?string $fieldUid): object => new class ($uid, $fieldUid) {
                                public function __construct(public string $uid, private readonly ?string $fieldUid)
                                {
                                }

                                public function getFieldUid(): ?string
                                {
                                    return $this->fieldUid;
                                }
                            }, array_keys($list), array_values($list));
                        }
                    };
                }
            };
        }
        $object = match ($kind) {
            'globalSet' => (new ReflectionClass(GlobalSet::class))->newInstanceWithoutConstructor(),
            'matrix' => (new ReflectionClass(Matrix::class))->newInstanceWithoutConstructor(),
            default => new stdClass(),
        };
        $object->uid = $uid;
        $object->handle = $handle;

        return $object;
    };
    $site = [];
    foreach ($objects as $object) {
        $site[$object[0] === 'matrix' ? 'field' : $object[0]][] = $make($object[0], $object[1], $object[2], $object[3] ?? null);
    }
    $service = static fn (array $list): object => new class ($list, $calls) {
        // Pre:  $list are a kind's objects; $calls records the writes
        public function __construct(private readonly array $list, private readonly ArrayObject $calls)
        {
        }

        // Pre:  $method is a lookup (…ByUid, …ByHandle, getAllSets) or a write (save…, delete…)
        // Post: a lookup answers from the list; a write is recorded and succeeds
        public function __call(string $method, array $args): mixed
        {
            if (str_starts_with($method, 'save') || str_starts_with($method, 'delete')) {
                $this->calls[] = "{$method} {$args[0]->handle}";

                return true;
            }
            if ($method === 'getAllSets') {
                return $this->list;
            }
            $key = str_ends_with($method, 'ByUid') ? 'uid' : 'handle';

            return array_values(array_filter($this->list, static fn (object $o): bool => $o->{$key} === $args[0]))[0] ?? null;
        }
    };
    Craft::$app = new class ($service($site['field'] ?? []), $service($site['entryType'] ?? []), $service($site['globalSet'] ?? [])) {
        // Pre:  the three services' doubles
        public function __construct(private readonly object $fields, private readonly object $entries, private readonly object $globals)
        {
        }

        public function getFields(): object
        {
            return $this->fields;
        }

        public function getEntries(): object
        {
            return $this->entries;
        }

        public function getGlobals(): object
        {
            return $this->globals;
        }
    };

    return $calls;
}
