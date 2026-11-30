<?php

use celo4ever\fieldslibrary\console\controllers\FigmaController;
use celo4ever\fieldslibrary\figma\build\ImportCatalog;
use celo4ever\fieldslibrary\figma\build\PackageBuilder;
use celo4ever\fieldslibrary\figma\extract\FigmaRefusal;
use celo4ever\fieldslibrary\figma\extract\FigmaWebhooks;
use celo4ever\fieldslibrary\figma\sync\Webhooks;
use celo4ever\fieldslibrary\figma\toolkit\Artifact;

require_once __DIR__ . '/support.php';

// The import line's Figma webhooks (docs/figma/ASSEMBLY-LINE.md §13): the passcode, the events a receiver syncs on,
// and pointing, pausing, removing and listing the line's webhooks of a file, over a Figma that keeps them in memory.

const FL_WH_PASSCODE = 'c0ffee';

// A file's webhooks as Figma keeps them, and every change asked of it.
final class FlWhFigma implements FigmaWebhooks
{
    public array $calls = [];

    private int $next = 1;

    // Pre:  $webhooks are the file's webhooks by id, as Figma lists them; $requests the deliveries by webhook id
    // Post: Figma holds them; a create beyond $limit webhooks is refused as Figma refuses it
    public function __construct(public array $webhooks = [], private readonly array $requests = [], private readonly int $limit = 3)
    {
    }

    public function webhooks(string $fileKey): array
    {
        return array_values($this->webhooks);
    }

    public function createWebhook(string $fileKey, string $event, string $endpoint, string $passcode, string $description): array
    {
        if (count($this->webhooks) >= $this->limit) {
            throw new FigmaRefusal("Figma answered 400: Too many webhooks on the file {$fileKey}.", 400, 'webhooks:write');
        }
        $id = 'new' . $this->next++;
        $this->calls[] = ['create', $event, $endpoint, $passcode];

        return $this->webhooks[$id] = ['id' => $id, 'event_type' => $event, 'status' => 'ACTIVE', 'endpoint' => $endpoint, 'description' => $description];
    }

    public function updateWebhook(string $fileKey, string $id, array $changes): array
    {
        $this->calls[] = ['update', $id, $changes];

        return $this->webhooks[$id] = array_replace($this->webhooks[$id], array_diff_key($changes, ['passcode' => true]));
    }

    public function deleteWebhook(string $fileKey, string $id): void
    {
        $this->calls[] = ['delete', $id];
        unset($this->webhooks[$id]);
    }

    public function webhookRequests(string $fileKey, string $id): array
    {
        return $this->requests[$id] ?? [];
    }
}

// Pre:  $id names it; $event is a webhook event; $description, by default the line's
// Post: returns a webhook as Figma lists one
function fl_wh_webhook(string $id, string $event, string $endpoint = 'https://old.test/actions/fields-library/webhooks/figma', string $status = 'ACTIVE', string $description = Webhooks::DESCRIPTION): array
{
    return ['id' => $id, 'event_type' => $event, 'status' => $status, 'endpoint' => $endpoint, 'description' => $description];
}

// Pre:  $event is the event's type, $sentAt its time; $status the HTTP status the site answered, or null
// Post: returns one delivery as Figma lists it
function fl_wh_request(string $event, string $sentAt, ?string $status, ?string $error = null): array
{
    return ['webhook_id' => 'x', 'request_info' => ['id' => 'r', 'endpoint' => 'https://a.test', 'payload' => ['event_type' => $event], 'sent_at' => $sentAt], 'response_info' => $status === null ? null : ['status' => $status, 'received_at' => $sentAt], 'error_msg' => $error];
}

describe('the passcode and the events', function () {
    it('derives the passcode from the security key, revealing nothing of it', function () {
        $passcode = Webhooks::passcode('the-security-key');

        expect($passcode)->toMatch('/^[0-9a-f]{64}$/')
            ->and(Webhooks::passcode('the-security-key'))->toBe($passcode)
            ->and(Webhooks::passcode('another-key'))->not->toBe($passcode)
            ->and($passcode)->not->toContain('security');
    });

    it('accepts an event only with the site\'s passcode', function () {
        expect(Webhooks::accepts(['passcode' => FL_WH_PASSCODE, 'event_type' => 'PING'], FL_WH_PASSCODE))->toBeTrue()
            ->and(Webhooks::accepts(['passcode' => 'c0ffef'], FL_WH_PASSCODE))->toBeFalse()
            ->and(Webhooks::accepts(['passcode' => ['c0ffee']], FL_WH_PASSCODE))->toBeFalse()
            ->and(Webhooks::accepts([], FL_WH_PASSCODE))->toBeFalse();
    });

    it('syncs the file of a Dev Mode status change or an edit, and nothing on a PING or another event', function () {
        expect(Webhooks::fileOf(['event_type' => 'DEV_MODE_STATUS_UPDATE', 'file_key' => 'KrkP1G5sLn8BNfmwEgMTyo', 'node_id' => '1:2', 'status' => 'READY_FOR_DEV']))->toBe('KrkP1G5sLn8BNfmwEgMTyo')
            ->and(Webhooks::fileOf(['event_type' => 'FILE_UPDATE', 'file_key' => 'K']))->toBe('K')
            ->and(Webhooks::fileOf(['event_type' => 'PING']))->toBeNull()
            ->and(Webhooks::fileOf(['event_type' => 'FILE_COMMENT', 'file_key' => 'K']))->toBeNull()
            ->and(Webhooks::fileOf(['event_type' => 'FILE_UPDATE', 'file_key' => '../K']))->toBeNull()
            ->and(Webhooks::fileOf(['event_type' => 'FILE_UPDATE']))->toBeNull();
    });
});

