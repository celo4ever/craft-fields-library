<?php

namespace celo4ever\fieldslibrary\controllers;

use Craft;
use craft\elements\Asset;
use craft\web\Controller;
use celo4ever\fieldslibrary\BaseFields;
use celo4ever\fieldslibrary\figma\build\ImportCatalog;
use celo4ever\fieldslibrary\figma\extract\FigmaSource;
use celo4ever\fieldslibrary\figma\extract\RestFigmaSource;
use celo4ever\fieldslibrary\figma\FormPlacementApi;
use celo4ever\fieldslibrary\figma\ImportRemoval;
use celo4ever\fieldslibrary\figma\ImportRemovalApi;
use celo4ever\fieldslibrary\packages\structure\CraftStructureSite;
use celo4ever\fieldslibrary\packages\structure\StructureApi;
use celo4ever\fieldslibrary\figma\Rebuild;
use celo4ever\fieldslibrary\line\LineApi;
use celo4ever\fieldslibrary\presets\ApiActions;
use celo4ever\fieldslibrary\presets\ApiEnvelope;
use celo4ever\fieldslibrary\presets\Outcome;
use celo4ever\fieldslibrary\presets\Preset;
use celo4ever\fieldslibrary\presets\PresetManager;
use celo4ever\fieldslibrary\presets\PresetVersion;
use celo4ever\fieldslibrary\render\editor\EditorBootstrap;
use celo4ever\fieldslibrary\services\Presets;
use celo4ever\fieldslibrary\services\Reviews;
use celo4ever\fieldslibrary\templates\PageContext;
use yii\caching\CacheInterface;
use yii\mutex\Mutex;
use yii\web\Response;
use celo4ever\fieldslibrary\licence\DesignAccess;

/**
 * The v2 CP JSON API (docs/specs/P2-CONTRACTS.md §3). Every response is the ApiEnvelope
 * {ok, data?, errors?, warnings?}. Access needs the 'accessPlugin-fields-library' permission; writes are
 * refused with 403 while presets are read-only (allowAdminChanges false). The endpoint logic lives in
 * presets\ApiActions; this controller reads the request, gates it and sends the result.
 *
 * P4 additions (docs/specs/P4-CONTRACTS.md §2): GET editor/bootstrap (API1, render\editor\EditorBootstrap),
 * and optimistic concurrency (API6): every preset payload carries 'version', and update and delete answer
 * 409 'version_conflict' when the body's expectedVersion is not the stored preset's version.
 *
 * Presets index additions (§2 API2, API3, API5, §7.4): GET presets/<uid>/usage (PresetManager::usage()); delete
 * answers 409 'in_use' with the users when PresetManager refuses it because content or another preset
 * still uses the preset (owner decision §0.1.4), and the Project Config handler drops a deleted preset's
 * review; GET reviews and POST presets/<uid>/review (services\Reviews),
 * which is DB-only and so allowed while read-only; GET assets/<uid> and GET assets/<id> (the element id
 * Craft's asset selector modal returns; same payload).
 *
 * @internal
 */
class ApiController extends Controller
{
    use EnvelopeResponses;

    public const ROUTE_PREFIX = 'fields-library/api';

    // Pre:  none
    // Post: returns the CP URL rules of every endpoint, pattern => route, for
    //       UrlManager::EVENT_REGISTER_CP_URL_RULES; literal segments come before '<uid>' patterns
    // The lock every write of the site's imports holds (ImportRemovalApi).
    private const IMPORTS_LOCK = 'fields-library:imports';

    // Minimum interval in seconds between manual CP syncs of the same Figma file (within Figma Tier 1 rate limits).
    public const LINE_SYNC_COOLDOWN = 15;

    public const E_RATE_LIMITED = 'rate_limited';

