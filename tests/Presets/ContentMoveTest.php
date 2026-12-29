<?php

use celo4ever\fieldslibrary\services\ContentMove;

require_once dirname(__DIR__, 2) . '/vendor/yiisoft/yii2/Yii.php';
require_once dirname(__DIR__, 2) . '/vendor/craftcms/cms/src/Craft.php';

afterEach(function () {
    Craft::$app = null;
});

function fl_cm_fake_db(): ArrayObject
{
    $events = new ArrayObject();
    $db = new class ($events) {
        public function __construct(private readonly ArrayObject $events)
        {
        }

        public function beginTransaction(): object
        {
            $this->events[] = 'begin';

            return new class ($this->events) {
                public function __construct(private readonly ArrayObject $events)
                {
                }

                public function commit(): void
                {
                    $this->events[] = 'commit';
                }

                public function rollBack(): void
                {
                    $this->events[] = 'rollBack';
                }
            };
        }
    };
    Craft::$app = new class ($db) {
        public function __construct(private readonly object $db)
        {
        }

        public function getDb(): object
        {
            return $this->db;
        }
    };

    return $events;
}

it('commits the DB transaction when all ContentMove row updates succeed', function () {
    $events = fl_cm_fake_db();
    $from = '11111111-1111-4111-8111-111111111111';
    $to = '22222222-2222-4222-8222-222222222222';
    $written = [];

    $moved = ContentMove::moveInTransaction(
        ['10:1' => ['field-a'], '20:1' => ['field-a']],
        [$from => $to],
        static fn (int $elementId, int $siteId): array => [
            'id' => $elementId * 10 + $siteId,
            'content' => json_encode(['field-a' => $from]),
        ],
        static function (int $id, array $next) use (&$written): void {
            $written[$id] = $next;
        },
    );

    expect($moved)->toBe(2)
        ->and($events->getArrayCopy())->toBe(['begin', 'commit'])
        ->and($written)->toBe([
            101 => ['field-a' => $to],
            201 => ['field-a' => $to],
        ]);
});

it('rolls back the DB transaction when an update throws', function () {
    $events = fl_cm_fake_db();
    $from = '11111111-1111-4111-8111-111111111111';
    $to = '22222222-2222-4222-8222-222222222222';
    $count = 0;

    $call = static fn () => ContentMove::moveInTransaction(
        ['10:1' => ['field-a'], '20:1' => ['field-a']],
        [$from => $to],
        static fn (int $elementId, int $siteId): array => [
            'id' => $elementId * 10 + $siteId,
            'content' => json_encode(['field-a' => $from]),
        ],
        static function () use (&$count): void {
            if (++$count === 2) {
                throw new \RuntimeException('DB write failed');
            }
        },
    );

    expect($call)->toThrow(\RuntimeException::class, 'DB write failed')
        ->and($events->getArrayCopy())->toBe(['begin', 'rollBack']);
});
