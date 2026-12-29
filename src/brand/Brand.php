<?php

namespace celo4ever\fieldslibrary\brand;

use Craft;
use craft\base\Component;
use craft\db\Query;
use craft\db\Table;
use craft\events\ConfigEvent;
use craft\helpers\StringHelper;
use craft\services\ProjectConfig;
use celo4ever\fieldslibrary\BaseFields;
use celo4ever\fieldslibrary\controls\RegistryBuilder;
use celo4ever\fieldslibrary\controls\TokenSets;
use celo4ever\fieldslibrary\presets\ApiEnvelope;
use celo4ever\fieldslibrary\presets\ConfigStore;
use celo4ever\fieldslibrary\presets\CraftConfigStore;
use celo4ever\fieldslibrary\presets\Outcome;
use celo4ever\fieldslibrary\presets\PresetManager;
use celo4ever\fieldslibrary\presets\PresetVersion;
use celo4ever\fieldslibrary\presets\ValidationOutcome;
use yii\db\Expression;
use celo4ever\fieldslibrary\licence\DesignAccess;

/**
 * Brand v2 (docs/specs/P4-BRAND.md, P4-CONTRACTS §8, docs/internal/records/P6-PURGE.md §1). Project Config is the source of truth:
 * the whole Brand, extra colours included, is one map at CONFIG_PATH (BrandModel::toConfig()). Reads build a Brand
 * model (BrandModel; its defaults when nothing is stored); writes validate it (BrandValidator), are refused while
 * allowAdminChanges is false, write Project Config and export the CSS. The Project Config handlers
 * (registerConfigHandlers()) export the CSS on every change, including those project-config/apply brings in. The
 * CSS, the font tags, the editor vars and the registry's extra colour slugs all come from the same model.
 *
 * Registered as the plugin component Brand::SERVICE_ID; Brand::service() also works before that.
 *
 * @internal
 */
class Brand extends Component
{
    /** @var array{0: mixed, 1: array}|null the stored map current() last read, and the model it built */
    private ?array $built = null;

    private bool $writing = false;

    public const SERVICE_ID = 'brand';

    public const CONFIG_PATH = 'fieldsLibrary.brand';

    public const CSS_FILE = '@root/src/css/_fl-brand.css';

    public const W_COLOR_IN_USE = 'extra_color_in_use';

    public const W_CSS_NOT_WRITTEN = 'css_not_written';

    // A loaded Brand drops tokens stored presets use (a named colour, a text style, a style's value at a breakpoint).
    public const W_TOKENS_IN_USE = 'tokens_in_use';

    // The token sets of the Brand's colours.
    private const COLOR_SETS = ['textColors', 'bgColors', 'namedColors'];

    // The CSS variable prefixes that name a token of each set inside an exact value or an extra token.
    private const SET_VARS = [
        'textColors' => ['--fl-'],
        'bgColors' => ['--fl-'],
        'namedColors' => ['--fl-c-'],
        'text' => ['--fl-text-'],
        'leading' => ['--fl-leading-'],
        'tracking' => ['--fl-tracking-'],
        'spacing' => ['--fl-spacing-'],
        'radius' => ['--fl-radius-'],
    ];

    public const W_MARK_IN_USE = 'text_mark_in_use';

    private static ?self $instance = null;

    private ?ConfigStore $config = null;

    private ?\Closure $canEdit = null;

    private ?BrandAssets $assets = null;

    private ?\Closure $uidFactory = null;

    private ?\Closure $tokenUsers = null;

    private ?\Closure $markUsers = null;

    private ?\Closure $mayLink = null;

    private ?string $cssPath = null;

    private ?string $exportPath = null;

    // Pre:  none
    // Post: returns the registered component when the plugin has one, else a process-wide instance (or the
    //       one swap() set)
    public static function service(): self
    {
        if (self::$instance !== null) {
            return self::$instance;
        }
        $plugin = self::craftReady() ? BaseFields::getInstance() : null;
        if ($plugin !== null && $plugin->has(self::SERVICE_ID)) {
            return $plugin->service(self::SERVICE_ID, self::class);
        }

        return self::$instance = new self();
    }

    // Pre:  none
    // Post: service() returns $instance until the next swap(); null restores the lookup
    public static function swap(?self $instance): void
    {
        self::$instance = $instance;
    }

    // Pre:  $tokenUsers maps a list of registry tokens and the sets they belong to (null: the colour sets) to the
    //       labels of the presets using any of them;
    //       $cssPath is the file exportCss() writes by default; $markUsers maps a mark's class to how many elements'
    //       content holds it; $exportPath is the Figma export figmaView() reads (default FoundationsExport::PATH)
    // Post: the service uses these collaborators instead of the Craft-backed ones
    public function useCollaborators(
        ConfigStore $config,
        \Closure $canEdit,
        BrandAssets $assets,
        ?\Closure $uidFactory = null,
        ?\Closure $tokenUsers = null,
        ?string $cssPath = null,
        ?\Closure $markUsers = null,
        ?\Closure $mayLink = null,
        ?string $exportPath = null,
    ): void {
        $this->config = $config;
        $this->canEdit = $canEdit;
        $this->assets = $assets;
        $this->uidFactory = $uidFactory;
        $this->tokenUsers = $tokenUsers;
        $this->cssPath = $cssPath;
        $this->markUsers = $markUsers;
        $this->mayLink = $mayLink;
        $this->exportPath = $exportPath;
    }