    public static function cpUrlRules(): array
    {
        $p = self::ROUTE_PREFIX;
        $component = '<component:[a-z][a-z0-9]*(?:-[a-z0-9]+)*>';
        $fileKey = '<fileKey:' . ImportCatalog::FILE_KEY_PATTERN . '>';
        $node = '<node:' . PresetsCpController::NODE_PATTERN . '>';

        return [
            "GET {$p}/editor/bootstrap" => "{$p}/bootstrap",
            "GET {$p}/components" => "{$p}/components",
            "GET {$p}/components/{$component}/schema" => "{$p}/schema",
            "GET {$p}/components/{$component}" => "{$p}/component",
            "GET {$p}/controls" => "{$p}/controls",
            "GET {$p}/presets" => "{$p}/presets",
            "GET {$p}/presets/export" => "{$p}/export",
            "GET {$p}/reviews" => "{$p}/reviews",
            "POST {$p}/presets/validate" => "{$p}/validate",
            "POST {$p}/presets/import" => "{$p}/import",
            "POST {$p}/presets" => "{$p}/create",
            "GET {$p}/presets/<uid:{uid}>/usage" => "{$p}/usage",
            "GET {$p}/presets/<uid:{uid}>/contexts" => "{$p}/contexts",
            "POST {$p}/presets/<uid:{uid}>/review" => "{$p}/review",
            "POST {$p}/presets/<uid:{uid}>/duplicate" => "{$p}/duplicate",
            "POST {$p}/presets/<uid:{uid}>/delete" => "{$p}/delete",
            "POST {$p}/presets/<uid:{uid}>" => "{$p}/update",
            "GET {$p}/assets/<uid:{uid}>" => "{$p}/asset",
            "GET {$p}/assets/<id:\\d+>" => "{$p}/asset-by-id",
            "GET {$p}/line/files" => "{$p}/line-files",
            "GET {$p}/line/files/{$fileKey}" => "{$p}/line-file",
            "POST {$p}/line/files/{$fileKey}/sync" => "{$p}/line-sync",
            "POST {$p}/line/files/{$fileKey}/forget" => "{$p}/line-forget",
            "POST {$p}/line/files/{$fileKey}/remove-imports" => "{$p}/line-remove-imports",
            "GET {$p}/line/items/{$fileKey}/{$node}" => "{$p}/line-item",
            "GET {$p}/line/items/{$fileKey}/{$node}/measure" => "{$p}/line-measure",
            "POST {$p}/line/items/{$fileKey}/{$node}/check" => "{$p}/line-check",
            "POST {$p}/line/items/{$fileKey}/{$node}/verdict" => "{$p}/line-verdict",
            "POST {$p}/line/items/{$fileKey}/{$node}/problems" => "{$p}/line-problem",
            "POST {$p}/line/items/{$fileKey}/{$node}/problems/<id:\\d+>/move" => "{$p}/line-move",
            "POST {$p}/line/items/{$fileKey}/{$node}/problems/<id:\\d+>/close" => "{$p}/line-close",
            "POST {$p}/line/items/{$fileKey}/{$node}/deliver" => "{$p}/line-deliver",
            "POST {$p}/imports/{$component}/form" => "{$p}/import-form",
            "POST {$p}/imports/{$component}/presets/<preset:[a-z0-9]+(?:-[a-z0-9]+)*>/drop" => "{$p}/import-drop",
            "POST {$p}/imports/{$component}/remove" => "{$p}/import-remove",
            "POST {$p}/structure/preview" => "{$p}/structure-preview",
            "POST {$p}/structure/create" => "{$p}/structure-create",
            "POST {$p}/structure/{$component}/apply" => "{$p}/structure-apply",
        ];
    }

    // Pre:  Craft's checks (login, CP access, CSRF on POST) ran in parent::beforeAction()
    // Post: returns true when ApiEnvelope::gate() lets the action run; otherwise the response holds the
    //       403/405 envelope and false is returned so the action is skipped
    public function beforeAction($action): bool
    {
        if (!parent::beforeAction($action)) {
            return false;
        }

        $gate = ApiEnvelope::gate(
            $action->id,
            $this->request->getIsPost(),
            Craft::$app->getUser()->checkPermission(ApiEnvelope::PERMISSION),
            $this->presets()->canEdit(),
            ApiEnvelope::flag($this->request->getQueryParam('dryRun')),
            DesignAccess::locked() ? DesignAccess::reason() : null,
        );
        if ($gate !== null) {
            $this->envelope($gate);

            return false;
        }

        return true;
    }

    // Pre:  GET
    // Post: responds with every discovered component's summary
    public function actionComponents(): Response
    {
        return $this->respond(fn (ApiActions $api) => $api->components());
    }

    // Pre:  GET; $component is a kebab-case handle
    // Post: responds with that component's normalized manifest, or 404
    public function actionComponent(string $component): Response
    {
        return $this->respond(fn (ApiActions $api) => $api->component($component));
    }

    // Pre:  GET; $component is a kebab-case handle; optional query 'variant'
    // Post: responds with the JSON Schema 2020-12 of the component's settings, or 404
    public function actionSchema(string $component): Response
    {
        $variant = $this->stringQuery('variant');

        return $this->respond(fn (ApiActions $api) => $api->schema($component, $variant));
    }

    // Pre:  GET
    // Post: responds with the control registry built with the site's token sets
    public function actionControls(): Response
    {
        return $this->respond(fn (ApiActions $api) => $api->controls());
    }

    // Pre:  GET; query 'component' (a handle), optional query 'preset' (a uid)
    // Post: responds with the editor bootstrap of the component (and of the preset); 400 'required'
    //       without a component, 404 for an unknown component or a uid naming no preset of it
    public function actionBootstrap(): Response
    {
        $component = $this->stringQuery('component');
        $preset = $this->stringQuery('preset');
        if ($component === null) {
            return $this->envelope(ApiEnvelope::error(400, PresetManager::E_REQUIRED, "Query 'component' is required.", 'component'));
        }

        return $this->respond(fn () => ApiEnvelope::fromOutcome(EditorBootstrap::craft()->build($component, $preset)));
    }

