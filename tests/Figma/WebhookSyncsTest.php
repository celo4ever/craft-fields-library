<?php

use celo4ever\fieldslibrary\figma\sync\WebhookSyncs;
use yii\caching\ArrayCache;
use yii\mutex\Mutex;

require_once dirname(__DIR__, 2) . '/vendor/yiisoft/yii2/Yii.php';

// The webhook receiver's syncs of a file (SECURITY-REVIEW-2026-10.md F11): an event never waits for another's sync, a
// burst of events is coalesced, and syncs of one file are at least WebhookSyncs::INTERVAL apart. Another worker's event
// is simulated by calling handle() while a sync or a wait runs; the clock is fake.

/**
 * A mutex in memory: a held lock refuses any other acquire, as a database lock does.
 */
final class FlWsMutex extends Mutex
{
    /** @var array<string, true> */
    public array $held = [];

    // Pre:  none
    // Post: takes the lock unless it is held; never waits
    protected function acquireLock($name, $timeout = 0): bool
    {
        if (isset($this->held[$name])) {
            return false;
        }
        $this->held[$name] = true;

        return true;
    }

    // Pre:  none
    // Post: the lock is free
    protected function releaseLock($name): bool
    {
        unset($this->held[$name]);

        return true;
    }
}

// Pre:  $arrivals are the times other events of file F reach the site; $syncTakes how long a sync takes; $calls the
//       Figma calls each sync says it made (null: it does not say)
// Post: returns [the syncs' start times, the log lines, how long each handle() of an arrival took] after an event at
//       time 100 and every arrival, each delivered when the fake clock passes it (during a sync or a wait)
function fl_ws_run(array $arrivals, float $syncTakes, ?int $calls = null): array
{
    $clock = 100.0;
    $starts = [];
    $log = [];
    $returns = [];
    $syncs = null;
    $advance = static function (float $to) use (&$clock, &$arrivals, &$syncs, &$returns): void {
        while ($arrivals !== [] && $arrivals[0] <= $to) {
            $clock = array_shift($arrivals);
            $before = $clock;
            $syncs->handle('F', 'FILE_UPDATE', $clock, static fn () => null);
            $returns[] = $clock - $before;
        }
        $clock = $to;
    };
    $syncs = new WebhookSyncs(
        new FlWsMutex(),
        new ArrayCache(),
        static function () use (&$clock): float {
            return $clock;
        },
        static function (float $seconds) use (&$clock, $advance): void {
            $advance($clock + $seconds);
        },
        static function (string $line) use (&$log): void {
            $log[] = $line;
        },
    );
    $syncs->handle('F', 'FILE_UPDATE', 100.0, static function () use (&$clock, &$starts, $advance, $syncTakes, $calls): ?int {
        $starts[] = $clock;
        $advance($clock + $syncTakes);

        return $calls;
    });

    return [$starts, $log, $returns];
}

describe('the webhook receiver\'s syncs', function () {
    it('coalesce a burst: the events of a running sync return at once and make one sync more, INTERVAL after the first', function () {
        [$starts, $log, $returns] = fl_ws_run([100.1, 100.2, 100.3, 100.4, 100.5, 100.6, 100.7], 1.0);

        expect($starts)->toBe([100.0, 100.0 + WebhookSyncs::INTERVAL])
            ->and($returns)->toBe(array_fill(0, 7, 0.0))
            ->and($log)->toBe(array_fill(0, 7, 'Figma webhook FILE_UPDATE on F: a sync of the file is running, and it syncs again after it.'));
    });

    it('space the syncs of a file whose line keeps many sets by the Figma calls each made, within Tier 1 (SECURITY-REVIEW-2026-11.md F20)', function () {
        [$two] = fl_ws_run([100.5], 1.0, 2);
        [$six] = fl_ws_run([100.5], 1.0, 6);

        expect($two)->toBe([100.0, 100.0 + WebhookSyncs::INTERVAL])
            ->and($six)->toBe([100.0, 100.0 + 6 * WebhookSyncs::PER_CALL])
            ->and(60 / WebhookSyncs::PER_CALL)->toBeLessThan(10.0);
    });

    it('space a stream\'s syncs by INTERVAL at least, and cover its last event', function () {
        $arrivals = array_map(static fn (int $i): float => 100.0 + 0.6 * $i, range(1, 12));
        [$starts] = fl_ws_run($arrivals, 0.8);
        $gaps = array_map(static fn (float $a, float $b): float => $b - $a, array_slice($starts, 0, -1), array_slice($starts, 1));

        expect(count($starts))->toBe(2)
            ->and(min($gaps))->toBeGreaterThanOrEqual(WebhookSyncs::INTERVAL)
            ->and(end($starts))->toBeGreaterThanOrEqual(end($arrivals));
    });

    it('sync nothing for an event a sync that began after it covers', function () {
        $cache = new ArrayCache();
        $cache->set('fields-library:figma-sync:F:began', 200.0);
        $log = [];
        $synced = 0;
        (new WebhookSyncs(new FlWsMutex(), $cache, static fn (): float => 201.0, static function (float $s): void {
        }, static function (string $line) use (&$log): void {
            $log[] = $line;
        }))->handle('F', 'DEV_MODE_STATUS_UPDATE', 150.0, static function () use (&$synced): void {
            $synced++;
        });

        expect($synced)->toBe(0)
            ->and($log)->toBe(['Figma webhook DEV_MODE_STATUS_UPDATE on F: already synced by a sync that began after it.']);
    });
});