    // Pre:  none
    // Post: returns whether whoever acts may set a link font's stylesheet URL: an admin, or a console command (the
    //       operator's), or code with no Craft application (the DB-free tests). The page loads that stylesheet into every CP and site document, an admin's included
    //       (SECURITY-REVIEW-2026-11.md F23)
    public function mayLink(): bool
    {
        if ($this->mayLink !== null) {
            return (bool) ($this->mayLink)();
        }

        return !self::craftReady() || Craft::$app->getRequest()->getIsConsoleRequest() || (bool) Craft::$app->getUser()->getIsAdmin();
    }

    // Pre:  none
    // Post: returns whether Brand can be written here (DesignAccess::allowed(): admin changes, no licence lock)
    public function canEdit(): bool
    {
        if ($this->canEdit !== null) {
            return (bool) ($this->canEdit)();
        }

        return DesignAccess::allowed();
    }

    // Pre:  none
    // Post: returns the stored Brand model: BrandModel::fromConfig() of the map at CONFIG_PATH, or
    //       BrandModel::defaults() when nothing is stored there; built once per stored map, since a page asks for it
    //       several times and building it parses every motion's keyframes
    public function current(): array
    {
        $stored = $this->config()->get(self::CONFIG_PATH);
        if ($this->built !== null && $this->built[0] === $stored) {
            return $this->built[1];
        }
        $model = is_array($stored) ? BrandModel::fromConfig($stored) : BrandModel::defaults();
        $this->built = [$stored, $model];

        return $model;
    }

    // Pre:  $model is a Brand model
    // Post: returns its version: the sha1 of its JSON, so any stored change gives a new version
    public static function version(array $model): string
    {
        return sha1(json_encode($model, ApiEnvelope::JSON_FLAGS | JSON_THROW_ON_ERROR));
    }

    // Pre:  none
    // Post: returns the GET api/brand data of $model (default: current()): {brand, version, canEdit, mayLink, assets, marks,
    //       provenance}, assets mapping each font file uid the model holds to its info (an object, {} when none), marks
    //       the specimens of the marks its source declares (BrandMarks::specimens()), provenance where each token its
    //       Figma file holds stands (FoundationsMerge::provenance(), an object), the page's badges
    public function data(?array $model = null): array
    {
        $model ??= $this->current();
        $assets = [];
        foreach ($model['fonts'] as $font) {
            $uid = $font['assetUid'];
            if ($uid !== null && !isset($assets[$uid]) && ($info = $this->assets()->info($uid)) !== null) {
                $assets[$uid] = $info;
            }
        }

        $declared = array_flip(array_column($model['source']['foundations']['marks'] ?? [], 'slug'));

        return ['brand' => $model, 'version' => self::version($model), 'canEdit' => $this->canEdit(), 'mayLink' => $this->mayLink(), 'assets' => (object) $assets, 'marks' => (object) array_intersect_key(BrandMarks::specimens($model), $declared), 'provenance' => (object) FoundationsMerge::provenance($model)];
    }

    // Pre:  $body is the decoded POST api/brand body: {brand, expectedVersion}
    // Post: refuses with 'read_only' when Brand cannot be written; 'invalid_type' for a body that is not an
    //       object or lacks a non-empty expectedVersion; 'version_conflict' with data() when expectedVersion is not the
    //       stored version; the validation errors (paths 'brand.…') for a brand that does not validate. Otherwise
    //       writes the model to CONFIG_PATH (one write, none when nothing changed), exports the CSS once and returns
    //       data() of the stored model, with warnings for removed colours presets still use, other tokens presets use
    //       that it drops (a named colour, a text style's value at a breakpoint), removed marks content still uses,
    //       missing font files and a CSS file that could not be written; nothing is written on any refusal
    public function save(mixed $body): Outcome
    {
        if (!$this->canEdit()) {
            return Outcome::failure([ValidationOutcome::error('', PresetManager::E_READ_ONLY, PresetManager::READ_ONLY_REASON)]);
        }
        if (!is_array($body)) {
            return Outcome::failure([ValidationOutcome::error('', PresetManager::E_INVALID_TYPE, 'The body must be an object with a brand.')]);
        }
        $expected = $body[PresetVersion::FIELD] ?? null;
        if (!is_string($expected) || $expected === '') {
            return Outcome::failure([ValidationOutcome::error('', PresetManager::E_INVALID_TYPE, 'The body must be an object with brand and expectedVersion.')]);
        }
        $current = $this->current();
        if ($expected !== self::version($current)) {
            return Outcome::failure([ValidationOutcome::error(PresetVersion::FIELD, PresetVersion::E_CONFLICT, 'Brand was changed elsewhere since this page loaded it.')], [], $this->data($current));
        }

        $result = (new BrandValidator($current, $this->assets(), $this->uidFactory ?? static fn (): string => StringHelper::UUID(), $this->mayLink()))->validate($body['brand'] ?? null);
        if ($result['model'] === null) {
            return Outcome::failure($result['errors'], $result['warnings']);
        }
        $warnings = [...$result['warnings'], ...$this->removalWarnings($current, $result['model']), ...$this->markWarnings($current, $result['model']), ...$this->tokenWarnings($current, $result['model'])];

        $this->write($result['model']);
        $stored = $this->current();
        try {
            $this->exportCss($stored);
        } catch (\Throwable $e) {
            if (self::craftReady()) {
                Craft::error('Brand CSS export failed: ' . $e->getMessage(), __METHOD__);
            }
            $warnings[] = ValidationOutcome::error('', self::W_CSS_NOT_WRITTEN, 'Saved, but the brand CSS file could not be written: ' . $e->getMessage());
        }

        return Outcome::success($this->data($stored), $warnings);
    }