describe('the line\'s webhooks of a file', function () {
    it('points them by creating one per event where the line has none', function () {
        $figma = new FlWhFigma();
        $done = (new Webhooks($figma, FL_WH_PASSCODE))->point('K', 'https://t.test/actions/fields-library/webhooks/figma');

        expect($done)->toBe([
            ['event' => 'DEV_MODE_STATUS_UPDATE', 'id' => 'new1', 'action' => 'created', 'was' => null],
            ['event' => 'FILE_UPDATE', 'id' => 'new2', 'action' => 'created', 'was' => null],
        ])->and($figma->calls)->toBe([
            ['create', 'DEV_MODE_STATUS_UPDATE', 'https://t.test/actions/fields-library/webhooks/figma', FL_WH_PASSCODE],
            ['create', 'FILE_UPDATE', 'https://t.test/actions/fields-library/webhooks/figma', FL_WH_PASSCODE],
        ]);
    });

    it('points the line\'s own at a new address, active and with the site\'s passcode, and leaves the file\'s others alone', function () {
        $figma = new FlWhFigma([
            'a' => fl_wh_webhook('a', 'DEV_MODE_STATUS_UPDATE', status: 'PAUSED'),
            'b' => fl_wh_webhook('b', 'FILE_UPDATE', 'https://t.test/actions/fields-library/webhooks/figma'),
            'c' => fl_wh_webhook('c', 'FILE_UPDATE', 'https://ci.test/hook', description: 'The team\'s CI'),
        ]);
        $done = (new Webhooks($figma, FL_WH_PASSCODE))->point('K', 'https://t.test/actions/fields-library/webhooks/figma');

        expect($done)->toBe([
            ['event' => 'DEV_MODE_STATUS_UPDATE', 'id' => 'a', 'action' => 'pointed', 'was' => 'https://old.test/actions/fields-library/webhooks/figma'],
            ['event' => 'FILE_UPDATE', 'id' => 'b', 'action' => 'pointed', 'was' => null],
        ])->and(array_column($figma->calls, 1))->toBe(['a', 'b'])
            ->and($figma->calls[0][2])->toBe(['endpoint' => 'https://t.test/actions/fields-library/webhooks/figma', 'passcode' => FL_WH_PASSCODE, 'status' => 'ACTIVE'])
            ->and($figma->webhooks['c'])->toBe(fl_wh_webhook('c', 'FILE_UPDATE', 'https://ci.test/hook', description: 'The team\'s CI'));
    });

    it('passes on Figma\'s refusal of a file that already has its three webhooks', function () {
        $figma = new FlWhFigma([
            'x' => fl_wh_webhook('x', 'FILE_COMMENT', description: 'Slack'),
            'y' => fl_wh_webhook('y', 'FILE_UPDATE', description: 'CI'),
            'z' => fl_wh_webhook('z', 'LIBRARY_PUBLISH', description: 'Docs'),
        ]);

        expect(fn () => (new Webhooks($figma, FL_WH_PASSCODE))->point('K', 'https://t.test/x'))->toThrow(FigmaRefusal::class, 'Too many webhooks on the file K.');
    });

    it('pauses the active ones, and removes them all', function () {
        $figma = new FlWhFigma([
            'a' => fl_wh_webhook('a', 'DEV_MODE_STATUS_UPDATE'),
            'b' => fl_wh_webhook('b', 'FILE_UPDATE', status: 'PAUSED'),
            'c' => fl_wh_webhook('c', 'FILE_UPDATE', description: 'CI'),
        ]);
        $webhooks = new Webhooks($figma, FL_WH_PASSCODE);

        expect($webhooks->pause('K'))->toBe([['event' => 'DEV_MODE_STATUS_UPDATE', 'id' => 'a']])
            ->and($figma->webhooks['a']['status'])->toBe('PAUSED')
            ->and($webhooks->pause('K'))->toBe([])
            ->and($webhooks->remove('K'))->toBe([['event' => 'DEV_MODE_STATUS_UPDATE', 'id' => 'a'], ['event' => 'FILE_UPDATE', 'id' => 'b']])
            ->and(array_keys($figma->webhooks))->toBe(['c']);
    });

    it('lists them with each one\'s newest delivery, and counts the file\'s others', function () {
        $figma = new FlWhFigma([
            'a' => fl_wh_webhook('a', 'DEV_MODE_STATUS_UPDATE'),
            'b' => fl_wh_webhook('b', 'FILE_UPDATE'),
            'c' => fl_wh_webhook('c', 'FILE_UPDATE', description: 'CI'),
        ], [
            'a' => [fl_wh_request('PING', '2026-10-26T20:00:00Z', '200'), fl_wh_request('DEV_MODE_STATUS_UPDATE', '2026-10-26T21:00:00Z', null, 'Connection refused')],
        ]);
        $report = (new Webhooks($figma, FL_WH_PASSCODE))->report('K');

        expect($report)->toBe([
            'ours' => [
                ['id' => 'a', 'event' => 'DEV_MODE_STATUS_UPDATE', 'status' => 'ACTIVE', 'endpoint' => 'https://old.test/actions/fields-library/webhooks/figma', 'last' => ['event' => 'DEV_MODE_STATUS_UPDATE', 'sentAt' => '2026-10-26T21:00:00Z', 'status' => null, 'error' => 'Connection refused']],
                ['id' => 'b', 'event' => 'FILE_UPDATE', 'status' => 'ACTIVE', 'endpoint' => 'https://old.test/actions/fields-library/webhooks/figma', 'last' => null],
            ],
            'others' => 1,
        ]);
    });
});

