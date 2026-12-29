<?php

use celo4ever\fieldslibrary\figma\sync\WebhookRetry;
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

/**
 * A cache in memory that records how long each value it is given lives.
 */
final class FlWrCache extends ArrayCache
{
    /** @var list<int> */
    public array $durations = [];

    // Pre:  none
    // Post: stores the value as ArrayCache does, its duration recorded
    protected function setValue($key, $value, $duration): bool
    {
        $this->durations[] = $duration;

        return parent::setValue($key, $value, $duration);
    }
}

// Pre:  a sync of file K for an event at time 100, $attempt 0 the receiver's or a retry's number, was handled: $done
//       WebhookSyncs::handle()'s answer, $retry LineApi::retry() of its failure; $marked whether a chain's mark is set
// Post: returns what WebhookRetry::chain() leaves: the mark, the durations it was set for, the jobs queued (each its
//       attempt, delay, file, event and arrival) and the lines logged (each its level and line)
function fl_wr_chain(int $attempt, bool $done, ?int $retry, bool $marked): array
{
    $cache = new FlWrCache();
    $mark = 'fields-library:figma-sync:K:retry';
    if ($marked) {
        $cache->set($mark, true);
        $cache->durations = [];
    }
    $queued = [];
    $logged = [];
    (new WebhookRetry(['fileKey' => 'K', 'event' => 'FILE_UPDATE', 'arrived' => 100.0, 'attempt' => $attempt]))->chain(
        $done,
        $retry,
        $cache,
        static function (WebhookRetry $job, int $delay) use (&$queued): void {
            $queued[] = [$job->attempt, $delay, $job->fileKey, $job->event, $job->arrived];
        },
        static function (string $level, string $line) use (&$logged): void {
            $logged[] = [$level, $line];
        },
    );

    return ['marked' => $cache->exists($mark), 'durations' => $cache->durations, 'queued' => $queued, 'logged' => $logged];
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
        $cache->set('fields-library:figma-sync:F:synced', 200.0);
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

    it('leave the events of a sync that fails pending, so the next handle syncs them, INTERVAL after the failed one (F17)', function () {
        $clock = 100.0;
        $starts = [];
        $syncs = new WebhookSyncs(new FlWsMutex(), new ArrayCache(), static function () use (&$clock): float {
            return $clock;
        }, static function (float $seconds) use (&$clock): void {
            $clock += $seconds;
        }, static function (string $line): void {
        });
        $sync = static function (bool|int $made) use (&$clock, &$starts): \Closure {
            return static function () use ($made, &$clock, &$starts): bool|int {
                $starts[] = $clock;
                $clock += 2.0;

                return $made;
            };
        };
        $failed = $syncs->handle('F', 'FILE_UPDATE', 100.0, $sync(false));
        $clock = 105.0;
        $retried = $syncs->handle('F', 'FILE_UPDATE', 100.0, $sync(1));
        $covered = $syncs->handle('F', 'FILE_UPDATE', 100.0, $sync(1));

        expect([$failed, $retried, $covered])->toBe([false, true, true])
            ->and($starts)->toBe([100.0, 100.0 + WebhookSyncs::INTERVAL]);
    });

    it('keep an event that arrives during a failing sync pending too, and sync once for both (F17)', function () {
        $clock = 100.0;
        $starts = [];
        $syncs = null;
        $later = null;
        $syncs = new WebhookSyncs(new FlWsMutex(), new ArrayCache(), static function () use (&$clock): float {
            return $clock;
        }, static function (float $seconds) use (&$clock): void {
            $clock += $seconds;
        }, static function (string $line): void {
        });
        $failed = $syncs->handle('F', 'FILE_UPDATE', 100.0, static function () use (&$clock, &$starts, &$syncs, &$later): bool {
            $starts[] = $clock;
            $clock = 101.0;
            $later = $syncs->handle('F', 'FILE_UPDATE', 101.0, static fn (): int => 1);
            $clock = 102.0;

            return false;
        });
        $clock = 130.0;
        $retried = $syncs->handle('F', 'FILE_UPDATE', 100.0, static function () use (&$clock, &$starts): int {
            $starts[] = $clock;

            return 1;
        });
        $clock = 131.0;
        $covered = $syncs->handle('F', 'FILE_UPDATE', 101.0, static function () use (&$clock, &$starts): int {
            $starts[] = $clock;

            return 1;
        });

        expect([$failed, $later, $retried, $covered])->toBe([false, true, true, true])
            ->and($starts)->toBe([100.0, 130.0]);
    });

    it('retry a failed sync 1, 5 and 30 minutes later, or after Figma\'s longer Retry-After, and give up past an hour or a third retry (F17)', function () {
        expect([WebhookRetry::delay(1, 0), WebhookRetry::delay(2, 0), WebhookRetry::delay(3, 0), WebhookRetry::delay(4, 0)])->toBe([60, 300, 1800, null])
            ->and([WebhookRetry::delay(1, 120), WebhookRetry::delay(3, 600), WebhookRetry::delay(1, 3600), WebhookRetry::delay(1, 3601)])->toBe([120, 1800, 3600, null])
            // One chain of retries per file: its mark outlives the longest chain, so a crashed job frees the file later.
            ->and(WebhookRetry::MARK_TTL)->toBeGreaterThan(3 * WebhookRetry::MAX_WAIT);
    });

    it('queue the first retry when the receiver\'s sync fails for a moment, marking the file\'s chain (F17)', function () {
        expect(fl_wr_chain(0, false, 0, false))->toBe([
            'marked' => true,
            'durations' => [WebhookRetry::MARK_TTL],
            'queued' => [[1, 60, 'K', 'FILE_UPDATE', 100.0]],
            'logged' => [['info', 'Figma webhook FILE_UPDATE on K: retry 1 queued in 60 s.']],
        ])
            ->and(fl_wr_chain(0, false, 120, false)['queued'])->toBe([[1, 120, 'K', 'FILE_UPDATE', 100.0]]);
    });

    it('queue the next retry when a retry fails for a moment, its own chain\'s mark set again (F17)', function () {
        expect(fl_wr_chain(1, false, 0, true))->toBe([
            'marked' => true,
            'durations' => [WebhookRetry::MARK_TTL],
            'queued' => [[2, 300, 'K', 'FILE_UPDATE', 100.0]],
            'logged' => [['info', 'Figma webhook FILE_UPDATE on K: retry 2 queued in 300 s.']],
        ])
            ->and(fl_wr_chain(2, false, 600, true)['queued'])->toBe([[3, 1800, 'K', 'FILE_UPDATE', 100.0]]);
    });

    it('queue nothing when the receiver\'s sync fails while a chain is marked: that chain syncs its event too (F17)', function () {
        expect(fl_wr_chain(0, false, 0, true))->toBe([
            'marked' => true,
            'durations' => [],
            'queued' => [],
            'logged' => [['info', 'Figma webhook FILE_UPDATE on K: a retry of the file is queued already, and it syncs this event too.']],
        ]);
    });

    it('give up after a third retry or a Retry-After over an hour, clearing the mark and naming «Check Figma» (F17)', function () {
        expect(fl_wr_chain(3, false, 0, true))->toBe([
            'marked' => false,
            'durations' => [],
            'queued' => [],
            'logged' => [['warning', 'Figma webhook FILE_UPDATE on K: not retried, 3 retries failed: «Check Figma» on the file\'s Imports page syncs it.']],
        ])
            ->and(fl_wr_chain(1, false, 3601, true))->toBe([
                'marked' => false,
                'durations' => [],
                'queued' => [],
                'logged' => [['warning', 'Figma webhook FILE_UPDATE on K: not retried, Figma asks to wait 3601 s: «Check Figma» on the file\'s Imports page syncs it.']],
            ])
            ->and(fl_wr_chain(0, false, 3601, false)['queued'])->toBe([]);
    });

    it('end a chain when its retry syncs or fails for good, clearing the mark (F17)', function () {
        $ended = ['marked' => false, 'durations' => [], 'queued' => [], 'logged' => []];

        expect(fl_wr_chain(1, true, null, true))->toBe($ended)
            ->and(fl_wr_chain(2, false, null, true))->toBe($ended);
    });

    it('leave a chain\'s mark alone when the receiver\'s sync goes well or fails for good (F17)', function () {
        $left = ['marked' => true, 'durations' => [], 'queued' => [], 'logged' => []];

        expect(fl_wr_chain(0, true, null, true))->toBe($left)
            ->and(fl_wr_chain(0, false, null, true))->toBe($left)
            ->and(fl_wr_chain(0, true, null, false))->toBe(['marked' => false] + $left);
    });

    it('queues incoming webhook syncs onto Craft\'s queue outside PHP-FPM and coalesces queued bursts', function () {
        $cache = new ArrayCache();
        $queued = [];
        $logs = [];
        $push = static function (WebhookRetry $job) use (&$queued): void {
            $queued[] = [$job->fileKey, $job->event, $job->arrived, $job->attempt];
        };
        $log = static function (string $line) use (&$logs): void {
            $logs[] = $line;
        };

        $first = WebhookRetry::enqueue('File1', 'FILE_UPDATE', 100.0, $cache, $push, $log);
        $second = WebhookRetry::enqueue('File1', 'DEV_MODE_STATUS_UPDATE', 105.0, $cache, $push, $log);

        expect($first)->toBeTrue()
            ->and($second)->toBeFalse()
            ->and($queued)->toBe([['File1', 'FILE_UPDATE', 100.0, 0]])
            ->and($cache->get('fields-library:figma-sync:File1:pending'))->toBe(105.0)
            ->and($logs)->toBe([
                'Figma webhook FILE_UPDATE on File1: sync queued.',
                'Figma webhook DEV_MODE_STATUS_UPDATE on File1: a sync job is queued already, and it syncs this event too.',
            ]);

        $controller = (string) file_get_contents(dirname(__DIR__, 2) . '/src/controllers/WebhooksController.php');
        expect($controller)->toContain('WebhookRetry::enqueue($fileKey, $event, $arrived);')
            ->and($controller)->not->toContain('sendAndClose')
            ->and($controller)->not->toContain('set_time_limit')
            ->and($controller)->not->toContain('WebhookRetry::sync(');
    });
});