    // Pre:  $site is the site's name; $savedAt an ISO 8601 time
    // Post: returns the stored Brand as a Brand file (BrandFile::of())
    public function file(string $site, string $savedAt): array
    {
        return BrandFile::of($this->current(), $savedAt, $site);
    }

    // Pre:  $body is {file: a Brand file, dryRun?: bool, expectedVersion} (expectedVersion optional on dryRun or console)
    // Post: refuses as save() does ('read_only', 'invalid_type', 'version_conflict') and with the file's refusals
    //       (BrandFile::read()) or the validation errors of the Brand it holds (paths 'brand.…'; the Figma file it was
    //       loaded from at 'brand.source', FigmaFoundations::check()), writing nothing, on a dry run too; otherwise
    //       answers {changes (BrandFile::changes(), [] when the file holds the stored Brand), dryRun, …data()}: with
    //       dryRun data() of the stored Brand and nothing written, else the file's Brand written to CONFIG_PATH (its
    //       source included; none when nothing changes) with the CSS exported once and data() of it. Its warnings are
    //       the validation's, the removed colour groups presets use (W_COLOR_IN_USE), the other tokens presets use
    //       that the file's Brand lacks (W_TOKENS_IN_USE: those presets stop validating until a Brand with them is
    //       loaded) and a CSS file that could not be written
    public function loadFile(mixed $body): Outcome
    {
        if (!$this->canEdit()) {
            return Outcome::failure([ValidationOutcome::error('', PresetManager::E_READ_ONLY, PresetManager::READ_ONLY_REASON)]);
        }
        if (!is_array($body)) {
            return Outcome::failure([ValidationOutcome::error('', PresetManager::E_INVALID_TYPE, 'The body must be an object with a file.')]);
        }
        $current = $this->current();
        $expected = $body[PresetVersion::FIELD] ?? null;
        if (is_string($expected) && $expected !== '' && $expected !== self::version($current)) {
            return Outcome::failure([ValidationOutcome::error(PresetVersion::FIELD, PresetVersion::E_CONFLICT, 'Brand was changed elsewhere since this page loaded it.')], [], $this->data($current));
        }
        $read = BrandFile::read($body['file'] ?? null);
        if ($read['model'] === null) {
            return Outcome::failure($read['errors']);
        }
        $dryRun = ($body['dryRun'] ?? false) === true;
        $isConsole = self::craftReady() && Craft::$app->getRequest()->getIsConsoleRequest();
        if (!$dryRun && !$isConsole && (!is_string($expected) || $expected === '')) {
            return Outcome::failure([ValidationOutcome::error('', PresetManager::E_INVALID_TYPE, 'The body must be an object with file and expectedVersion.')]);
        }
        $file = $read['model'];
        // A Brand file comes from outside: the Figma file it was loaded from must be what an export gives, since the
        // importer reads its names and values as they are.
        $baseline = FoundationsMerge::baseline($file);
        $figmaErrors = $baseline === null ? [] : FigmaFoundations::check($baseline);
        if ($figmaErrors !== []) {
            return Outcome::failure(array_map(static fn (string $message): array => ValidationOutcome::error('brand.source', PresetManager::E_INVALID, $message), $figmaErrors));
        }
        // The file's marks keep their uids and slugs, which its content's classes name (the validator checks a kept
        // slug), and its source as it is: the validator keeps what its basis stores.
        $basis = $current;
        $basis['marks'] = $file['marks'];
        $basis['source'] = $file['source'];
        $validator = new BrandValidator($basis, $this->assets(), $this->uidFactory ?? static fn (): string => StringHelper::UUID(), $this->mayLink());
        $result = $validator->validate($file);
        if ($result['model'] === null) {
            return Outcome::failure($result['errors'], $result['warnings']);
        }
        $next = $result['model'];
        $warnings = [...$result['warnings'], ...$this->removalWarnings($current, $next), ...$this->markWarnings($current, $next), ...$this->tokenWarnings($current, $next)];
        $changes = BrandFile::changes($current, $next);
        if ($dryRun || $changes === []) {
            return Outcome::success(['changes' => $changes, 'dryRun' => $dryRun] + $this->data($current), $warnings);
        }

        $this->write($next);
        $stored = $this->current();
        try {
            $this->exportCss($stored);
        } catch (\Throwable $e) {
            if (self::craftReady()) {
                Craft::error('Brand CSS export failed: ' . $e->getMessage(), __METHOD__);
            }
            $warnings[] = ValidationOutcome::error('', self::W_CSS_NOT_WRITTEN, 'Loaded, but the brand CSS file could not be written: ' . $e->getMessage());
        }

        return Outcome::success(['changes' => $changes, 'dryRun' => false] + $this->data($stored), $warnings);
    }

