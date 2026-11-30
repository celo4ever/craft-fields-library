<?php

namespace celo4ever\fieldslibrary\figma\sync;

use yii\caching\CacheInterface;
use yii\mutex\Mutex;

/**
 * How the webhook receiver syncs a file (docs/figma/ASSEMBLY-LINE.md §13) without holding a request worker on another
 * event's sync, and within Figma's rate limit. An event leaves its arrival as the file's pending mark and tries the
 * file's lock without waiting: when another request holds it, that request syncs again for it, so this request's
 * worker is free at once. The holder syncs while the mark is later than its last sync's start, at most once per
 * INTERVAL, and looks at the mark once more after it lets the lock go, for an event that came in between.
 *
 * @internal
 */
final class WebhookSyncs
{
    // The least time between two syncs of one file, in seconds, per Figma call the last one made: 8 calls a minute
    // within Tier 1's 10, with room for the importer and «Check Figma».
    public const PER_CALL = 7.5;

    // The least time between two syncs of one file, in seconds: a sync makes two Figma calls for a file the line keeps
    // up to FigmaSync::CHUNK sets of, one more per CHUNK beyond, and waits PER_CALL for each.
    public const INTERVAL = 2 * self::PER_CALL;

    // Pre:  $now() returns the time in seconds (microtime); $sleep(seconds) waits that long; $log(line) records a line
    // Post: the syncs share $mutex and $cache with every request of the site
    public function __construct(
        private readonly Mutex $mutex,
        private readonly CacheInterface $cache,
        private readonly \Closure $now,
        private readonly \Closure $sleep,
        private readonly \Closure $log,
    ) {
    }

    // Pre:  $arrived is when an event of type $event of Figma file $fileKey reached the site; $sync() syncs the file
    //       once and returns how many Figma calls it made (null when it does not know: INTERVAL's two)
    // Post: a sync of the file begins after $arrived: this request's, which then syncs again for every event that
    //       arrived during its syncs, each at least PER_CALL per call of the last after it, and INTERVAL at least;
    //       or the one of the request that holds the
    //       file's lock, this one returning at once. Logs when it leaves the event to a running sync or finds it synced
    //       already ($sync() logs its own outcome)
    public function handle(string $fileKey, string $event, float $arrived, \Closure $sync): void
    {
        $lock = "fields-library:figma-sync:{$fileKey}";
        [$mark, $began, $calls] = ["{$lock}:pending", "{$lock}:began", "{$lock}:calls"];
        $this->cache->set($mark, max($arrived, (float) $this->cache->get($mark)), 3600);
        $held = false;
        $synced = 0;
        while ($this->mutex->acquire($lock)) {
            $held = true;
            try {
                while ((float) $this->cache->get($mark) > (float) $this->cache->get($began)) {
                    $wait = (float) $this->cache->get($began) + max(self::INTERVAL, (float) $this->cache->get($calls) * self::PER_CALL) - ($this->now)();
                    if ($wait > 0) {
                        ($this->sleep)($wait);
                    }
                    $this->cache->set($began, ($this->now)(), 3600);
                    $made = $sync();
                    $this->cache->set($calls, is_int($made) ? $made : 2, 3600);
                    $synced++;
                }
            } finally {
                $this->mutex->release($lock);
            }
            if ((float) $this->cache->get($mark) <= (float) $this->cache->get($began)) {
                break;
            }
        }
        if (!$held) {
            ($this->log)("Figma webhook {$event} on {$fileKey}: a sync of the file is running, and it syncs again after it.");
        } elseif ($synced === 0) {
            ($this->log)("Figma webhook {$event} on {$fileKey}: already synced by a sync that began after it.");
        }
    }
}