    // Pre:  GET; optional queries 'component', 'uid', 'handle'
    // Post: responds with the matching presets, each with its version
    public function actionPresets(): Response
    {
        $component = $this->stringQuery('component');
        $uid = $this->stringQuery('uid');
        $handle = $this->stringQuery('handle');

        return $this->respond(fn (ApiActions $api) => ApiEnvelope::withVersions($api->presets($component, $uid, $handle), true));
    }

    // Pre:  GET; optional queries 'component' and 'uid'
    // Post: responds with the preset file of the preset 'uid' names, the presets of 'component', or every preset,
    //       named after the site and stamped now (UTC); never writes, so it answers while read-only
    public function actionExport(): Response
    {
        $component = $this->stringQuery('component');
        $uid = $this->stringQuery('uid');

        return $this->respond(fn (ApiActions $api) => $api->export($component, $uid, Craft::$app->getSystemName(), gmdate('Y-m-d\\TH:i:s\\Z')));
    }

    // Pre:  POST with {component, variant, settings}
    // Post: responds with the canonical settings or the validation errors; never writes
    public function actionValidate(): Response
    {
        return $this->respondWithBody(fn (ApiActions $api, mixed $body) => $api->validate($body));
    }

    // Pre:  POST with {component, variant, handle, name, settings, uid?, sortOrder?, isDefault?}; not read-only
    // Post: responds with the created preset (with its version) or the errors
    public function actionCreate(): Response
    {
        return $this->respondWithBody(fn (ApiActions $api, mixed $body) => ApiEnvelope::withVersions($api->create($body)));
    }

    // Pre:  POST with any of {variant, handle, name, settings, sortOrder, isDefault} and an
    //       optional expectedVersion; not read-only
    // Post: responds with the updated preset (with its new version) or the errors; 409 'version_conflict'
    //       with the current preset, writing nothing, when expectedVersion is not its version; 409 'in_use'
    //       with the content and presets that rely on it as data, writing nothing, when it removes
    //       isDefault from its component's default (PresetManager::save())
    public function actionUpdate(string $uid): Response
    {
        return $this->respondWithBody(fn (ApiActions $api, mixed $body): array => self::versioned(
            $this->presets()->getByUid($uid),
            $body,
            static fn (mixed $changes) => $api->update($uid, $changes),
        ));
    }

    // Pre:  POST with optional {handle, name}; not read-only
    // Post: responds with the copy (with its version) or the errors
    public function actionDuplicate(string $uid): Response
    {
        return $this->respondWithBody(fn (ApiActions $api, mixed $body) => ApiEnvelope::withVersions($api->duplicate($uid, $body)), true);
    }

    // Pre:  POST with an optional {expectedVersion}; not read-only
    // Post: responds with the removed preset or the errors; 409 'version_conflict' with the current preset
    //       when expectedVersion is not its version, and 409 'in_use' with the usage (API5) while content
    //       other than revisions, or another preset, still uses it (PresetManager::deleteRefusal()); nothing
    //       is deleted on a refusal. The Project Config handler removes a deleted preset's review
    public function actionDelete(string $uid): Response
    {
        return $this->respondWithBody(fn (ApiActions $api, mixed $body) => self::versioned(
            $this->presets()->getByUid($uid),
            $body,
            static fn () => $api->delete($uid),
        ), true);
    }

    // Pre:  GET
    // Post: responds with the users of preset $uid (API5): {content, presets}, as PresetManager guards its
    //       delete on; 404 for an unknown uid
    public function actionUsage(string $uid): Response
    {
        return $this->respond(fn (ApiActions $api) => $api->usage($uid));
    }

    // Pre:  GET
    // Post: responds with the places preset $uid can be edited in context (PageContext::contexts(), PAGE-TEMPLATES.md
    //       §4.4): the slots of the templates that name it, then the page blocks that render it; 404 for an unknown uid
    public function actionContexts(string $uid): Response
    {
        return $this->respond(function () use ($uid): array {
            $preset = $this->presets()->getByUid($uid);
            if ($preset === null) {
                return ApiEnvelope::error(404, PresetManager::E_NOT_FOUND, "No preset {$uid}.", 'uid');
            }

            return ApiEnvelope::fromOutcome(Outcome::success(PageContext::contexts($preset, $this->presets()->getManager()->usage($preset), BaseFields::templatesService()->all())));
        });
    }