    // Pre:  $model is a Brand model (default: current())
    // Post: returns its CSS (BrandCss::build()), uploaded fonts resolved through the asset lookups
    public function css(?array $model = null): string
    {
        return BrandCss::build($model ?? $this->current(), fn (string $uid): ?array => $this->assets()->info($uid));
    }

    // Pre:  none
    // Post: returns '--fl-*' => value of every :root declaration of the current CSS (the editor's brand.vars)
    public function vars(): array
    {
        return BrandCss::vars($this->current());
    }

    // Pre:  none
    // Post: returns the current fonts, BrandFonts::list() (the editor's brand.fonts)
    public function fonts(): array
    {
        return BrandFonts::list($this->current());
    }

    // Pre:  none
    // Post: returns the current font tags HTML, BrandFonts::tags()
    public function fontTags(): string
    {
        return BrandFonts::tags($this->current());
    }

    // Pre:  $section is a FigmaFoundations section (fromExport()); $choices maps a row key to a choice
    //       (FoundationsMerge::apply()); $meta is {fingerprint, loadedAt}
    // Post: loads the section into the stored Brand (FoundationsMerge): returns ['status', 'rows', 'unfilled', 'notes',
    //       'errors', 'warnings', 'model'] (notes: what the file holds that the Brand cannot, FoundationsMerge::figmaTokens()): 'read_only' when Brand cannot be written; 'refused' with the errors when the merge
    //       refuses the choices, a removal names a token a preset or content still uses, or the Brand it makes does not
    //       validate; on a dry run 'planned' with nothing written; 'unchanged' when the Brand is the same; else 'saved'
    //       after one Project Config write and a CSS export. rows are every row of the load, unfilled the library
    //       names the file does not fill (FoundationsMerge::unfilled())
    public function applyFoundations(array $section, array $choices, array $meta, bool $dryRun): array
    {
        $current = $this->current();
        $merge = FoundationsMerge::apply($current, $section, $choices, $meta);
        $answer = ['rows' => $merge['rows'], 'unfilled' => FoundationsMerge::unfilled($current, $section), 'notes' => FoundationsMerge::figmaTokens($current, $section)['notes'], 'errors' => $merge['errors'], 'warnings' => [], 'model' => $current];
        if (!$dryRun && !$this->canEdit()) {
            return ['status' => 'read_only'] + $answer;
        }
        if ($merge['errors'] !== []) {
            return ['status' => 'refused'] + $answer;
        }
        $errors = [];
        foreach ($merge['rows'] as $row) {
            if (($choices[$row['key']] ?? null) !== FoundationsMerge::REMOVE) {
                continue;
            }
            $users = match ($row['kind']) {
                'mark' => $this->markUsers()(TextMarks::className($row['slug'])) > 0 ? ['content'] : [],
                // A text style is used by its own slug and by its value at each breakpoint (<slug>--<bp>).
                'textStyle' => $this->tokenUsers()([$row['slug'], ...array_map(static fn (string $bp): string => "{$row['slug']}--{$bp}", BrandModel::BREAKPOINTS)], ['textStyles', 'text', 'leading', 'tracking']),
                'color' => $this->tokenUsers()([$row['slug']], self::COLOR_SETS),
                'spacing' => $this->tokenUsers()([$row['slug']], ['spacing']),
                // A preset's xl, 2xl or 3xl takes the fixed radius of its name back, so it still validates.
                'radius' => in_array($row['slug'], BrandNames::YIELDING_RADIUS, true) ? [] : $this->tokenUsers()([$row['slug']], ['radius']),
                default => [],
            };
            if ($users !== []) {
                $errors[] = "{$row['key']} is used by " . implode(', ', $users) . ': change them before removing it.';
            }
        }
        $validator = new BrandValidator($merge['model'], $this->assets(), $this->uidFactory ?? static fn (): string => StringHelper::UUID(), $this->mayLink());
        $result = $validator->validate($merge['model']);
        foreach ($result['errors'] as $error) {
            $errors[] = "{$error['path']}: {$error['message']}";
        }
        if ($errors !== [] || $result['model'] === null) {
            return ['status' => 'refused', 'errors' => $errors] + $answer;
        }
        $next = $result['model'];
        $answer = ['warnings' => $result['warnings'], 'model' => $next] + $answer;
        if ($dryRun) {
            return ['status' => 'planned'] + $answer;
        }
        // Loading the same file again changes only when it was loaded: nothing to write.
        $same = $current['source'] === null ? $next : array_replace_recursive($next, ['source' => ['loadedAt' => $current['source']['loadedAt']]]);
        if (BrandModel::toConfig($same) == BrandModel::toConfig($current)) {
            return ['status' => 'unchanged', 'model' => $current] + $answer;
        }
        $this->write($next);
        $stored = $this->current();
        try {
            $this->exportCss($stored);
        } catch (\Throwable $e) {
            if (self::craftReady()) {
                Craft::error('Brand CSS export failed: ' . $e->getMessage(), __METHOD__);
            }
            $answer['warnings'][] = ValidationOutcome::error('', self::W_CSS_NOT_WRITTEN, 'Loaded, but the brand CSS file could not be written: ' . $e->getMessage());
        }

        return ['status' => 'saved', 'model' => $stored] + $answer;
    }

