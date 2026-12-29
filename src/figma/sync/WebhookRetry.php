<?php

namespace celo4ever\fieldslibrary\figma\sync;

use Craft;
use craft\queue\BaseJob;
use celo4ever\fieldslibrary\figma\extract\FigmaSource;
use celo4ever\fieldslibrary\figma\extract\RestFigmaSource;
use celo4ever\fieldslibrary\line\LineApi;
use yii\caching\CacheInterface;

/**
 * A Figma webhook's sync of a file (docs/figma/ASSEMBLY-LINE.md §13), and its retries when it fails for a moment. The
 * receiver queues this job onto Craft's queue (enqueue()) instead of syncing inside PHP-FPM; a failure that passes
 * (LineApi::retry(): Figma's rate limit, an error of its own, no answer) queues the next retry, which syncs again
 * through WebhookSyncs, so a sync that went well meanwhile leaves it nothing to ask Figma. A file has one chain of
 * retries at a time, at most three, DELAYS apart or after Figma's longer Retry-After. Craft runs the queue after a CP
 * request by default, or on time with a queue worker.
 *
 * @internal
 */
final class WebhookRetry extends BaseJob
{
    // Who the line's history names for what a webhook's sync records.
    public const VIA = 'Figma webhook';

    // The waits before the first, second and third retry, in seconds.
    public const DELAYS = [60, 300, 1800];

    // The longest Retry-After a retry waits for: past it, a newer event or «Check Figma» syncs the file sooner.
    public const MAX_WAIT = 3600;

    // How long the mark of a file's chain lives, set again by each retry it queues: longer than the longest chain, so
    // no second chain starts beside it, and a job that crashed frees the file after it.
    public const MARK_TTL = 3 * self::MAX_WAIT + 900;

    // How long an initial queued-job mark lives so a burst of webhooks pushes one queue job while coalescing arrivals.
    private const QUEUED_TTL = 120;

    public string $fileKey = '';

    public string $event = '';

    public float $arrived = 0.0;

    public int $attempt = 1;

    // Pre:  the receiver accepted a webhook event of type $event for Figma file $fileKey at $arrived (microtime)
    // Post: records $arrived in the file's pending mark and queues an initial sync job (attempt 0) onto Craft's queue
    //       when no initial job is already waiting in the queue; returns true when a job was queued
    public static function enqueue(string $fileKey, string $event, float $arrived, ?CacheInterface $cache = null, ?\Closure $push = null, ?\Closure $log = null): bool
    {
        $method = __METHOD__;
        $cache ??= Craft::$app->getCache() ?? throw new \LogicException('The Figma webhook receiver needs Craft\'s cache component.');
        $push ??= static function (self $job): void {
            Craft::$app->getQueue()->push($job);
        };
        $log ??= static function (string $line) use ($method): void {
            Craft::info($line, $method);
        };

        $lock = "fields-library:figma-sync:{$fileKey}";
        $pending = "{$lock}:pending";
        $queued = "{$lock}:queued";
        $cache->set($pending, max($arrived, (float) $cache->get($pending)), 3600);
        if ($cache->exists($queued)) {
            $log("Figma webhook {$event} on {$fileKey}: a sync job is queued already, and it syncs this event too.");

            return false;
        }
        $cache->set($queued, true, self::QUEUED_TTL);
        $push(new self(['fileKey' => $fileKey, 'event' => $event, 'arrived' => $arrived, 'attempt' => 0]));
        $log("Figma webhook {$event} on {$fileKey}: sync queued.");

        return true;
    }

    // Pre:  the job holds a file's key, the event that failed to sync it, when that event arrived and this retry's number
    // Post: syncs the file again as that retry (sync())
    public function execute($queue): void
    {
        self::sync($this->fileKey, $this->event, $this->arrived, $this->attempt);
    }

    // Pre:  $attempt is a retry's number, from 1; $retryAfter the seconds Figma asked to wait (0: it asked nothing)
    // Post: returns the seconds before that retry: its DELAYS entry, or $retryAfter when longer; null past the last
    //       retry, or when Figma asks for more than MAX_WAIT
    public static function delay(int $attempt, int $retryAfter): ?int
    {
        $delay = self::DELAYS[$attempt - 1] ?? null;

        return $delay === null || $retryAfter > self::MAX_WAIT ? null : max($delay, $retryAfter);
    }

