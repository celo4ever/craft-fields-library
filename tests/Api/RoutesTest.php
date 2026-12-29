<?php

use celo4ever\fieldslibrary\controllers\ApiController;
use celo4ever\fieldslibrary\controllers\EditorController;
use celo4ever\fieldslibrary\controllers\PreviewController;
use celo4ever\fieldslibrary\presets\ApiEnvelope;
use yii\web\BadRequestHttpException;
use yii\web\ForbiddenHttpException;
use yii\web\HttpException;
use yii\web\NotFoundHttpException;

// The P4 routes (docs/specs/P4-CONTRACTS.md §2, §7.1): GET api/editor/bootstrap, POST preview?format=json
// (API7) and the editor page fields-library/presets/<component>/<uid>. Route matching is checked against
// the patterns Craft's UrlManager receives; the access gate and the JSON preview envelopes are checked
// through the controllers' pure parts.

// Pre:  $pattern is a CP URL rule pattern without its verb ('<name:regex>' segments, {uid} token)
// Post: returns the anchored regex Craft's UrlRule would build from it
function fl_rt_regex(string $pattern): string
{
    $uid = '[A-Za-z0-9]{8}-[A-Za-z0-9]{4}-[A-Za-z0-9]{4}-[A-Za-z0-9]{4}-[A-Za-z0-9]{12}';
    $regex = preg_replace_callback('/<(\w+):([^>]+)>/', static fn (array $m): string => '(?P<' . $m[1] . '>' . str_replace('{uid}', $uid, $m[2]) . ')', $pattern);

    return '#^' . $regex . '$#';
}

// Pre:  $rules are cpUrlRules(); $verb and $path a request
// Post: returns [route, params] of the first rule matching, or null
function fl_rt_match(array $rules, string $verb, string $path): ?array
{
    foreach ($rules as $pattern => $route) {
        [$ruleVerb, $rulePath] = str_contains($pattern, ' ') ? explode(' ', $pattern, 2) : [null, $pattern];
        if (($ruleVerb === null || $ruleVerb === $verb) && preg_match(fl_rt_regex($rulePath), $path, $m) === 1) {
            return [$route, array_filter($m, 'is_string', ARRAY_FILTER_USE_KEY)];
        }
    }

    return null;
}

describe('api/editor/bootstrap', function () {
    it('routes GET api/editor/bootstrap to the bootstrap action, before the generic routes', function () {
        $rules = ApiController::cpUrlRules();

        expect(fl_rt_match($rules, 'GET', 'fields-library/api/editor/bootstrap'))->toBe(['fields-library/api/bootstrap', []])
            ->and(fl_rt_match($rules, 'POST', 'fields-library/api/editor/bootstrap'))->toBeNull()
            ->and(array_key_first($rules))->toBe('GET fields-library/api/editor/bootstrap');
    });

    it('is a read: allowed read-only, refused without the plugin permission', function () {
        expect(ApiEnvelope::gate('bootstrap', false, true, false))->toBeNull()
            ->and(ApiEnvelope::gate('bootstrap', false, false, true)['status'])->toBe(403);
    });

    it('keeps the update and delete routes that take expectedVersion', function () {
        $rules = ApiController::cpUrlRules();
        $uid = '0b8f1c2e-1111-4222-8333-444455556666';

        expect(fl_rt_match($rules, 'POST', "fields-library/api/presets/{$uid}"))->toBe(['fields-library/api/update', ['uid' => $uid]])
            ->and(fl_rt_match($rules, 'POST', "fields-library/api/presets/{$uid}/delete"))->toBe(['fields-library/api/delete', ['uid' => $uid]]);
    });
});