    // Pre:  $model is a Brand model (default: current())
    // Post: returns the Brand page's «Figma» tab: {source: the Figma file the Brand was last loaded from ({fileKey,
    //       fileName, exportedAt, fingerprint, loadedAt}, null when never), export: the export on disk
    //       (FoundationsExport::state(): {state, file, fingerprint, stamp, lines, errors}, with sameFile: it is the
    //       source's file, and loaded: it is the file as last loaded, its section equal to the baseline and, when
    //       both have one, its fingerprint the one recorded), rows: the rows a load of it would write that are not
    //       the same, each with its choices (FoundationsMerge::choicesFor()), errors: what in the file refuses every
    //       load (FoundationsMerge::figmaTokens()), notes, unfilled: the library names it does not fill, version:
    //       the Brand's version, which a load posts back}
    public function figmaView(?array $model = null): array
    {
        $model ??= $this->current();
        $export = FoundationsExport::state($this->exportRaw());
        $source = $model['source'] === null ? null : array_intersect_key($model['source'], array_flip(['fileKey', 'fileName', 'exportedAt', 'fingerprint', 'loadedAt']));
        $section = $export['section'];
        $view = [
            'source' => $source,
            'export' => array_diff_key($export, ['section' => true]) + ['sameFile' => false, 'loaded' => false],
            'rows' => [],
            'errors' => [],
            'notes' => [],
            'unfilled' => [],
            'version' => self::version($model),
        ];
        if ($section === null) {
            return $view;
        }
        $baseline = FoundationsMerge::baseline($model);
        $recorded = $source['fingerprint'] ?? null;
        $view['export']['sameFile'] = $source !== null && $source['fileKey'] === $section['source']['fileKey'];
        $view['export']['loaded'] = $baseline !== null
            && FigmaFoundations::toConfig($section) == FigmaFoundations::toConfig($baseline)
            && ($recorded === null || $recorded === $export['fingerprint']);
        $tokens = FoundationsMerge::figmaTokens($model, $section);
        $view['rows'] = array_values(array_map(
            static fn (array $row): array => $row + ['choices' => FoundationsMerge::choicesFor($row)],
            array_filter(FoundationsMerge::rows($model, $section), static fn (array $row): bool => $row['status'] !== FoundationsMerge::SAME),
        ));
        $view['errors'] = $tokens['errors'];
        $view['notes'] = $tokens['notes'];
        $view['unfilled'] = FoundationsMerge::unfilled($model, $section);

        return $view;
    }

    // Pre:  $body is the decoded POST api/brand/figma body: {choices: row key => take|keep|remove (a row left out
    //       takes its default), expectedVersion, exportStamp}, the version and the export's stamp of the view the
    //       page showed
    // Post: loads the export on disk with those choices (applyFoundations()): refuses 'read_only' when Brand cannot
    //       be written; 'invalid_type' for a body that is not an object, choices that are no map of those choices,
    //       or a missing version or stamp; 'version_conflict' at expectedVersion when the Brand changed since, and
    //       FoundationsExport::E_CHANGED at exportStamp when the export changed or no longer reads, each with
    //       ['figma' => figmaView()] + data() of the Brand now; 'invalid' with the load's errors when it refuses
    //       (a «both» row unchosen, a removal of a token in use, a Brand that does not validate). Otherwise answers
    //       ['figma' => figmaView(), 'status' => saved|unchanged] + data() of the stored Brand, with the load's
    //       warnings; nothing is written on any refusal
    public function applyFigma(mixed $body): Outcome
    {
        if (!$this->canEdit()) {
            return Outcome::failure([ValidationOutcome::error('', PresetManager::E_READ_ONLY, PresetManager::READ_ONLY_REASON)]);
        }
        $choices = is_array($body) ? ($body['choices'] ?? null) : null;
        $choicesOk = is_array($choices) && ($choices === [] || !array_is_list($choices))
            && array_filter($choices, static fn (mixed $c, int|string $key): bool => !is_string($key) || !in_array($c, [FoundationsMerge::TAKE, FoundationsMerge::KEEP, FoundationsMerge::REMOVE], true), ARRAY_FILTER_USE_BOTH) === [];
        $expected = is_array($body) ? ($body[PresetVersion::FIELD] ?? null) : null;
        $stamp = is_array($body) ? ($body['exportStamp'] ?? null) : null;
        if (!$choicesOk || !is_string($expected) || $expected === '' || !is_string($stamp) || $stamp === '') {
            return Outcome::failure([ValidationOutcome::error('', PresetManager::E_INVALID_TYPE, 'The body must be an object with choices (row key => take, keep or remove), expectedVersion and exportStamp.')]);
        }
        $current = $this->current();
        $now = fn (): array => ['figma' => $this->figmaView($current)] + $this->data($current);
        if ($expected !== self::version($current)) {
            return Outcome::failure([ValidationOutcome::error(PresetVersion::FIELD, PresetVersion::E_CONFLICT, 'Brand was changed elsewhere since this page loaded it.')], [], $now());
        }
        $export = FoundationsExport::state($this->exportRaw());
        if ($export['state'] !== FoundationsExport::READY || $export['stamp'] !== $stamp) {
            return Outcome::failure([ValidationOutcome::error('exportStamp', FoundationsExport::E_CHANGED, 'The Figma export changed since this page read it: check its rows again, then load it.')], [], $now());
        }
        $loaded = $this->applyFoundations($export['section'], $choices, ['fingerprint' => $export['fingerprint'], 'loadedAt' => gmdate('Y-m-d\TH:i:s\Z')], false);
        if ($loaded['status'] !== 'saved' && $loaded['status'] !== 'unchanged') {
            return Outcome::failure(array_map(static fn (string $error): array => ValidationOutcome::error('choices', PresetManager::E_INVALID, $error), $loaded['errors']), $loaded['warnings']);
        }

        return Outcome::success(['figma' => $this->figmaView($loaded['model']), 'status' => $loaded['status']] + $this->data($loaded['model']), $loaded['warnings']);
    }