    // Pre:  $arrived is when the event of type $event of Figma file $fileKey reached the site (microtime); $attempt is
    //       0 for the receiver's sync, else the retry's number
    // Post: file $fileKey is synced through LineApi::sync() by VIA under WebhookSyncs: by a sync that began after the
    //       event arrived, this one's or the one already running, at most one sync of a file per WebhookSyncs::INTERVAL,
    //       a burst's events coalesced; the file's chain of retries goes on as chain() decides, on Craft's cache and
    //       queue. Logs the outcome
    public static function sync(string $fileKey, string $event, float $arrived, int $attempt = 0): void
    {
        $method = __METHOD__;
        $cache = Craft::$app->getCache() ?? throw new \LogicException('The Figma webhook receiver needs Craft\'s cache component.');
        if ($attempt === 0) {
            $cache->delete("fields-library:figma-sync:{$fileKey}:queued");
        }
        $syncs = new WebhookSyncs(
            Craft::$app->getMutex(),
            $cache,
            static fn (): float => microtime(true),
            static function (float $seconds): void {
                usleep((int) round($seconds * 1_000_000));
            },
            static function (string $line) use ($method): void {
                Craft::info($line, $method);
            },
        );
        $retry = null;
        $done = $syncs->handle($fileKey, $event, $arrived, static function () use ($fileKey, $event, $method, &$retry): int|false {
            $outcome = LineApi::craft(self::VIA)->sync($fileKey, static fn (): FigmaSource => RestFigmaSource::forSync(), null);
            if (!$outcome->ok) {
                $retry = is_array($outcome->data) && is_int($outcome->data['retry'] ?? null) ? $outcome->data['retry'] : null;
                Craft::warning("Figma webhook {$event} on {$fileKey}: not synced: " . implode(' ', array_map(static fn (array $error): string => (string) ($error['message'] ?? ''), $outcome->errors)), $method);

                return false;
            }
            Craft::info("Figma webhook {$event} on {$fileKey}: synced, {$outcome->data['sync']['sets']} sets.", $method);
            foreach ($outcome->data['sync']['warnings'] as $warning) {
                Craft::warning("Figma webhook {$event} on {$fileKey}: {$warning['name']} ({$warning['nodeId']}): {$warning['code']}: {$warning['message']}", $method);
            }

            return $outcome->data['sync']['calls'];
        });
        (new self(['fileKey' => $fileKey, 'event' => $event, 'arrived' => $arrived, 'attempt' => $attempt]))->chain(
            $done,
            $retry,
            $cache,
            static function (self $job, int $delay): void {
                Craft::$app->getQueue()->delay($delay)->push($job);
            },
            static function (string $level, string $line) use ($method): void {
                if ($level === 'warning') {
                    Craft::warning($line, $method);
                } else {
                    Craft::info($line, $method);
                }
            },
        );
    }

    // Pre:  this job names the sync just handled (attempt 0: the receiver's); $done is WebhookSyncs::handle()'s answer,
    //       $retry LineApi::retry() of its failure (null: it synced or failed for good); $push(job, delay) queues a job
    //       after delay seconds; $log(level, line) records a line, level info or warning
    // Post: when the sync fails for a moment, the next retry is pushed after delay() and the file's chain marked in
    //       $cache for MARK_TTL, unless this is the receiver's sync and a chain is marked already, which syncs its event
    //       too; a retry that syncs, fails for good or gives up (past the last retry, or a Retry-After over MAX_WAIT)
    //       clears the mark, and the receiver's never does. Logs what it queued, skipped or gave up, «Check Figma» then
    public function chain(bool $done, ?int $retry, CacheInterface $cache, \Closure $push, \Closure $log): void
    {
        $mark = "fields-library:figma-sync:{$this->fileKey}:retry";
        $about = "Figma webhook {$this->event} on {$this->fileKey}";
        if ($done || $retry === null) {
            if ($this->attempt > 0) {
                $cache->delete($mark);
            }

            return;
        }
        if ($this->attempt === 0 && $cache->exists($mark)) {
            $log('info', "{$about}: a retry of the file is queued already, and it syncs this event too.");

            return;
        }
        $delay = self::delay($this->attempt + 1, $retry);
        if ($delay === null) {
            $cache->delete($mark);
            $why = $retry > self::MAX_WAIT ? "Figma asks to wait {$retry} s" : "{$this->attempt} retries failed";
            $log('warning', "{$about}: not retried, {$why}: «Check Figma» on the file's Imports page syncs it.");

            return;
        }
        $cache->set($mark, true, self::MARK_TTL);
        $push(new self(['fileKey' => $this->fileKey, 'event' => $this->event, 'arrived' => $this->arrived, 'attempt' => $this->attempt + 1]), $delay);
        $log('info', "{$about}: retry " . ($this->attempt + 1) . " queued in {$delay} s.");
    }

    // Pre:  none
    // Post: returns the job's line in the CP's queue: the file it syncs again
    protected function defaultDescription(): string
    {
        return Craft::t('fields-library', 'Syncing the Figma file {fileKey} again', ['fileKey' => $this->fileKey]);
    }
}