describe('editor page', function () {
    it('routes fields-library/presets/<component>/<uid> to the editor, never /new', function () {
        $rules = EditorController::cpUrlRules();
        $uid = 'de2cb205-d3a0-4dca-8ebd-d0872887cdf7';

        expect(fl_rt_match($rules, 'GET', "fields-library/presets/hero/{$uid}"))->toBe(['fields-library/editor/edit', ['component' => 'hero', 'uid' => $uid]])
            ->and(fl_rt_match($rules, 'GET', "fields-library/presets/testimonials-card/{$uid}"))->toBe(['fields-library/editor/edit', ['component' => 'testimonials-card', 'uid' => $uid]])
            ->and(fl_rt_match($rules, 'GET', 'fields-library/presets/hero/new'))->toBeNull()
            ->and(fl_rt_match($rules, 'GET', 'fields-library/presets/hero'))->toBeNull()
            ->and(fl_rt_match($rules, 'GET', "fields-library/presets/Hero/{$uid}"))->toBeNull();
    });

    it('knows whether the editor build holds its entry', function () {
        expect(EditorController::hasEntry())->toBe(is_file(dirname(__DIR__, 2) . '/src/assetbundles/editor/editor.js'));
    });

    it('renders the CP layout with the mount point and the escaped boot JSON', function () {
        $template = file_get_contents(dirname(__DIR__, 2) . '/src/templates/editor/editor.twig');

        expect($template)->toContain("{% extends '_layouts/cp' %}")
            ->and($template)->toContain('<div id="fl-editor" class="fl-editor-host" data-boot="{{ bootJson|e(\'html_attr\') }}"></div>');
    });
});

describe('preview', function () {
    it('keeps its routes; format and editor are query options', function () {
        $rules = PreviewController::cpUrlRules();

        expect(fl_rt_match($rules, 'POST', 'fields-library/preview'))->toBe(['fields-library/preview/render', []])
            ->and(fl_rt_match($rules, 'GET', 'fields-library/preview/de2cb205-d3a0-4dca-8ebd-d0872887cdf7'))->toBe(['fields-library/preview/show', ['uid' => 'de2cb205-d3a0-4dca-8ebd-d0872887cdf7']]);
    });

    it('answers the JSON preview as {ok, data: {html, notes}}', function () {
        $result = PreviewController::jsonResult(['html' => '<div data-fl-node="section"></div>', 'notes' => ['hero has no preset']], 'hero');

        expect($result['status'])->toBe(200)
            ->and(json_decode(ApiEnvelope::encode($result['body']), true))->toBe(['ok' => true, 'data' => ['html' => '<div data-fl-node="section"></div>', 'notes' => ['hero has no preset']]])
            ->and(ApiEnvelope::encode(PreviewController::jsonResult(['html' => '', 'notes' => []], 'hero')['body']))->toBe('{"ok":true,"data":{"html":"","notes":[]}}');
    });

    it('answers every JSON preview error as an envelope', function () {
        expect(PreviewController::jsonResult(null, 'nope'))->toBe(['status' => 404, 'body' => ['ok' => false, 'errors' => [['path' => 'component', 'code' => 'unknown_component', 'message' => "Unknown component 'nope'."]]]])
            ->and(PreviewController::httpError(new BadRequestHttpException('settings must be an object.')))->toBe(['status' => 400, 'body' => ['ok' => false, 'errors' => [['path' => '', 'code' => 'bad_request', 'message' => 'settings must be an object.']]]])
            ->and(PreviewController::httpError(new ForbiddenHttpException(''))['body']['errors'][0])->toBe(['path' => '', 'code' => 'forbidden', 'message' => 'Request refused.'])
            ->and(PreviewController::httpError(new NotFoundHttpException('No preset x.'))['status'])->toBe(404)
            ->and(PreviewController::httpError(new HttpException(503, 'Down'))['body']['errors'][0]['code'])->toBe('server_error');
    });
});