    // Pre:  GET; optional queries 'status' (open|resolved) and 'component'
    // Post: responds with the reviews of the stored presets, newest first (§7.4); 400 for another status
    public function actionReviews(): Response
    {
        $status = $this->stringQuery('status');
        $component = $this->stringQuery('component');

        return $this->respond(fn () => ApiEnvelope::fromOutcome(Reviews::craft()->search($this->presets()->getAll(), $status, $component)));
    }

    // Pre:  POST (beforeAction() answers 405 otherwise, ApiEnvelope::POST_ACTIONS) with {status:
    //       open|resolved, note?}; allowed while read-only (the review is DB-only)
    // Post: responds with the stored review of preset $uid; 404 for an unknown uid, 400 for a bad body
    public function actionReview(string $uid): Response
    {
        $userId = Craft::$app->getUser()->getId();

        return $this->respondWithBody(fn (ApiActions $api, mixed $body) => ApiEnvelope::fromOutcome(Reviews::craft()->submit(
            $this->presets()->getByUid($uid),
            $uid,
            $body,
            $userId !== null ? (int) $userId : null,
        )), true);
    }

    // Pre:  GET
    // Post: responds with {uid, url, thumbUrl, title, kind, width, height} of asset $uid (API3), or 404, as for an
    //       asset the CP user may not view
    public function actionAsset(string $uid): Response
    {
        return $this->respond(fn (): array => self::assetResult($uid, self::assetInfo(self::viewable(Asset::find()->uid($uid)->status(null)->one()))));
    }

    // Pre:  GET; $id is an asset element id (Craft's asset selector modal returns ids)
    // Post: responds with the same payload as actionAsset() (its uid included) for that asset, or 404
    //       'not_found' when there is none
    public function actionAssetById(int $id): Response
    {
        return $this->respond(fn (): array => self::assetResult((string) $id, self::assetInfo(self::viewable(Asset::find()->id($id)->status(null)->one()))));
    }

    // Pre:  $asset is the found element, or null
    // Post: returns it when the CP user may view it (Elements::canView()), else null: the answer gives its file's
    //       URL, so an asset the user cannot see answers as a missing one (SECURITY-REVIEW-2026-11.md F4)
    private static function viewable(mixed $asset): mixed
    {
        return $asset instanceof Asset && Craft::$app->getElements()->canView($asset) ? $asset : null;
    }

    // Pre:  $asset is the found element, or null
    // Post: returns the asset's {uid, url, thumbUrl (240 px), title (the filename when untitled), kind,
    //       width, height}, or null when $asset is not an Asset; the one builder of both asset actions
    private static function assetInfo(mixed $asset): ?array
    {
        if (!$asset instanceof Asset) {
            return null;
        }

        return [
            'uid' => (string) $asset->uid,
            'url' => $asset->getUrl(),
            'thumbUrl' => Craft::$app->getAssets()->getThumbUrl($asset, 240, 240),
            'title' => (string) ($asset->title ?? $asset->getFilename()),
            'kind' => (string) $asset->kind,
            'width' => $asset->getWidth(),
            'height' => $asset->getHeight(),
        ];
    }

    // Pre:  $info is the asset's data (assetInfo()), or null when no asset has $key (a uid or an element id)
    // Post: returns ['status', 'body']: 200 with {uid, url, thumbUrl, title, kind, width, height} (url and
    //       thumbUrl null when the volume has no public URL, width and height null when unknown, as
    //       integers otherwise), or 404 'not_found' at 'id' for a numeric key, at 'uid' otherwise
    public static function assetResult(string $key, ?array $info): array
    {
        if ($info === null) {
            $byId = ctype_digit($key);

            return ApiEnvelope::error(404, PresetManager::E_NOT_FOUND, $byId ? "No asset with id {$key}." : "No asset with uid {$key}.", $byId ? 'id' : 'uid');
        }
        $nullableInt = static fn (mixed $value): ?int => is_numeric($value) ? (int) $value : null;
        $nullableString = static fn (mixed $value): ?string => is_string($value) && $value !== '' ? $value : null;

        return ['status' => 200, 'body' => ApiEnvelope::success([
            'uid' => (string) ($info['uid'] ?? $key),
            'url' => $nullableString($info['url'] ?? null),
            'thumbUrl' => $nullableString($info['thumbUrl'] ?? null),
            'title' => (string) ($info['title'] ?? ''),
            'kind' => (string) ($info['kind'] ?? 'unknown'),
            'width' => $nullableInt($info['width'] ?? null),
            'height' => $nullableInt($info['height'] ?? null),
        ])];
    }

    // Pre:  $current is the stored preset the write targets (null when it does not exist); $write performs
    //       the write given $body without expectedVersion, returning ['status', 'body'] with one preset
    //       payload as success data
    // Post: returns PresetVersion::refusal()'s answer when the body's expectedVersion does not match
    //       $current (nothing written), else $write's result with the preset's version added
    public static function versioned(?Preset $current, mixed $body, \Closure $write): array
    {
        $refusal = PresetVersion::refusal($current, $body);

        return $refusal !== null ? ApiEnvelope::fromOutcome($refusal) : ApiEnvelope::withVersions($write(PresetVersion::strip($body)));
    }