    // Pre:  none
    // Post: returns the text of the Figma export on disk (the useCollaborators() path, else FoundationsExport::PATH),
    //       null when there is none
    private function exportRaw(): ?string
    {
        $path = $this->exportPath ?? (string) Craft::getAlias(FoundationsExport::PATH);
        $raw = is_file($path) ? file_get_contents($path) : false;

        return $raw === false ? null : $raw;
    }

    // Pre:  none
    // Post: returns the file key of the Figma file the stored Brand was last loaded from, or null
    public function sourceFileKey(): ?string
    {
        $key = $this->current()['source']['fileKey'] ?? null;

        return is_string($key) && $key !== '' ? $key : null;
    }

    // Pre:  $path (default: the useCollaborators() path, else CSS_FILE) is writable
    // Post: atomically writes css() of $model (default: current()) to $path with 0644 permissions unless $dryRun or
    //       the file already holds those bytes; returns ['path', 'css', 'changed' => the file differed or was missing,
    //       'written']; throws \RuntimeException when the write fails
    public function exportCss(?array $model = null, ?string $path = null, bool $dryRun = false): array
    {
        $path ??= $this->cssPath ?? (string) Craft::getAlias(self::CSS_FILE);
        $css = $this->css($model);
        $changed = !is_file($path) || file_get_contents($path) !== $css;
        $written = false;
        if ($changed && !$dryRun) {
            $dir = dirname($path);
            $writable = is_file($path) ? is_writable($path) : is_dir($dir) && is_writable($dir);
            if (!$writable) {
                throw new \RuntimeException("Could not write {$path}.");
            }
            $tmp = @tempnam($dir, basename($path) . '.');
            if ($tmp === false) {
                throw new \RuntimeException("Could not write {$path}.");
            }
            $bytes = @file_put_contents($tmp, $css, LOCK_EX);
            if ($bytes === false || $bytes < strlen($css) || !@chmod($tmp, 0644) || !@rename($tmp, $path)) {
                @unlink($tmp);
                throw new \RuntimeException("Could not write {$path}.");
            }
            $written = true;
        }

        return ['path' => $path, 'css' => $css, 'changed' => $changed, 'written' => $written];
    }

    // Pre:  none
    // Post: an add, update or remove at CONFIG_PATH, or below it (a save here, project-config/apply, a
    //       migration), runs handleChanged()
    public function registerConfigHandlers(ProjectConfig $projectConfig): void
    {
        $handler = [$this, 'handleChanged'];
        $projectConfig
            ->onAdd(self::CONFIG_PATH, $handler)
            ->onUpdate(self::CONFIG_PATH, $handler)
            ->onRemove(self::CONFIG_PATH, $handler);
    }

    // Pre:  $event is a Project Config change of CONFIG_PATH; its newValue is the new map, or null when it was
    //       removed (Craft runs handlers before the working config holds newValue, so it is read from the event)
    // Post: the CSS file holds css() of BrandModel::fromConfig($event->newValue) (BrandModel::defaults()
    //       when removed), written only when its bytes change (skipped when write() is exporting); returns whether it
    //       does. Never throws: a failure is logged, so an unattended project-config/apply cannot fail on the CSS
    public function handleChanged(ConfigEvent $event): bool
    {
        if ($this->writing) {
            return true;
        }
        try {
            $model = is_array($event->newValue) ? BrandModel::fromConfig($event->newValue) : BrandModel::defaults();
            $this->exportCss($model);

            return true;
        } catch (\Throwable $e) {
            if (self::craftReady()) {
                Craft::error('Brand CSS export failed: ' . $e->getMessage(), __METHOD__);
            }

            return false;
        }
    }