describe('removing what an import brought (ImportRemovalApi)', function () {
    it('routes a preset\'s drop, an import\'s removal and a file\'s imports\' removal, each a POST refused while read-only', function () {
        $rules = ApiController::cpUrlRules();
        $actions = ['import-drop', 'import-remove', 'line-remove-imports'];

        expect(fl_rt_match($rules, 'POST', 'fields-library/api/imports/home-header/presets/bar/drop'))->toBe(['fields-library/api/import-drop', ['component' => 'home-header', 'preset' => 'bar']])
            ->and(fl_rt_match($rules, 'POST', 'fields-library/api/imports/home-header/remove'))->toBe(['fields-library/api/import-remove', ['component' => 'home-header']])
            ->and(fl_rt_match($rules, 'POST', 'fields-library/api/line/files/aBO6tKTGKPyZFnKAWRG9Vn/remove-imports'))->toBe(['fields-library/api/line-remove-imports', ['fileKey' => 'aBO6tKTGKPyZFnKAWRG9Vn']])
            ->and(fl_rt_match($rules, 'GET', 'fields-library/api/imports/home-header/remove'))->toBeNull()
            ->and(fl_rt_match($rules, 'POST', 'fields-library/api/imports/home-header/presets/Bar/drop'))->toBeNull()
            ->and(array_values(array_intersect(ApiEnvelope::WRITE_ACTIONS, $actions)))->toBe($actions)
            ->and(array_values(array_intersect(ApiEnvelope::POST_ACTIONS, $actions)))->toBe($actions);
    });
});