    // Pre:  POST with an import payload; optional query 'dryRun'; not read-only unless dry-run
    // Post: responds with the import report
    public function actionImport(): Response
    {
        $dryRun = ApiEnvelope::flag($this->request->getQueryParam('dryRun'));

        return $this->respondWithBody(fn (ApiActions $api, mixed $body) => $api->import($body, $dryRun));
    }

    // Pre:  GET
    // Post: responds with the import line's board of every Figma file (LineApi::files())
    public function actionLineFiles(): Response
    {
        return $this->respondLine(static fn (LineApi $line): Outcome => Outcome::success($line->files()));
    }

    // Pre:  GET; $fileKey comes from the route
    // Post: responds with the board of Figma file $fileKey (LineApi::file()), or 404
    public function actionLineFile(string $fileKey): Response
    {
        return $this->respondLine(static fn (LineApi $line): Outcome => $line->file($fileKey));
    }

    // Pre:  POST; $fileKey comes from the route; allowed while read-only
    // Post: responds with the sync of Figma file $fileKey and its board after it (LineApi::sync()), through the REST
    //       API and FIGMA_TOKEN, guarded by a per-file mutex (409 'busy') and rate-limit cooldown (429 'rate_limited');
    //       503 'figma_unavailable' without a token, 502 'figma_refused' when Figma refuses the file, 503
    //       'line_unavailable' without the line's tables
    public function actionLineSync(string $fileKey): Response
    {
        $userId = $this->userId();
        $result = self::lineSyncLocked(
            $fileKey,
            Craft::$app->getMutex(),
            Craft::$app->getCache(),
            fn (): array => $this->lineEnvelope(static fn (LineApi $line): Outcome => $line->sync($fileKey, static fn (): FigmaSource => RestFigmaSource::forSync(), $userId)),
        );
        if ($result['status'] === 429) {
            $this->response->getHeaders()->set('Retry-After', (string) self::LINE_SYNC_COOLDOWN);
        }

        return $this->envelope($result);
    }

    // Pre:  $fileKey is a Figma file key; $work returns ['status', 'body'] of the sync; $now() returns microtime
    // Post: runs $work holding the file's sync mutex (0 s wait: 409 'busy' when another sync holds it) and subject
    //       to a per-file cooldown in $cache (429 'rate_limited' within LINE_SYNC_COOLDOWN seconds of the last
    //       sync attempt)
    public static function lineSyncLocked(string $fileKey, Mutex $mutex, ?CacheInterface $cache, \Closure $work, ?\Closure $now = null): array
    {
        $lock = "fields-library:figma-sync:{$fileKey}";
        if (!$mutex->acquire($lock)) {
            return ApiEnvelope::error(409, StructureApi::E_BUSY, 'A sync of this Figma file is already running: try again in a moment.', 'fileKey');
        }
        try {
            $clock = $now ?? static fn (): float => microtime(true);
            $rateKey = "{$lock}:api-at";
            if ($cache !== null) {
                $last = $cache->get($rateKey);
                if (is_int($last) || is_float($last)) {
                    $wait = (float) $last + self::LINE_SYNC_COOLDOWN - $clock();
                    if ($wait > 0) {
                        $seconds = max(1, (int) ceil($wait));

                        return ApiEnvelope::error(429, self::E_RATE_LIMITED, "This Figma file was just synced: wait {$seconds} s and try again.", 'fileKey');
                    }
                }
            }
            $result = $work();
            if ($cache !== null && !in_array($result['status'], [404, 503], true)) {
                $cache->set($rateKey, $clock(), self::LINE_SYNC_COOLDOWN + 5);
            }

            return $result;
        } finally {
            $mutex->release($lock);
        }
    }

    // Pre:  POST; $fileKey comes from the route; allowed while read-only (the line's own state); an admin's
    // Post: responds with LineApi::forget(): {fileKey, items, problems, events}, the file's items off the line with their
    //       problems and history; 403 for a user who is not an admin, 409 'imported' while a component is imported from
    //       the file, 404 when the line holds nothing of it
    public function actionLineForget(string $fileKey): Response
    {
        $admin = Craft::$app->getUser()->getIsAdmin();
        $userId = $this->userId();

        return $this->respondLine(static function (LineApi $line) use ($fileKey, $admin, $userId): Outcome {
            $outcome = $line->forget($fileKey, $admin);
            if ($outcome->ok) {
                Craft::info("The Figma file {$fileKey} was taken off the import line by user {$userId}: " . json_encode($outcome->data), __METHOD__);
            }

            return $outcome;
        });
    }