    // Pre:  $next is a validated model
    // Post: CONFIG_PATH holds BrandModel::toConfig($next); an unchanged value triggers no handler; suppresses
    //       handleChanged()'s duplicate export so the caller exports once
    private function write(array $next): void
    {
        $this->writing = true;
        try {
            $this->config()->set(self::CONFIG_PATH, BrandModel::toConfig($next), 'Save Brand Identity');
        } finally {
            $this->writing = false;
        }
    }

    // Pre:  $current is the stored model; $next the validated model to store
    // Post: returns one W_COLOR_IN_USE warning per removed colour group one of whose colours (its registry tokens,
    //       TokenSets::fromBrand()) a stored preset still uses
    private function removalWarnings(array $current, array $next): array
    {
        $kept = array_column($next['colorGroups'], 'slug');
        $warnings = [];
        foreach ($current['colorGroups'] as $group) {
            if (in_array($group['slug'], $kept, true)) {
                continue;
            }
            $tokens = array_column(array_values(array_filter($current['colors'], static fn (array $c): bool => $c['group'] === $group['slug'])), 'slug');
            $users = $tokens === [] ? [] : $this->tokenUsers()($tokens, self::COLOR_SETS);
            if ($users !== []) {
                $warnings[] = ValidationOutcome::error('brand.colorGroups', self::W_COLOR_IN_USE, sprintf(
                    '“%s” is removed but %d preset(s) still use one of its shades, %s to %s (%s); they stop validating until they are changed.',
                    $group['name'],
                    count($users),
                    $tokens[0],
                    $tokens[count($tokens) - 1],
                    implode(', ', $users),
                ));
            }
        }

        return $warnings;
    }

    // Pre:  $current is the stored model; $next the validated model to store
    // Post: returns one W_MARK_IN_USE warning per removed mark of the Brand's own whose class an element's content
    //       still holds: those words keep the class and lose its look
    private function markWarnings(array $current, array $next): array
    {
        $kept = array_column($next['marks'], 'slug');
        $warnings = [];
        foreach ($current['marks'] as $mark) {
            $class = TextMarks::className($mark['slug']);
            if (!in_array($mark['slug'], $kept, true) && ($users = $this->markUsers()($class)) > 0) {
                $warnings[] = ValidationOutcome::error('brand.marks', self::W_MARK_IN_USE, sprintf(
                    '“%s” is removed but the content of %d element(s) still marks words with it (%s): they keep its class and lose its look until they are changed.',
                    $mark['name'],
                    $users,
                    $class,
                ));
            }
        }

        return $warnings;
    }

    // Pre:  $current is the stored model; $next the one to store
    // Post: returns one W_TOKENS_IN_USE warning when stored presets use registry tokens of $current that $next lacks,
    //       set by set (TokenSets::fromBrand(), the colours of a removed group aside: removalWarnings() names those): they stop
    //       validating until a Brand with them is loaded, as an import of another design system does
    private function tokenWarnings(array $current, array $next): array
    {
        $removedGroups = array_diff(array_column($current['colorGroups'], 'slug'), array_column($next['colorGroups'], 'slug'));
        $grouped = array_column(array_filter($current['colors'], static fn (array $c): bool => in_array($c['group'], $removedGroups, true)), 'slug');
        $kept = TokenSets::fromBrand($next);
        // Per set: a size and a line height share the name <style>--<bp>, so one still set keeps no other alive.
        $dropped = [];
        $users = [];
        foreach (TokenSets::fromBrand($current) as $set => $tokens) {
            $gone = array_values(array_diff($tokens, $kept[$set] ?? [], $grouped, $set === 'radius' ? BrandNames::YIELDING_RADIUS : []));
            if ($gone !== []) {
                $dropped = [...$dropped, ...$gone];
                $users = [...$users, ...$this->tokenUsers()($gone, [$set])];
            }
        }
        $dropped = array_values(array_unique($dropped));
        $users = array_values(array_unique($users));
        if ($users === []) {
            return [];
        }

        return [ValidationOutcome::error('brand', self::W_TOKENS_IN_USE, sprintf(
            '%d preset(s) use tokens this Brand does not have (%s; %s): they stop validating until a Brand with them is loaded.',
            count($users),
            implode(', ', array_slice($dropped, 0, 8)) . (count($dropped) > 8 ? '…' : ''),
            implode(', ', $users),
        ))];
    }

    // Pre:  none
    // Post: returns true when a Craft application is running (false in the DB-free tests)
    private static function craftReady(): bool
    {
        return class_exists(Craft::class) && Craft::$app !== null;
    }

    // Pre:  none
    // Post: returns the config store (Craft's project config unless useCollaborators() set one)
    private function config(): ConfigStore
    {
        return $this->config ??= new CraftConfigStore();
    }

    // Pre:  none
    // Post: returns the asset lookups (Craft's assets unless useCollaborators() set them)
    private function assets(): BrandAssets
    {
        return $this->assets ??= new CraftBrandAssets();
    }

