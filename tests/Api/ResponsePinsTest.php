<?php

use celo4ever\fieldslibrary\controllers\ApiController;
use celo4ever\fieldslibrary\controllers\BrandController;
use celo4ever\fieldslibrary\figma\extract\FigmaRefusal;
use celo4ever\fieldslibrary\line\channels\DevResourceLink;
use celo4ever\fieldslibrary\presets\ApiEnvelope;
use celo4ever\fieldslibrary\presets\Outcome;
use celo4ever\fieldslibrary\render\editor\EditorBootstrap;
use celo4ever\fieldslibrary\presets\PresetVersion;
use celo4ever\fieldslibrary\tests\Brand\Support\BrandEdits;
use celo4ever\fieldslibrary\tests\Brand\Support\BrandHarness;
use celo4ever\fieldslibrary\tests\Presets\Support\Harness;

require_once dirname(__DIR__) . '/Line/support.php';
require_once dirname(__DIR__) . '/Brand/Support/foundations.php';

// The wire format of the CP JSON API, pinned byte for byte: every endpoint the editor, the presets pages, the
// Brand page and the import line's pages call, with its refusals, over the shipped components and presets (and the
// site's Brand), and for the line over the Ilumnia imports with the line's tables in memory (tests/Line/support.php).
// Each case is the [status, body] its controller sends; tests/golden/api/<case>.txt holds the status on the
// first line and the encoded body after it. FL_UPDATE_GOLDENS=1 rewrites them.

const FL_PIN_DIR = __DIR__ . '/../golden/api';
const FL_PIN_BUTTON = '427378fc-e682-4fdc-9d80-7f551f488c8e';
const FL_PIN_HERO = 'de2cb205-d3a0-4dca-8ebd-d0872887cdf7';
const FL_PIN_GONE = '99999999-9999-4999-8999-999999999999';
const FL_PIN_URLS = ['api' => '/admin/fields-library/api', 'preview' => '/admin/fields-library/preview', 'cp' => '/admin/fields-library', 'assetsModal' => '/admin/actions/element-selector-modals/body'];

// Pre:  none
// Post: returns a harness over the shipped components with every shipped preset installed
function fl_pin_real(): Harness
{
    $h = Harness::real();
    expect($h->service->install()->ok())->toBeTrue();

    return $h;
}

// Pre:  none
// Post: returns the API actions of a fresh fl_pin_real() harness, and the harness
function fl_pin_api(): array
{
    $h = fl_pin_real();

    return [$h->api(), $h];
}

// Pre:  $h is a harness
// Post: returns the bootstrap builder of $h with a fixed brand, URLs and CSRF token, and no review
function fl_pin_bootstrap(Harness $h): EditorBootstrap
{
    $brand = static fn (): array => ['vars' => ['--fl-primary-500' => '#4000ff'], 'fonts' => [['slug' => 'principal', 'family' => 'Manrope', 'source' => 'google', 'href' => 'https://fonts.example/manrope']]];

    return new EditorBootstrap($h->manager(), $brand, FL_PIN_URLS, ['name' => 'CRAFT_CSRF_TOKEN', 'token' => 'tok']);
}

// Pre:  $result is a successful bootstrap [status, body] over fl_pin_real()
// Post: returns it with data.registry and data.display replaced by a marker, once both are checked to be
//       GET api/controls' data and its display: the registry is pinned by the 'controls' case
function fl_pin_without_registry(array $result): array
{
    $controls = json_decode(ApiEnvelope::encode(fl_pin_api()[0]->controls()['body']), true)['data'];
    $data = json_decode(ApiEnvelope::encode(['x' => $result['body']['data']]), true)['x'];
    expect($data['registry'])->toBe($controls)
        ->and($data['display'])->toBe($controls['display']);
    $result['body']['data']['registry'] = 'GET api/controls';
    $result['body']['data']['display'] = 'GET api/controls: display';

    return $result;
}

// Pre:  $h holds the site's Brand; $change edits the brand of the body
// Post: returns the save body {brand, expectedVersion} of the stored Brand after $change
function fl_pin_brand_body(BrandHarness $h, ?\Closure $change = null): array
{
    $brand = $h->brand->current();

    return ['brand' => $change !== null ? $change($brand) : $brand, 'expectedVersion' => $h->brand::version($brand)];
}