describe('the import line\'s endpoints (ASSEMBLY-LINE §7)', function () {
    $key = 'aBO6tKTGKPyZFnKAWRG9Vn';

    it('routes the board, a file\'s sync, an item and its writes, the item by its node in Figma\'s URL form', function () use ($key) {
        $rules = ApiController::cpUrlRules();
        $item = "fields-library/api/line/items/{$key}/2087-4348";

        expect(fl_rt_match($rules, 'GET', 'fields-library/api/line/files'))->toBe(['fields-library/api/line-files', []])
            ->and(fl_rt_match($rules, 'GET', "fields-library/api/line/files/{$key}"))->toBe(['fields-library/api/line-file', ['fileKey' => $key]])
            ->and(fl_rt_match($rules, 'POST', "fields-library/api/line/files/{$key}/sync"))->toBe(['fields-library/api/line-sync', ['fileKey' => $key]])
            ->and(fl_rt_match($rules, 'POST', "fields-library/api/line/files/{$key}/forget"))->toBe(['fields-library/api/line-forget', ['fileKey' => $key]])
            ->and(fl_rt_match($rules, 'GET', $item))->toBe(['fields-library/api/line-item', ['fileKey' => $key, 'node' => '2087-4348']])
            ->and(fl_rt_match($rules, 'POST', "{$item}/verdict"))->toBe(['fields-library/api/line-verdict', ['fileKey' => $key, 'node' => '2087-4348']])
            ->and(fl_rt_match($rules, 'GET', "{$item}/measure"))->toBe(['fields-library/api/line-measure', ['fileKey' => $key, 'node' => '2087-4348']])
            ->and(fl_rt_match($rules, 'POST', "{$item}/check"))->toBe(['fields-library/api/line-check', ['fileKey' => $key, 'node' => '2087-4348']])
            ->and(fl_rt_match($rules, 'GET', "{$item}/check"))->toBeNull()
            ->and(fl_rt_match($rules, 'POST', "{$item}/problems"))->toBe(['fields-library/api/line-problem', ['fileKey' => $key, 'node' => '2087-4348']])
            ->and(fl_rt_match($rules, 'POST', "{$item}/problems/12/move"))->toBe(['fields-library/api/line-move', ['fileKey' => $key, 'node' => '2087-4348', 'id' => '12']])
            ->and(fl_rt_match($rules, 'POST', "{$item}/problems/12/close"))->toBe(['fields-library/api/line-close', ['fileKey' => $key, 'node' => '2087-4348', 'id' => '12']])
            ->and(fl_rt_match($rules, 'POST', "{$item}/deliver"))->toBe(['fields-library/api/line-deliver', ['fileKey' => $key, 'node' => '2087-4348']]);
    });

    it('takes no write by GET, no read by POST, and no node in its colon form', function () use ($key) {
        $rules = ApiController::cpUrlRules();

        expect(fl_rt_match($rules, 'GET', "fields-library/api/line/files/{$key}/sync"))->toBeNull()
            ->and(fl_rt_match($rules, 'GET', "fields-library/api/line/items/{$key}/2087-4348/verdict"))->toBeNull()
            ->and(fl_rt_match($rules, 'POST', "fields-library/api/line/items/{$key}/2087-4348"))->toBeNull()
            ->and(fl_rt_match($rules, 'GET', "fields-library/api/line/items/{$key}/2087:4348"))->toBeNull()
            ->and(fl_rt_match($rules, 'POST', "fields-library/api/line/items/{$key}/2087-4348/problems/x/move"))->toBeNull();
    });

    it('lets the writes run while read-only, as reviews do, never by GET', function () {
        expect(array_intersect(ApiEnvelope::WRITE_ACTIONS, ['line-sync', 'line-forget', 'line-check', 'line-verdict', 'line-problem', 'line-move', 'line-close', 'line-deliver']))->toBe([])
            ->and(array_values(array_intersect(ApiEnvelope::POST_ACTIONS, ['line-sync', 'line-forget', 'line-check', 'line-verdict', 'line-problem', 'line-move', 'line-close', 'line-deliver'])))->toBe(['line-sync', 'line-forget', 'line-check', 'line-verdict', 'line-problem', 'line-move', 'line-close', 'line-deliver']);
    });

    it('records the CP user on every write and reads Figma through the REST source on a sync', function () {
        $source = (string) file_get_contents(dirname(__DIR__, 2) . '/src/controllers/ApiController.php');

        expect(substr_count($source, '$userId = $this->userId();'))->toBe(5)
            ->and($source)->toContain('$line->sync($fileKey, static fn (): FigmaSource => RestFigmaSource::forSync(), $userId)')
            ->and(substr_count($source, 'PresetsCpController::nodeOfSegment($node)'))->toBe(8);
    });

    it('guards actionLineSync with a per-file mutex (409) and rate-limit cooldown (429)', function () {
        require_once dirname(__DIR__, 2) . '/vendor/yiisoft/yii2/Yii.php';
        $mutex = new class () extends \yii\mutex\Mutex {
            public bool $busy = false;

            protected function acquireLock($name, $timeout = 0): bool
            {
                return !$this->busy;
            }

            protected function releaseLock($name): bool
            {
                return true;
            }
        };
        $cache = new \yii\caching\ArrayCache();
        $clock = 1000.0;
        $calls = 0;
        $work = static function () use (&$calls): array {
            $calls++;

            return ['status' => 200, 'body' => ['ok' => true, 'data' => []]];
        };

        $mutex->busy = true;
        $contended = ApiController::lineSyncLocked('File1', $mutex, $cache, $work, static fn (): float => $clock);
        expect($contended['status'])->toBe(409)
            ->and($contended['body']['errors'][0]['code'])->toBe('busy')
            ->and($calls)->toBe(0);

        $mutex->busy = false;
        $first = ApiController::lineSyncLocked('File1', $mutex, $cache, $work, static fn (): float => $clock);
        expect($first['status'])->toBe(200)
            ->and($calls)->toBe(1);

        $clock += 5.0;
        $limited = ApiController::lineSyncLocked('File1', $mutex, $cache, $work, static fn (): float => $clock);
        expect($limited['status'])->toBe(429)
            ->and($limited['body']['errors'][0]['code'])->toBe(ApiController::E_RATE_LIMITED)
            ->and($calls)->toBe(1);

        $clock += ApiController::LINE_SYNC_COOLDOWN;
        $after = ApiController::lineSyncLocked('File1', $mutex, $cache, $work, static fn (): float => $clock);
        expect($after['status'])->toBe(200)
            ->and($calls)->toBe(2);
    });
});