    // Pre:  GET; $fileKey and $node (Figma's URL form, 2087-4348) come from the route; optional query 'component'
    // Post: responds with the item's view (LineApi::item()), or 404
    public function actionLineItem(string $fileKey, string $node): Response
    {
        $handle = $this->stringQuery('component');

        return $this->respondLine(static fn (LineApi $line): Outcome => $line->item($fileKey, PresetsCpController::nodeOfSegment($node), $handle));
    }

    // Pre:  none
    // Post: responds with LineApi::measure(): {structure, previewUrl}, 409 'not_imported' or 'no_plan', 404 for an
    //       unknown item
    public function actionLineMeasure(string $fileKey, string $node): Response
    {
        $handle = $this->stringQuery('component');

        return $this->respondLine(static fn (LineApi $line): Outcome => $line->measure($fileKey, PresetsCpController::nodeOfSegment($node), $handle));
    }

    // Pre:  POST with {fidelity}: the report the reviewer's browser measured; allowed while read-only
    // Post: responds with LineApi::check(): {result: the check, view}, 409 'not_imported' or 'no_plan', 400 for a bad
    //       body, 404 for an unknown item
    public function actionLineCheck(string $fileKey, string $node): Response
    {
        return $this->respondLineWithBody(fn (LineApi $line, mixed $body, ?int $userId): Outcome => $line->check($fileKey, PresetsCpController::nodeOfSegment($node), $this->stringQuery('component'), $body, $userId));
    }

    // Pre:  POST with {verdict: ok|review, note?}; allowed while read-only
    // Post: responds with LineApi::verdict(): {result, view}, 409 'unresolved_problems' (with the problems) or
    //       'not_imported', 400 for a bad body, 404 for an unknown item
    public function actionLineVerdict(string $fileKey, string $node): Response
    {
        return $this->respondLineWithBody(fn (LineApi $line, mixed $body, ?int $userId): Outcome => $line->verdict($fileKey, PresetsCpController::nodeOfSegment($node), $this->stringQuery('component'), $body, $userId));
    }

    // Pre:  POST with {message, target, node?, breakpoint?}; allowed while read-only
    // Post: responds with LineApi::addProblem(): {result: the problem, view}, 400 for a bad body, 404 for an
    //       unknown item
    public function actionLineProblem(string $fileKey, string $node): Response
    {
        return $this->respondLineWithBody(fn (LineApi $line, mixed $body, ?int $userId): Outcome => $line->addProblem($fileKey, PresetsCpController::nodeOfSegment($node), $this->stringQuery('component'), $body, $userId));
    }

    // Pre:  POST with {node, place} or {remove: true}; refused while read-only (ApiEnvelope::WRITE_ACTIONS)
    // Post: responds with FormPlacementApi::respond(): the form's place in imported component $component marked, moved or
    //       removed, its package rebuilt and its migration written; 403 for a user who is not an admin
    public function actionImportForm(string $component): Response
    {
        $body = $this->body(true);
        if ($body instanceof \JsonException) {
            return $this->envelope(ApiEnvelope::error(400, ApiEnvelope::E_BAD_JSON, 'The request body is not valid JSON: ' . $body->getMessage()));
        }

        return $this->envelope(FormPlacementApi::respond(
            Rebuild::craft(),
            $component,
            $body,
            Craft::$app->getUser()->getIsAdmin(),
            BaseFields::componentsService()->getImports()->importOf($component) !== null,
        ));
    }

    // Pre:  POST; $component and $preset come from the route; refused while read-only (ApiEnvelope::WRITE_ACTIONS)
    // Post: responds with ImportRemovalApi::dropPreset(): the imported preset out of the import for good and its stored
    //       copy deleted, under the imports' lock (409 'busy' while another import write runs)
    public function actionImportDrop(string $component, string $preset): Response
    {
        $isAdmin = Craft::$app->getUser()->getIsAdmin();
        $isImport = BaseFields::componentsService()->getImports()->importOf($component) !== null;

        return $this->envelope(self::importsLocked(static fn (): array => ImportRemovalApi::dropPreset(
            Rebuild::craft(),
            BaseFields::presetsService()->getManager(),
            $component,
            $preset,
            $isAdmin,
            $isImport,
        )));
    }

    // Pre:  POST; $component comes from the route; refused while read-only (ApiEnvelope::WRITE_ACTIONS)
    // Post: responds with ImportRemovalApi::removeImport(): the imported component removed as figma/remove does, for
    //       an admin with an elevated session, under the imports' lock
    public function actionImportRemove(string $component): Response
    {
        $isAdmin = Craft::$app->getUser()->getIsAdmin();
        $elevated = self::elevated();
        $userId = $this->userId();

        return $this->envelope(self::importsLocked(static function () use ($component, $isAdmin, $elevated, $userId): array {
            $response = ImportRemovalApi::removeImport(ImportRemoval::craft(), $component, $isAdmin, $elevated);
            if ($response['status'] === 200) {
                Craft::info("The import {$component} was removed by user {$userId}.", __METHOD__);
            }

            return $response;
        }));
    }