// Pre:  none
// Post: returns case name => closure answering [status, body] as the controller sends it
function fl_pin_cases(): array
{
    $cases = [];

    // Components, schema and controls (GET).
    $cases['components'] = static fn (): array => fl_pin_api()[0]->components();
    foreach (Harness::real()->catalog->handles() as $handle) {
        $cases["component.{$handle}"] = static fn (): array => fl_pin_api()[0]->component($handle);
    }
    $cases['component.unknown'] = static fn (): array => fl_pin_api()[0]->component('ghost');
    $cases['schema.hero'] = static fn (): array => fl_pin_api()[0]->schema('hero');
    $cases['schema.entries.cards'] = static fn (): array => fl_pin_api()[0]->schema('entries', 'cards');
    $cases['schema.unknown-variant'] = static fn (): array => fl_pin_api()[0]->schema('hero', 'wide');
    $cases['schema.unknown-component'] = static fn (): array => fl_pin_api()[0]->schema('ghost');
    $cases['controls'] = static fn (): array => fl_pin_api()[0]->controls();

    // The editor bootstrap.
    $cases['bootstrap.hero'] = static fn (): array => fl_pin_without_registry(ApiEnvelope::fromOutcome(fl_pin_bootstrap(fl_pin_real())->build('hero', FL_PIN_HERO)));
    $cases['bootstrap.button-style'] = static fn (): array => fl_pin_without_registry(ApiEnvelope::fromOutcome(fl_pin_bootstrap(fl_pin_real())->build('button-style')));
    $cases['bootstrap.unknown-component'] = static fn (): array => ApiEnvelope::fromOutcome(fl_pin_bootstrap(fl_pin_real())->build('ghost'));
    $cases['bootstrap.foreign-preset'] = static fn (): array => ApiEnvelope::fromOutcome(fl_pin_bootstrap(fl_pin_real())->build('cta', FL_PIN_HERO));

    // Presets: list, validate, create, update, duplicate, delete, import.
    $cases['presets.hero'] = static fn (): array => ApiEnvelope::withVersions(fl_pin_api()[0]->presets('hero'), true);
    $cases['presets.by-uid'] = static fn (): array => ApiEnvelope::withVersions(fl_pin_api()[0]->presets(null, FL_PIN_BUTTON), true);
    $cases['presets.handle-without-component'] = static fn (): array => fl_pin_api()[0]->presets(null, null, 'split');
    $cases['validate.warnings'] = static fn (): array => fl_pin_api()[0]->validate(['component' => 'hero', 'variant' => 'default', 'settings' => [
        'nodes' => ['button' => ['ref' => FL_PIN_GONE, 'stateRefs' => ['groupHover' => FL_PIN_HERO]], 'heading.title' => ['style' => ['textAlign' => 'center']]],
    ]]);
    $cases['validate.invalid'] = static fn (): array => fl_pin_api()[0]->validate(['component' => 'hero', 'variant' => 'default', 'settings' => ['nodes' => ['title' => ['style' => ['nope' => 'x']], 'ghost' => []]]]);
    $cases['validate.unknown-variant'] = static fn (): array => fl_pin_api()[0]->validate(['component' => 'hero', 'variant' => 'wide', 'settings' => []]);
    $cases['create.ok'] = static fn (): array => ApiEnvelope::withVersions(fl_pin_api()[0]->create(['component' => 'hero', 'variant' => 'default', 'handle' => 'mine', 'name' => 'Mine', 'settings' => ['nodes' => ['button' => ['ref' => FL_PIN_GONE]]]]));
    $cases['create.invalid'] = static fn (): array => ApiEnvelope::withVersions(fl_pin_api()[0]->create(['component' => 'hero', 'variant' => 'default', 'handle' => '9 Bad', 'name' => 'Bad', 'settings' => []]));
    $cases['create.handle-taken'] = static fn (): array => ApiEnvelope::withVersions(fl_pin_api()[0]->create(['component' => 'hero', 'variant' => 'default', 'handle' => 'split', 'name' => 'Split', 'settings' => []]));
    $cases['create.duplicate-uid'] = static fn (): array => ApiEnvelope::withVersions(fl_pin_api()[0]->create(['uid' => FL_PIN_HERO, 'component' => 'hero', 'variant' => 'default', 'handle' => 'other', 'name' => 'Other', 'settings' => []]));
    $cases['update.ok'] = static function (): array {
        [$api, $h] = fl_pin_api();
        $current = $h->manager()->byUid(FL_PIN_HERO);

        return ApiController::versioned($current, ['expectedVersion' => PresetVersion::of($current), 'name' => 'Renamed'], static fn (mixed $body): array => $api->update(FL_PIN_HERO, $body));
    };
    $cases['update.conflict'] = static function (): array {
        [$api, $h] = fl_pin_api();

        return ApiController::versioned($h->manager()->byUid(FL_PIN_HERO), ['expectedVersion' => str_repeat('0', 40), 'name' => 'Renamed'], static fn (mixed $body): array => $api->update(FL_PIN_HERO, $body));
    };
    $cases['update.bad-version'] = static function (): array {
        [$api, $h] = fl_pin_api();

        return ApiController::versioned($h->manager()->byUid(FL_PIN_HERO), ['expectedVersion' => 5], static fn (mixed $body): array => $api->update(FL_PIN_HERO, $body));
    };
    $cases['update.not-found'] = static function (): array {
        [$api] = fl_pin_api();

        return ApiController::versioned(null, ['name' => 'x'], static fn (mixed $body): array => $api->update(FL_PIN_GONE, $body));
    };
    $cases['update.moves-component'] = static function (): array {
        [$api, $h] = fl_pin_api();

        return ApiController::versioned($h->manager()->byUid(FL_PIN_HERO), ['component' => 'cta'], static fn (mixed $body): array => $api->update(FL_PIN_HERO, $body));
    };
    $cases['update.default-in-use'] = static function (): array {
        [$api, $h] = fl_pin_api();

        return ApiController::versioned($h->manager()->byUid(FL_PIN_BUTTON), ['isDefault' => false], static fn (mixed $body): array => $api->update(FL_PIN_BUTTON, $body));
    };
    $cases['duplicate.ok'] = static fn (): array => ApiEnvelope::withVersions(fl_pin_api()[0]->duplicate(FL_PIN_HERO, []));
    $cases['duplicate.invalid'] = static fn (): array => ApiEnvelope::withVersions(fl_pin_api()[0]->duplicate(FL_PIN_HERO, ['handle' => 5]));
    $cases['duplicate.not-found'] = static fn (): array => ApiEnvelope::withVersions(fl_pin_api()[0]->duplicate(FL_PIN_GONE, []));
    $cases['delete.ok'] = static function (): array {
        [$api, $h] = fl_pin_api();

        return ApiController::versioned($h->manager()->byUid(FL_PIN_HERO), [], static fn (): array => $api->delete(FL_PIN_HERO));
    };
    $cases['delete.in-use'] = static function (): array {
        [$api, $h] = fl_pin_api();

        return ApiController::versioned($h->manager()->byUid(FL_PIN_BUTTON), [], static fn (): array => $api->delete(FL_PIN_BUTTON));
    };
    $cases['delete.conflict'] = static function (): array {
        [$api, $h] = fl_pin_api();

        return ApiController::versioned($h->manager()->byUid(FL_PIN_HERO), ['expectedVersion' => str_repeat('0', 40)], static fn (): array => $api->delete(FL_PIN_HERO));
    };
    $cases['delete.not-found'] = static fn (): array => ApiController::versioned(null, [], static fn (): array => fl_pin_api()[0]->delete(FL_PIN_GONE));
    $cases['import.dry-run'] = static fn (): array => fl_pin_api()[0]->import(['presets' => [
        ['component' => 'hero', 'variant' => 'default', 'handle' => 'imported', 'name' => 'Imported', 'settings' => ['nodes' => ['button' => ['ref' => FL_PIN_GONE]]]],
        ['component' => 'hero', 'variant' => 'default', 'handle' => 'Bad', 'name' => 'Bad', 'settings' => []],
    ]], true);
    $cases['import.ok'] = static fn (): array => fl_pin_api()[0]->import([['component' => 'cta', 'variant' => 'default', 'handle' => 'imported', 'name' => 'Imported', 'settings' => []]], false);
    $cases['presets.export'] = static fn (): array => fl_pin_api()[0]->export(null, FL_PIN_HERO, 'Craft Base', '2026-11-24T18:00:00Z');

    // Usage and reviews.
    $cases['usage.default'] = static function (): array {
        $h = fl_pin_real();

        return $h->api()->usage(FL_PIN_BUTTON);
    };
    $cases['usage.not-found'] = static function (): array {
        $h = fl_pin_real();

        return $h->api()->usage(FL_PIN_GONE);
    };
    $cases['review.ok'] = static function (): array {
        $h = fl_pin_real();

        return ApiEnvelope::fromOutcome($h->reviews->submit($h->manager()->byUid(FL_PIN_HERO), FL_PIN_HERO, ['status' => 'open', 'note' => ' Check the spacing '], 1));
    };
    $cases['review.invalid'] = static function (): array {
        $h = fl_pin_real();

        return ApiEnvelope::fromOutcome($h->reviews->submit($h->manager()->byUid(FL_PIN_HERO), FL_PIN_HERO, ['status' => 'maybe', 'note' => 5], 1));
    };
    $cases['review.not-found'] = static function (): array {
        $h = fl_pin_real();

        return ApiEnvelope::fromOutcome($h->reviews->submit(null, FL_PIN_GONE, ['status' => 'open'], 1));
    };
    $cases['reviews.open'] = static function (): array {
        $h = fl_pin_real();
        $h->reviews->submit($h->manager()->byUid(FL_PIN_HERO), FL_PIN_HERO, ['status' => 'open', 'note' => 'Check'], 1);
        $h->reviews->submit($h->manager()->byUid(FL_PIN_BUTTON), FL_PIN_BUTTON, ['status' => 'resolved'], null);

        return ApiEnvelope::fromOutcome($h->reviews->search($h->manager()->all(), 'open', null));
    };
    $cases['reviews.invalid-status'] = static function (): array {
        $h = fl_pin_real();

        return ApiEnvelope::fromOutcome($h->reviews->search($h->manager()->all(), 'pending', null));
    };

    // The import line (line\LineApi): the board, an item, a person's actions, a delivery, a sync.
    $lineChecked = static function (): array {
        [$api, $line] = fl_ln_api();
        fl_ln_checked($line);

        return [$api, $line];
    };
    $lineProblem = static function (\celo4ever\fieldslibrary\line\Line $line, string $code): int {
        $item = $line->item(\celo4ever\fieldslibrary\line\ItemRef::ofImport(FL_LN_HANDLE, (array) fl_ln_catalog()->sourceOf(FL_LN_HANDLE)));
        foreach ($line->problems($item['id']) as $problem) {
            if ($problem['code'] === $code) {
                return $problem['id'];
            }
        }

        return 0;
    };
    $cases['line.files'] = static fn (): array => ApiEnvelope::fromOutcome(Outcome::success($lineChecked()[0]->files()));
    $cases['line.file.not-found'] = static fn (): array => ApiEnvelope::fromOutcome(fl_ln_api()[0]->file('NoSuchFile0'));
    $cases['line.item'] = static fn (): array => ApiEnvelope::fromOutcome($lineChecked()[0]->item(FL_LN_FILE, FL_LN_NODE));
    $cases['line.item.not-imported'] = static function (): array {
        [$api, $line] = fl_ln_api();
        $line->recordSync(FL_LN_FILE, ['nodeId' => '3000:1', 'name' => 'Testimonials', 'figmaStatus' => 'ready', 'figmaHash' => FL_FP_1], false, 7);

        return ApiEnvelope::fromOutcome($api->item(FL_LN_FILE, '3000:1'));
    };
    $cases['line.item.not-found'] = static fn (): array => ApiEnvelope::fromOutcome(fl_ln_api()[0]->item(FL_LN_FILE, '9:9'));
    $cases['line.verdict.unresolved'] = static fn (): array => ApiEnvelope::fromOutcome($lineChecked()[0]->verdict(FL_LN_FILE, FL_LN_NODE, null, ['buildHash' => fl_ln_build_hash(), 'verdict' => 'ok'], 7));
    $cases['line.verdict.changes'] = static fn (): array => ApiEnvelope::fromOutcome(fl_ln_api()[0]->verdict(FL_LN_FILE, FL_LN_NODE, null, ['buildHash' => fl_ln_build_hash(), 'verdict' => 'review', 'note' => 'The cards overlap at lg.'], 7));
    $cases['line.verdict.ok-unlinked'] = static fn (): array => ApiEnvelope::fromOutcome(fl_ln_api(null, null, true, new DevResourceLink(new FlLfDevResources([], new FigmaRefusal('Figma refused the file ' . FL_LN_FILE . ' (403: Invalid scope): FIGMA_TOKEN needs the scope file_dev_resources:read and an account that can open the file.', 403, 'file_dev_resources:read'))))[0]->verdict(FL_LN_FILE, FL_LN_NODE, null, ['buildHash' => fl_ln_build_hash(), 'verdict' => 'ok'], 7));
    $cases['line.check'] = static fn (): array => ApiEnvelope::fromOutcome(fl_ln_api()[0]->check(FL_LN_FILE, FL_LN_NODE, null, ['fidelity' => fl_ln_fidelity()], 7));
    $cases['line.measure.no-plan'] = static fn (): array => ApiEnvelope::fromOutcome(fl_ln_api(null, null, true, null, static fn (): ?array => null)[0]->measure(FL_LN_FILE, FL_LN_NODE, null));
    $cases['line.verdict.invalid'] = static fn (): array => ApiEnvelope::fromOutcome(fl_ln_api()[0]->verdict(FL_LN_FILE, FL_LN_NODE, null, ['buildHash' => fl_ln_build_hash(), 'verdict' => 'maybe'], 7));
    $cases['line.problem.added'] = static fn (): array => ApiEnvelope::fromOutcome(fl_ln_api()[0]->addProblem(FL_LN_FILE, FL_LN_NODE, null, ['message' => 'The title wraps too early.', 'target' => 'preset', 'node' => 'title', 'breakpoint' => 'lg'], 7));
    $cases['line.problem.invalid'] = static fn (): array => ApiEnvelope::fromOutcome(fl_ln_api()[0]->addProblem(FL_LN_FILE, FL_LN_NODE, null, ['message' => '', 'target' => 'designer', 'breakpoint' => '2xl'], 7));
    $cases['line.problem.unknown-node'] = static fn (): array => ApiEnvelope::fromOutcome(fl_ln_api()[0]->addProblem(FL_LN_FILE, FL_LN_NODE, null, ['message' => 'x', 'target' => 'figma', 'node' => 'ghost'], 7));
    $cases['line.move.ok'] = static function () use ($lineChecked, $lineProblem): array {
        [$api, $line] = $lineChecked();

        return ApiEnvelope::fromOutcome($api->moveProblem(FL_LN_FILE, FL_LN_NODE, null, $lineProblem($line, 'fidelity.box.off'), ['target' => 'preset'], 7));
    };
    $cases['line.move.not-found'] = static fn (): array => ApiEnvelope::fromOutcome($lineChecked()[0]->moveProblem(FL_LN_FILE, FL_LN_NODE, null, 999, ['target' => 'preset'], 7));
    $cases['line.close.dismissed'] = static function () use ($lineChecked, $lineProblem): array {
        [$api, $line] = $lineChecked();

        return ApiEnvelope::fromOutcome($api->closeProblem(FL_LN_FILE, FL_LN_NODE, null, $lineProblem($line, 'range.overflow'), ['status' => 'dismissed'], 7));
    };
    $cases['line.close.invalid'] = static fn (): array => ApiEnvelope::fromOutcome($lineChecked()[0]->closeProblem(FL_LN_FILE, FL_LN_NODE, null, 1, ['status' => 'open'], 7));
    $cases['line.deliver.report'] = static fn (): array => ApiEnvelope::fromOutcome($lineChecked()[0]->deliver(FL_LN_FILE, FL_LN_NODE, null, ['channel' => 'report'], 7));
    $cases['line.deliver.unknown-channel'] = static fn (): array => ApiEnvelope::fromOutcome(fl_ln_api()[0]->deliver(FL_LN_FILE, FL_LN_NODE, null, ['channel' => 'figma'], 7));
    $cases['line.deliver.figma'] = static function (): array {
        [$api] = fl_lf_api(new FlLfComments());

        return ApiEnvelope::fromOutcome($api->deliver(FL_LN_FILE, FL_LN_NODE, null, ['channel' => 'figma'], 7));
    };
    $cases['line.deliver.figma-refused'] = static function (): array {
        [$api] = fl_lf_api(new FlLfComments([], new FigmaRefusal('Figma refused the file ' . FL_LN_FILE . ' (403: Invalid scope): FIGMA_TOKEN needs the scope file_comments:write and an account that can open the file.', 403, 'file_comments:write')));

        return ApiEnvelope::fromOutcome($api->deliver(FL_LN_FILE, FL_LN_NODE, null, ['channel' => 'figma'], 7));
    };
    $cases['line.sync.comments'] = static function (): array {
        $figma = new FlLfComments();
        [$api] = fl_lf_api($figma);
        $api->deliver(FL_LN_FILE, FL_LN_NODE, null, ['channel' => 'figma'], 7);
        $figma->listed = [['id' => 'c1', 'parent_id' => '', 'resolved_at' => '2026-10-23T09:12:44Z', 'message' => 'CMS review…']];

        return ApiEnvelope::fromOutcome($api->sync(FL_LN_FILE, static fn () => new FlLfCommentingSource(fl_ln_sync_source(), $figma), 7));
    };
    $cases['line.sync.ok'] = static fn (): array => ApiEnvelope::fromOutcome(fl_ln_api()[0]->sync(FL_LN_FILE, static fn () => fl_ln_sync_source(), 7));
    $cases['line.sync.no-token'] = static fn (): array => ApiEnvelope::fromOutcome(fl_ln_api()[0]->sync(FL_LN_FILE, static fn () => throw new RuntimeException('FIGMA_TOKEN is not set: add a Figma personal access token (File content: Read) to the site .env.'), 7));
    $cases['line.sync.refused'] = static fn (): array => ApiEnvelope::fromOutcome(fl_ln_api()[0]->sync(FL_LN_FILE, static fn () => new FlFgSource([], [], 'OtherFile9'), 7));
    $cases['line.sync.unknown-file'] = static fn (): array => ApiEnvelope::fromOutcome(fl_ln_api()[0]->sync('OtherFile9', static fn () => fl_ln_sync_source(), 7));
    $cases['line.unavailable'] = static fn (): array => ApiEnvelope::fromOutcome(fl_ln_api(null, null, false)[0]->verdict(FL_LN_FILE, FL_LN_NODE, null, ['buildHash' => fl_ln_build_hash(), 'verdict' => 'review'], 7));

    // The access gates.
    $cases['gate.forbidden'] = static fn (): array => ApiEnvelope::gate('presets', false, false, true);
    $cases['gate.method'] = static fn (): array => ApiEnvelope::gate('review', false, true, true);
    $cases['gate.read-only'] = static fn (): array => ApiEnvelope::gate('delete', true, true, false);
    $cases['gate.line-method'] = static fn (): array => ApiEnvelope::gate('line-verdict', false, true, false);
    $cases['gate.brand-method'] = static fn (): array => BrandController::gate('save', false, true);

    // The Brand page's «Figma» tab (GET and POST api/brand/figma): a Brand loaded once from a small export, a newer
    // export of it on disk.
    $figma = static function (): BrandHarness {
        $h = new BrandHarness();
        $section = celo4ever\fieldslibrary\brand\FoundationsExport::read(fl_fs_export())['section'];
        $h->config['fieldsLibrary']['brand'] = celo4ever\fieldslibrary\brand\BrandModel::toConfig(celo4ever\fieldslibrary\brand\FoundationsMerge::firstLoad(celo4ever\fieldslibrary\brand\BrandModel::defaults(), $section));
        file_put_contents($h->exportPath, json_encode(fl_fs_export('#112233'), JSON_THROW_ON_ERROR));

        return $h;
    };
    $cases['brand.figma.view'] = static function () use ($figma): array {
        $h = $figma();
        $answer = ApiEnvelope::fromOutcome(Outcome::success($h->brand->figmaView()));
        $h->cleanup();

        return $answer;
    };
    $cases['brand.figma.export-changed'] = static function () use ($figma): array {
        $h = $figma();
        $view = $h->brand->figmaView();
        $answer = ApiEnvelope::fromOutcome($h->brand->applyFigma(['choices' => [], 'expectedVersion' => $view['version'], 'exportStamp' => 'old']));
        $h->cleanup();

        return $answer;
    };
    $cases['gate.brand-figma-method'] = static fn (): array => BrandController::gate('apply-figma', false, true);

    // The Motion tab's mock texts (GET api/brand/motion-sample): a header of two links, padded from the fallbacks.
    $cases['brand.motion-sample'] = static fn (): array => ApiEnvelope::fromOutcome(Outcome::success(celo4ever\fieldslibrary\brand\MotionSample::build('Vela', 'vela.example', ['Projects', 'Studio'], 'Move unhurried')));

    // Brand (GET and POST api/brand).
    $cases['brand.get'] = static fn (): array => ApiEnvelope::fromOutcome(Outcome::success(BrandHarness::site()->brand->data()));
    $cases['brand.read-only'] = static function (): array {
        $h = BrandHarness::site();
        $h->canEdit = false;

        return ApiEnvelope::fromOutcome($h->brand->save(fl_pin_brand_body($h)));
    };
    $cases['brand.file'] = static fn (): array => ApiEnvelope::fromOutcome(Outcome::success(BrandHarness::site()->brand->file('Craft Base', '2026-10-23T10:00:00Z')));
    $cases['brand.load.dry-run'] = static function (): array {
        $h = BrandHarness::site();
        $file = $h->brand->file('Craft Base', '2026-10-23T10:00:00Z');
        $file['brand']['colors']['primary-500']['hex'] = '#3d4a1c';

        return ApiEnvelope::fromOutcome($h->brand->loadFile(['file' => $file, 'dryRun' => true]));
    };
    $cases['brand.load.not-a-file'] = static fn (): array => ApiEnvelope::fromOutcome(BrandHarness::site()->brand->loadFile(['file' => ['schema' => 'figma-foundations@1']]));
    $cases['brand.not-object'] = static fn (): array => ApiEnvelope::fromOutcome(BrandHarness::site()->brand->save('nope'));
    $cases['brand.conflict'] = static function (): array {
        $h = BrandHarness::site();

        return ApiEnvelope::fromOutcome($h->brand->save(['expectedVersion' => str_repeat('0', 40)] + fl_pin_brand_body($h)));
    };
    $cases['brand.invalid'] = static function (): array {
        $h = BrandHarness::site();

        return ApiEnvelope::fromOutcome($h->brand->save(fl_pin_brand_body($h, static function (array $brand): array {
            $brand = BrandEdits::set($brand, 'colors', 'primary-500', ['hex' => 'blue']);

            return BrandEdits::group($brand, 'sea', ' ', '#123456');
        })));
    };
    $cases['brand.saved'] = static function (): array {
        $h = BrandHarness::site();
        $result = ApiEnvelope::fromOutcome($h->brand->save(fl_pin_brand_body($h, static fn (array $brand): array => BrandEdits::group($brand, 'sea-green', 'Sea Green', '#2e8b57'))));
        $h->cleanup();

        return $result;
    };
    $cases['brand.color-in-use'] = static function (): array {
        $h = BrandHarness::site();
        $h->brand->save(fl_pin_brand_body($h, static fn (array $brand): array => BrandEdits::group($brand, 'sea-green', 'Sea Green', '#2e8b57')));
        $h->tokenUsers['sea-green-300'] = ['hero/split'];
        $result = ApiEnvelope::fromOutcome($h->brand->save(fl_pin_brand_body($h, static fn (array $brand): array => BrandEdits::withoutGroup($brand, 'sea-green'))));
        $h->cleanup();

        return $result;
    };

    return $cases;
}

// Pre:  $result is [status, body]
// Post: returns the golden text of $result: the status, a newline, the encoded body and a newline
function fl_pin_text(array $result): string
{
    return $result['status'] . "\n" . ApiEnvelope::encode($result['body']) . "\n";
}

it('answers every API case byte for byte as pinned', function (string $case) {
    $text = fl_pin_text(fl_pin_cases()[$case]());
    $file = FL_PIN_DIR . "/{$case}.txt";
    if (getenv('FL_UPDATE_GOLDENS') === '1') {
        if (!is_dir(FL_PIN_DIR)) {
            mkdir(FL_PIN_DIR, 0777, true);
        }
        file_put_contents($file, $text);
    }

    expect(is_file($file))->toBeTrue("tests/golden/api/{$case}.txt is missing: run with FL_UPDATE_GOLDENS=1")
        ->and($text)->toBe((string) file_get_contents($file));
})->with(array_keys(fl_pin_cases()));

it('keeps no golden for a case that is gone', function () {
    $files = array_map(static fn (string $path): string => basename($path, '.txt'), glob(FL_PIN_DIR . '/*.txt') ?: []);

    expect(array_values(array_diff($files, array_keys(fl_pin_cases()))))->toBe([]);
});