    // Pre:  none
    // Post: returns the token-usage lookup ($tokens, ?$sets): by default every stored v2 preset that usesTokens(),
    //       labelled '<component>/<handle>'
    private function tokenUsers(): \Closure
    {
        return $this->tokenUsers ??= static function (array $tokens, ?array $sets = null): array {
            $users = [];
            foreach (BaseFields::presetsService()->getAll() as $preset) {
                if (self::usesTokens($preset->settings, $tokens, $sets)) {
                    $users[] = "{$preset->component}/{$preset->handle}";
                }
            }

            return $users;
        };
    }

    // Pre:  $settings are a preset's settings; $tokens are registry tokens of the token sets $sets names (TokenSets),
    //       or of the colour sets when $sets is null
    // Post: returns true when one of its nodes' style values in a group that takes one of those sets (the registry's
    //       `@tokens` entries) is one of $tokens, or when a value or an extra token names
    //       one's CSS variable (SET_VARS: a gradient's stop, a shadow's or a stroke's colour, an exact size). The same
    //       token in two sets (a size and a line height `h1--lg`, a spacing and a radius `lg`) counts in its own only
    public static function usesTokens(array $settings, array $tokens, ?array $sets = null): bool
    {
        $sets ??= self::COLOR_SETS;
        if (array_intersect_key(self::styleValues($settings, self::groupsTaking($sets)), array_flip($tokens)) !== []) {
            return true;
        }
        $vars = [];
        foreach ($sets as $set) {
            foreach (self::SET_VARS[$set] ?? [] as $prefix) {
                foreach ($tokens as $token) {
                    $vars["{$prefix}{$token}"] = true;
                }
            }
        }
        preg_match_all('/(--fl-[a-z0-9-]+)/', implode(' ', [...array_keys(self::styleValues($settings)), ...self::extraValues($settings)]), $m);

        return array_intersect_key(array_flip($m[1]), $vars) !== [];
    }

    // Pre:  $sets are TokenSets names
    // Post: returns the names of the registry groups one of whose values takes one of $sets (`@tokens`), read once
    private static function groupsTaking(array $sets): array
    {
        static $bySet = null;
        if ($bySet === null) {
            $bySet = [];
            foreach (RegistryBuilder::loadSources(dirname(__DIR__) . '/controls')['groups'] as $name => $def) {
                foreach (is_array($def['values'] ?? null) ? $def['values'] : [] as $entry) {
                    if (is_array($entry) && is_string($entry['@tokens'] ?? null)) {
                        $bySet[$entry['@tokens']][$name] = true;
                    }
                }
            }
        }
        $groups = [];
        foreach ($sets as $set) {
            $groups += $bySet[$set] ?? [];
        }

        return array_keys($groups);
    }

    // Pre:  $settings are a preset's settings
    // Post: returns every extra token of its nodes, as text
    private static function extraValues(array $settings): array
    {
        $extra = [];
        foreach ($settings['nodes'] ?? [] as $node) {
            $value = $node['extra'] ?? null;
            foreach (is_array($value) ? $value : [$value] as $one) {
                if (is_string($one)) {
                    $extra[] = $one;
                }
            }
        }

        return $extra;
    }

    // Pre:  none
    // Post: returns the mark-usage lookup: by default how many live elements (no draft, revision or trashed one) hold
    //       the class in their content, the class matched whole, so fl-mark-accent is not fl-mark-accent-gradient
    private function markUsers(): \Closure
    {
        return $this->markUsers ??= static function (string $class): int {
            $rows = (new Query())->select(['es.elementId', 'es.content'])->from(['es' => Table::ELEMENTS_SITES])
                ->innerJoin(['e' => Table::ELEMENTS], '[[e.id]] = [[es.elementId]]')
                ->where(['e.draftId' => null, 'e.revisionId' => null, 'e.dateDeleted' => null])
                ->andWhere(['like', new Expression(Craft::$app->getDb()->getIsPgsql() ? '[[es.content]]::text' : '[[es.content]]'), $class])
                ->all();
            $pattern = '/' . preg_quote($class, '/') . '(?![a-z0-9-])/';

            return count(array_unique(array_column(array_filter($rows, static fn (array $row): bool => preg_match($pattern, (string) $row['content']) === 1), 'elementId')));
        };
    }

    // Pre:  $settings are a preset's settings; $groups names style groups, or is null for every group
    // Post: returns value => true for every string value of its nodes' style groups ($groups only), a breakpoint or
    //       state map's included: the values a token can be (never a node id, a key or a label)
    public static function styleValues(array $settings, ?array $groups = null): array
    {
        $only = $groups === null ? null : array_flip($groups);
        $values = [];
        foreach ($settings['nodes'] ?? [] as $node) {
            foreach (is_array($node['style'] ?? null) ? $node['style'] : [] as $group => $value) {
                if ($only !== null && !isset($only[$group])) {
                    continue;
                }
                foreach (is_array($value) ? $value : [$value] as $one) {
                    if (is_string($one) && $one !== '') {
                        $values[$one] = true;
                    }
                }
            }
        }

        return $values;
    }
}