    // Pre:  POST; $fileKey comes from the route; refused while read-only (ApiEnvelope::WRITE_ACTIONS)
    // Post: responds with ImportRemovalApi::removeFileImports(): every component imported from the Figma file removed,
    //       each checked before any goes, for an admin with an elevated session, under the imports' lock
    public function actionLineRemoveImports(string $fileKey): Response
    {
        $isAdmin = Craft::$app->getUser()->getIsAdmin();
        $elevated = self::elevated();
        $userId = $this->userId();

        return $this->envelope(self::importsLocked(static function () use ($fileKey, $isAdmin, $elevated, $userId): array {
            $response = ImportRemovalApi::removeFileImports(ImportRemoval::craft(), $fileKey, $isAdmin, $elevated);
            if ($response['status'] === 200) {
                Craft::info("The imports of the Figma file {$fileKey} were removed by user {$userId}: " . implode(', ', $response['body']['data']['removed'] ?? []), __METHOD__);
            }

            return $response;
        }));
    }

    // Pre:  none
    // Post: returns whether the CP user's session is elevated (they confirmed their password lately)
    private static function elevated(): bool
    {
        $user = Craft::$app->getUser();

        return $user instanceof \craft\web\User && $user->getHasElevatedSession();
    }

    // Pre:  $work returns ['status', 'body']
    // Post: runs $work holding the imports' lock, so two writes of the site's imports never interleave, and returns
    //       what it returns; 409 'busy' when another holds the lock
    private static function importsLocked(\Closure $work): array
    {
        $mutex = Craft::$app->getMutex();
        if (!$mutex->acquire(self::IMPORTS_LOCK, 10)) {
            return ApiEnvelope::error(409, StructureApi::E_BUSY, 'Another change to the imports is running: try again in a moment.');
        }
        try {
            return $work();
        } finally {
            $mutex->release(self::IMPORTS_LOCK);
        }
    }

    // Pre:  POST with {document, settings?, states?, repeat?}; refused while read-only (ApiEnvelope::WRITE_ACTIONS)
    // Post: responds with StructureApi::preview(): a Structure mode draft rendered (docs/specs/STRUCTURE-MODE.md §4.4)
    public function actionStructurePreview(): Response
    {
        $body = $this->body(true);
        if ($body instanceof \JsonException) {
            return $this->envelope(ApiEnvelope::error(400, ApiEnvelope::E_BAD_JSON, 'The request body is not valid JSON: ' . $body->getMessage()));
        }

        return $this->envelope(CraftStructureSite::api()->preview($body));
    }

    // Pre:  POST with {handle, name, engine}; refused while read-only (ApiEnvelope::WRITE_ACTIONS)
    // Post: responds with StructureApi::create(): a component of the site's own made from a blank canvas and its
    //       migration (docs/specs/STRUCTURE-MODE.md §3)
    public function actionStructureCreate(): Response
    {
        $body = $this->body(true);
        if ($body instanceof \JsonException) {
            return $this->envelope(ApiEnvelope::error(400, ApiEnvelope::E_BAD_JSON, 'The request body is not valid JSON: ' . $body->getMessage()));
        }

        return $this->envelope(CraftStructureSite::api()->create($body));
    }

    // Pre:  POST with {document, expectedHash}; refused while read-only (ApiEnvelope::WRITE_ACTIONS)
    // Post: responds with StructureApi::apply(): the draft written over structure component $component's package, its
    //       stored presets kept valid and its migration written (docs/specs/STRUCTURE-MODE.md §4.5)
    public function actionStructureApply(string $component): Response
    {
        $body = $this->body(true);
        if ($body instanceof \JsonException) {
            return $this->envelope(ApiEnvelope::error(400, ApiEnvelope::E_BAD_JSON, 'The request body is not valid JSON: ' . $body->getMessage()));
        }

        return $this->envelope(CraftStructureSite::api()->apply($component, $body));
    }

    // Pre:  POST with {target}; allowed while read-only
    // Post: responds with LineApi::moveProblem(): {result: the problem, view}, 400 for a bad target, 404 for an
    //       unknown item or problem
    public function actionLineMove(string $fileKey, string $node, int $id): Response
    {
        return $this->respondLineWithBody(fn (LineApi $line, mixed $body, ?int $userId): Outcome => $line->moveProblem($fileKey, PresetsCpController::nodeOfSegment($node), $this->stringQuery('component'), $id, $body, $userId));
    }