describe('figma/webhooks', function () {
    it('says per file what it did, and passes on what Figma refused', function () {
        $root = fl_fg_temp();
        mkdir("{$root}/area-hero", 0775, true);
        file_put_contents("{$root}/area-hero/" . ImportCatalog::LOCK, Artifact::encode(['schema' => PackageBuilder::LOCK_SCHEMA, 'handle' => 'area-hero', 'source' => ['fileKey' => 'A', 'fileName' => 'Area', 'nodeId' => '1:1', 'lastModified' => '2026-10-26T08:00:00Z'], 'snapshot' => 'x', 'nodes' => []]));
        $catalog = ImportCatalog::build([['handle' => 'area-hero', 'category' => 'modules', 'dir' => "{$root}/area-hero"]]);
        $figma = new FlWhFigma(['a' => fl_wh_webhook('a', 'DEV_MODE_STATUS_UPDATE')], ['a' => [fl_wh_request('PING', '2026-10-26T20:00:00Z', '200')]]);
        $webhooks = new Webhooks($figma, FL_WH_PASSCODE);
        $endpoint = 'https://t.test/actions/fields-library/webhooks/figma';

        expect(FigmaController::webhooksReport($webhooks, $catalog, ['A'], null, false, false)['lines'])->toBe([
            'Area (A)',
            '  DEV_MODE_STATUS_UPDATE · ACTIVE · https://old.test/actions/fields-library/webhooks/figma · last PING 2026-10-26T20:00:00Z answered 200',
        ])->and(FigmaController::webhooksReport($webhooks, $catalog, ['A'], $endpoint, false, false)['lines'])->toBe([
            'Area (A)',
            "  DEV_MODE_STATUS_UPDATE pointed → {$endpoint} (it posted to https://old.test/actions/fields-library/webhooks/figma)",
            "  FILE_UPDATE created → {$endpoint}",
        ])->and(FigmaController::webhooksReport($webhooks, $catalog, ['A'], null, true, false)['lines'])->toBe(['Area (A)', '  DEV_MODE_STATUS_UPDATE paused', '  FILE_UPDATE paused'])
            ->and(FigmaController::webhooksReport($webhooks, $catalog, ['A'], null, false, true)['lines'])->toBe(['Area (A)', '  DEV_MODE_STATUS_UPDATE removed', '  FILE_UPDATE removed'])
            ->and(FigmaController::webhooksReport($webhooks, $catalog, ['B'], null, false, false)['lines'])->toBe(['B', "  no webhook of the import line (--url=<the site's public https address> creates them)"])
            ->and(FigmaController::webhooksReport($webhooks, $catalog, [], null, false, false)['lines'])->toBe(['No component imported from Figma yet: pass a file key (php craft fields-library/figma/webhooks <fileKey>).']);

        $full = new FlWhFigma(['x' => fl_wh_webhook('x', 'FILE_COMMENT', description: 'Slack'), 'y' => fl_wh_webhook('y', 'FILE_UPDATE', description: 'CI'), 'z' => fl_wh_webhook('z', 'PING', description: 'Docs')]);

        expect(FigmaController::webhooksReport(new Webhooks($full, FL_WH_PASSCODE), $catalog, ['A'], $endpoint, false, false))->toBe(['lines' => ['Area (A)'], 'errors' => ['Figma answered 400: Too many webhooks on the file A.']]);
    });
});