    // Pre:  POST with {status: resolved|dismissed}; allowed while read-only
    // Post: responds with LineApi::closeProblem(): {result: the problem, view}, 400 for a bad status, 404 for an
    //       unknown item or problem
    public function actionLineClose(string $fileKey, string $node, int $id): Response
    {
        return $this->respondLineWithBody(fn (LineApi $line, mixed $body, ?int $userId): Outcome => $line->closeProblem($fileKey, PresetsCpController::nodeOfSegment($node), $this->stringQuery('component'), $id, $body, $userId));
    }

    // Pre:  POST with {channel}; allowed while read-only
    // Post: responds with LineApi::deliver(): {result: {channel, output, posted}, view}, 404 for a channel the site
    //       lacks or an unknown item
    public function actionLineDeliver(string $fileKey, string $node): Response
    {
        return $this->respondLineWithBody(fn (LineApi $line, mixed $body, ?int $userId): Outcome => $line->deliver($fileKey, PresetsCpController::nodeOfSegment($node), $this->stringQuery('component'), $body, $userId));
    }

    // Pre:  $action maps the line API to an Outcome
    // Post: returns ApiEnvelope::fromOutcome() of it, or a 500 serverError() array when an uncaught error escapes
    private function lineEnvelope(\Closure $action): array
    {
        try {
            return ApiEnvelope::fromOutcome($action(LineApi::craft()));
        } catch (\Throwable $e) {
            return self::serverError($e);
        }
    }

    // Pre:  $action maps the line API to an Outcome
    // Post: responds with ApiEnvelope::fromOutcome() of it; an uncaught error is logged and answered with a 500
    //       envelope (the message is included only in devMode)
    private function respondLine(\Closure $action): Response
    {
        return $this->envelope($this->lineEnvelope($action));
    }

    // Pre:  $action maps the line API, the decoded body ([] when empty) and the CP user's id to an Outcome
    // Post: responds with its result as respondLine() does, or 400 'invalid_json' when the JSON body does not decode
    private function respondLineWithBody(\Closure $action): Response
    {
        $body = $this->body(true);
        if ($body instanceof \JsonException) {
            return $this->envelope(ApiEnvelope::error(400, ApiEnvelope::E_BAD_JSON, 'The request body is not valid JSON: ' . $body->getMessage()));
        }
        $userId = $this->userId();

        return $this->respondLine(static fn (LineApi $line): Outcome => $action($line, $body, $userId));
    }

    // Pre:  none
    // Post: returns the logged-in CP user's id, or null
    private function userId(): ?int
    {
        $id = Craft::$app->getUser()->getId();

        return $id !== null ? (int) $id : null;
    }

    // Pre:  the plugin is installed and the Presets service is registered under Presets::SERVICE_ID
    // Post: returns the Presets service
    private function presets(): Presets
    {
        return BaseFields::presetsService();
    }

    // Pre:  $action maps the API actions to ['status', 'body']
    // Post: responds with its result; an uncaught error is logged and answered with a 500 envelope (the
    //       message is included only in devMode)
    private function respond(callable $action): Response
    {
        try {
            $result = $action($this->presets()->getApi());
        } catch (\Throwable $e) {
            $result = self::serverError($e);
        }

        return $this->envelope($result);
    }

    // Pre:  $action maps the API actions and the decoded body to ['status', 'body']
    // Post: responds with its result, or 400 'invalid_json' when the JSON body does not decode; an empty
    //       body reaches $action as null, or as [] when $emptyIsObject
    private function respondWithBody(callable $action, bool $emptyIsObject = false): Response
    {
        $body = $this->body($emptyIsObject);
        if ($body instanceof \JsonException) {
            return $this->envelope(ApiEnvelope::error(400, ApiEnvelope::E_BAD_JSON, 'The request body is not valid JSON: ' . $body->getMessage()));
        }

        return $this->respond(fn (ApiActions $api) => $action($api, $body));
    }

    // Pre:  none
    // Post: returns the decoded body: the raw JSON for an application/json request (null when empty, or []
    //       when $emptyIsObject), else the form body params without the CSRF token; a \JsonException
    //       when the JSON does not decode
    private function body(bool $emptyIsObject): mixed
    {
        if (!$this->request->getIsJson()) {
            $params = $this->request->getBodyParams();
            unset($params[$this->request->csrfParam]);

            return $params === [] && !$emptyIsObject ? null : $params;
        }

        $raw = trim((string) $this->request->getRawBody());
        if ($raw === '') {
            return $emptyIsObject ? [] : null;
        }
        try {
            return json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            return $e;
        }
    }

    // Pre:  none
    // Post: returns the query parameter $name as a non-empty string, or null
    private function stringQuery(string $name): ?string
    {
        $value = $this->request->getQueryParam($name);

        return is_string($value) && $value !== '' ? $value : null;
    }
}
