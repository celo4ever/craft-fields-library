<?php

namespace celo4ever\fieldslibrary\line;

use craft\helpers\UrlHelper;
use GuzzleHttp\Exception\TransferException;
use celo4ever\fieldslibrary\BaseFields;
use celo4ever\fieldslibrary\brand\Brand;
use celo4ever\fieldslibrary\brand\FoundationsMerge;
use celo4ever\fieldslibrary\controllers\PresetsCpController;
use celo4ever\fieldslibrary\controllers\PreviewController;
use celo4ever\fieldslibrary\figma\build\ImportCatalog;
use celo4ever\fieldslibrary\figma\build\PackageBuilder;
use celo4ever\fieldslibrary\figma\extract\FigmaComments;
use celo4ever\fieldslibrary\figma\extract\FigmaRefusal;
use celo4ever\fieldslibrary\figma\extract\FigmaSource;
use celo4ever\fieldslibrary\figma\ImportSteps;
use celo4ever\fieldslibrary\figma\interpret\Interpreter;
use celo4ever\fieldslibrary\figma\interpret\Versions;
use celo4ever\fieldslibrary\figma\model\Modeler;
use celo4ever\fieldslibrary\figma\sync\CommentReadback;
use celo4ever\fieldslibrary\figma\sync\FigmaSync;
use celo4ever\fieldslibrary\figma\toolkit\Artifact;
use celo4ever\fieldslibrary\figma\toolkit\Naming;
use celo4ever\fieldslibrary\figma\toolkit\Workspace;
use celo4ever\fieldslibrary\figma\translate\Translator;
use celo4ever\fieldslibrary\line\channels\Channel;
use celo4ever\fieldslibrary\line\channels\Channels;
use celo4ever\fieldslibrary\line\channels\DevResourceLink;
use celo4ever\fieldslibrary\line\channels\FigmaCommentChannel;
use celo4ever\fieldslibrary\line\channels\Links;
use celo4ever\fieldslibrary\packages\PackageInstaller;
use celo4ever\fieldslibrary\presets\ComponentCatalog;
use celo4ever\fieldslibrary\presets\Outcome;
use celo4ever\fieldslibrary\presets\PresetManager;
use celo4ever\fieldslibrary\presets\PresetVersion;
use celo4ever\fieldslibrary\presets\ValidationOutcome;
use celo4ever\fieldslibrary\services\Components;
use celo4ever\fieldslibrary\services\Presets;

/**
 * What the CP reads and writes on the import assembly line (docs/figma/ASSEMBLY-LINE.md §7): the board of every
 * Figma file and of one, an item with its problems, history, channels and links, and a person's actions on it (a
 * verdict, a problem added, moved, resolved or dismissed, a delivery through a channel) and a sync of a file. An item
 * is addressed by its Figma file and node; when a package imports that node, the item is its import, as the
 * commands resolve a handle (Subject::forReview()). Every answer is an Outcome, never an HTTP status: the API
 * controller maps it (presets\ApiEnvelope::fromOutcome()). A write answers {result, view}: what the line returned and
 * the item as the page shows it afterwards.
 *
 * @internal
 */
final class LineApi
{
    // The refusals' codes beside the line's (Line::E_*) and PresetManager's: the line's tables are missing, Figma
    // cannot be read from this site (no token), Figma refused the file, or an import has no plan to measure against.
    public const E_UNAVAILABLE = 'line_unavailable';

    public const E_FIGMA_UNAVAILABLE = 'figma_unavailable';

    public const E_FIGMA_REFUSED = 'figma_refused';

    public const E_NO_PLAN = 'no_plan';

    // A file components are still imported from, which forget() leaves on the line.
    public const E_IMPORTED = 'imported';

    // Pre:  $catalog is the site's imports; $cpUrl(path, params) returns a CP URL; $workspace(handle) returns
    //       [structure, lockNodes] of an imported component: its workspace plan (figma-structure@1, null without a
    //       readable one) and its package lock's nodes ([] without a readable lock); $nodeLabels(handle) returns its
    //       manifest's nodes, id => label, in tree order; $available says whether the line's tables exist;
    //       $devResources links a set to its review page on Ok, null when the site has no FIGMA_TOKEN; $plans(handle)
    //       returns an import's workspace plan [structure, styles, content], null without a readable one; $onDisk()
    //       returns the catalogue of every package lock on disk (ImportCatalog::onDisk(), null: $catalog's);
    //       $brandEdits(fileKey) returns the Brand's edits of that Figma file, null when the Brand was not loaded from
    //       it (brandEditsOf(); a null closure: no Brand loaded from any)
    // Post: the API works over $line
    public function __construct(
        private readonly Line $line,
        private readonly ImportCatalog $catalog,
        private readonly Channels $channels,
        private readonly \Closure $cpUrl,
        private readonly \Closure $workspace,
        private readonly \Closure $nodeLabels,
        private readonly bool $available = true,
        private readonly ?DevResourceLink $devResources = null,
        private readonly ?\Closure $plans = null,
        private readonly ?\Closure $onDisk = null,
        private readonly ?\Closure $brandEdits = null,
    ) {
    }

    // Pre:  Craft is bootstrapped; the plugin's Components and Presets services are registered; $via names the client
    //       a person acts through (Line::craft()), null for the CP
    // Post: returns the API over the DB line, the request's import catalogue, the site's channels, Craft's CP URLs,
    //       the components' workspaces and locks, and their manifests
    public static function craft(?string $via = null): self
    {
        $components = BaseFields::componentsService();
        $presets = BaseFields::presetsService();
        $manifests = $presets->getCatalog();

        return new self(
            Line::craft($via),
            $components->getImports(),
            Channels::craft(),
            static fn (string $path, array $params = []): string => UrlHelper::cpUrl($path, $params),
            static fn (string $handle): array => [self::readOrNull(Workspace::forHandle($handle)->path(Workspace::STRUCTURE), Interpreter::SCHEMA), self::lockNodesOf(self::readOrNull(PackageInstaller::dir($handle) . '/' . ImportCatalog::LOCK, PackageBuilder::LOCK_SCHEMA))],
            static fn (string $handle): array => self::manifestLabels($manifests, $handle),
            Line::available(),
            DevResourceLink::craft(),
            static fn (string $handle): ?array => self::planOf($handle),
            static fn (): ImportCatalog => ImportCatalog::onDisk(dirname(PackageInstaller::dir('x'))),
            static fn (string $fileKey): ?array => self::brandEditsOf(Brand::service()->current(), $fileKey),
        );
    }

    // Pre:  $model is a Brand model
    // Post: returns its edits of Figma file $fileKey (FoundationsMerge::edits()) when it was loaded from that file,
    //       else null: an import of another file is not drawn with the Brand's values of it (Brand not active)
    public static function brandEditsOf(array $model, string $fileKey): ?array
    {
        return ($model['source']['fileKey'] ?? null) === $fileKey ? FoundationsMerge::edits($model) : null;
    }

    // Pre:  none
    // Post: returns the board of every Figma file (files())
    public function files(): array
    {
        return self::filesOf($this->line->board(ItemRef::allOf($this->catalog)), $this->catalog, $this->cpUrl);
    }

    // Pre:  $admin says whether the CP user is an admin
    // Post: Figma file $fileKey is off the line, its items with their problems and history (Line::forgetFile()), so the
    //       Imports pages stop listing it; returns {fileKey, items, problems, events}, how many went. Refuses 'invalid_value'
    //       at 'fileKey' for a key that is no file key, 'forbidden' for a user who is not an admin (it deletes the file's
    //       review history), 'line_unavailable' without the line's tables, 'imported' while a component is imported from it
    //       (figma/remove first), the catalogue's or a package's lock on disk ($onDisk), or while a lock cannot be read,
    //       and 'not_found' when the line holds nothing of it; nothing deleted on a refusal, nor with
    //       $dryRun, which returns how many would go. Figma's file, comments and webhooks are untouched
    public function forget(string $fileKey, bool $admin, bool $dryRun = false): Outcome
    {
        if (preg_match('/^' . ImportCatalog::FILE_KEY_PATTERN . '$/D', $fileKey) !== 1) {
            return Outcome::failure([ValidationOutcome::error('fileKey', PresetManager::E_INVALID, "'{$fileKey}' is not a Figma file key: the part of the file's URL after /design/.")]);
        }
        if (!$admin) {
            return Outcome::failure([ValidationOutcome::error('', PresetManager::E_FORBIDDEN, "Removing a Figma file from Imports deletes its review history: an admin's action.")]);
        }
        if (!$this->available) {
            return self::unavailable();
        }
        // The packages on disk count too: a package whose manifest no longer loads is left out of the catalogue.
        $disk = $this->onDisk === null ? $this->catalog : ($this->onDisk)();
        assert($disk instanceof ImportCatalog);
        $handles = array_values(array_unique(array_column([...$this->catalog->import($fileKey)['components'] ?? [], ...$disk->import($fileKey)['components'] ?? []], 'handle')));
        if ($handles !== []) {
            return Outcome::failure([ValidationOutcome::error('fileKey', self::E_IMPORTED, 'Components are still imported from the Figma file ' . $fileKey . ' (' . implode(', ', $handles) . '): remove them first, php craft fields-library/figma/remove <handle>.')]);
        }
        if ($disk->warnings() !== []) {
            return Outcome::failure([ValidationOutcome::error('fileKey', self::E_IMPORTED, 'A package\'s figma.lock.json cannot be read, so it may still import from this file: ' . implode(' ', $disk->warnings()) . ' Fix it first.')]);
        }
        if (!$this->line->holds($fileKey)) {
            return Outcome::failure([ValidationOutcome::error('fileKey', PresetManager::E_NOT_FOUND, "Nothing of the Figma file {$fileKey} is on the line.")]);
        }

        return Outcome::success(['fileKey' => $fileKey] + $this->line->forgetFile($fileKey, $dryRun));
    }

    // Pre:  none
    // Post: returns the board of Figma file $fileKey (fileBoard()); refuses 'not_found' at 'fileKey' when no package
    //       imports from it and the line holds nothing of it
    public function file(string $fileKey): Outcome
    {
        $board = $this->fileBoard($fileKey);

        return $board['imported'] || $board['items'] !== []
            ? Outcome::success($board)
            : Outcome::failure([ValidationOutcome::error('fileKey', PresetManager::E_NOT_FOUND, "Nothing of Figma file {$fileKey} is on the line: no component is imported from it, and no sync found a set of it marked Ready for dev.")]);
    }

    // Pre:  $fileKey is a Figma file key
    // Post: returns the board of that file as filesOf() gives a file, empty ({imported false, counts 0, items []})
    //       when nothing of it is on the line
    public function fileBoard(string $fileKey): array
    {
        foreach (self::filesOf($this->line->board(ItemRef::allOf($this->catalog), $fileKey), $this->catalog, $this->cpUrl) as $file) {
            if ($file['fileKey'] === $fileKey) {
                return $file;
            }
        }

        return self::emptyFile($fileKey, $this->catalog);
    }

    // Pre:  $nodeId is a Figma node id ('2087:4348'); $handle, when given, names the import of that node to read (a
    //       node two packages import)
    // Post: returns the item's view (view()); refuses 'not_found' at 'node' when no package imports that node of the
    //       file (or $handle is not one that does) and the line holds no item of it
    public function item(string $fileKey, string $nodeId, ?string $handle = null): Outcome
    {
        $subject = $this->subject($fileKey, $nodeId, $handle);

        return $subject === null ? self::noItem($fileKey, $nodeId) : Outcome::success($this->view(...$subject));
    }

    // Pre:  none
    // Post: returns what the CP's «Check automatically» measures in the reviewer's own browser
    //       (resources/editor/src/line/measure.ts, over resources/figma/fidelity.js): {structure: the import's plan,
    //       previewUrl: its default preset's preview frame, as stored, under the Brand at its Figma file's values
    //       (PreviewController::BRAND_FIGMA) when the Brand was loaded from the import's file, so an edit the Brand
    //       made since the load is no import problem; under the stored Brand for another file's import}; refuses as
    //       plan() does, and 'not_found' at 'node' for an item the line does not know
    public function measure(string $fileKey, string $nodeId, ?string $handle): Outcome
    {
        $subject = $this->subject($fileKey, $nodeId, $handle);
        if ($subject === null) {
            return self::noItem($fileKey, $nodeId);
        }
        $plan = $this->plan($subject[0]);

        return $plan instanceof Outcome ? $plan : Outcome::success([
            'structure' => $plan[0],
            'previewUrl' => ($this->cpUrl)('fields-library/preview/' . Places::defaultPresetUid((string) $subject[0]->handle), $this->brandEditsFor($fileKey) === null ? [] : ['brand' => PreviewController::BRAND_FIGMA]),
        ]);
    }

    // Pre:  $body is {fidelity}: the figma-fidelity@1 report of the import's default preset as the reviewer's browser
    //       measured it (measure()), without pixels; $userId is the CP user
    // Post: the check of the import as figma/check runs it (Line::check()): its plan's problems and the report's
    //       (Ingest::problems()), over the plan's and the verify sources the report measured (Ingest::sources(): the
    //       focus only when the browser walked it), so a fix made in the preset editor is seen;
    //       answers {result: the check, view}; refuses 'invalid_value' at 'fidelity', recording nothing, for a report
    //       of another shape or one the plan's measurement cannot give (Ingest::refusal()), else as measure() and
    //       write() do
    public function check(string $fileKey, string $nodeId, ?string $handle, mixed $body, ?int $userId): Outcome
    {
        return $this->write($fileKey, $nodeId, $handle, function (ItemRef $ref) use ($body, $userId): Outcome {
            $plan = $this->plan($ref);
            if ($plan instanceof Outcome) {
                return $plan;
            }
            $fidelity = is_array($body) ? ($body['fidelity'] ?? null) : null;
            if (!is_array($fidelity) || ($fidelity['schema'] ?? null) !== Ingest::FIDELITY_SCHEMA || !is_array($fidelity['breakpoints'] ?? null) || !is_array($fidelity['range'] ?? null) || !array_is_list($fidelity['range'])) {
                return Outcome::failure([ValidationOutcome::error('fidelity', PresetManager::E_INVALID, 'The measurement must be a ' . Ingest::FIDELITY_SCHEMA . ' report with its breakpoints and its range.')]);
            }
            [, $lockNodes] = ($this->workspace)((string) $ref->handle);
            $refusal = Ingest::refusal((string) $ref->handle, $plan[0], $fidelity, $lockNodes);
            if ($refusal !== null) {
                return Outcome::failure([ValidationOutcome::error('fidelity', PresetManager::E_INVALID, $refusal)]);
            }
            $drafts = Ingest::problems((string) $ref->handle, $plan[0], $plan[1], $plan[2], $fidelity, $lockNodes);

            return Outcome::success($this->line->check($ref, $drafts, Ingest::sources($fidelity), $userId, true));
        });
    }

    // Pre:  $body is the request body, {verdict: ok|review, buildHash, note?}: buildHash names the build the page reviewed
    //       (its view's ref.buildHash, null for one unknown); $userId is the CP user
    // Post: Line::verdict() on the item; answers {result: the item payload with its station, view}, or the line's
    //       refusal (Ok while a problem is open or sent carries those problems); refuses as write() does, and with
    //       409 'version_conflict' at 'buildHash', recording nothing, when an imported item's build is not the one
    //       the page reviewed (a rebuild since, or none sent). An Ok then
    //       links the set to the item's review page in Figma (DevResourceLink): when Figma does not let it, the
    //       verdict stands and the answer warns 'figma_link' with the reason
    public function verdict(string $fileKey, string $nodeId, ?string $handle, mixed $body, ?int $userId): Outcome
    {
        return $this->write($fileKey, $nodeId, $handle, function (ItemRef $ref) use ($body, $userId): Outcome {
            // A verdict judges the import the person reviewed: one rebuilt since the page read it is refused.
            if (is_array($body) && $ref->imported && (!array_key_exists('buildHash', $body) || $body['buildHash'] !== ($ref->buildHash ?? $ref->importHash))) {
                return Outcome::failure([ValidationOutcome::error('buildHash', PresetVersion::E_CONFLICT, 'This import was rebuilt since the page was read: review the current import, then give the verdict.')]);
            }
            $body = is_array($body) ? $body : [];
            $outcome = $this->line->verdict($ref, $body['verdict'] ?? null, $body['note'] ?? null, $userId);
            $reason = $outcome->ok && ($body['verdict'] ?? null) === Station::VERDICT_OK ? $this->devResources?->link($ref->fileKey, $ref->nodeId, $this->links($ref)->review($ref->nodeId)) : null;

            return $reason === null ? $outcome : Outcome::success($outcome->data, [...$outcome->warnings, ValidationOutcome::warning('figma', 'figma_link', "The verdict is saved, but its set does not link to this page in Figma: {$reason}")]);
        });
    }

    // Pre:  $body is {message, target: figma|preset|importer, node?, breakpoint?}: node one of the component's nodes
    //       (the plan's or the lock's), breakpoint a registry breakpoint
    // Post: Line::addProblem() on the item, placed as the command places one: its Figma layer the node's at the
    //       breakpoint (the widest version's without one), its preset the package's default when it names a node;
    //       answers {result: the problem, view}; refuses 'invalid_value' at 'node' for a node the component lacks
    //       (any node on an item not imported) and at 'breakpoint' for a breakpoint that is not a string; else as
    //       Line::addProblem() and write() do
    public function addProblem(string $fileKey, string $nodeId, ?string $handle, mixed $body, ?int $userId): Outcome
    {
        return $this->write($fileKey, $nodeId, $handle, function (ItemRef $ref, Places $places) use ($body, $userId): Outcome {
            $body = is_array($body) ? $body : [];
            $node = $body['node'] ?? null;
            $node = $node === '' ? null : $node;
            $breakpoint = $body['breakpoint'] ?? null;
            $breakpoint = $breakpoint === '' ? null : $breakpoint;
            if ($node !== null && (!is_string($node) || !$ref->imported || !$places->has($node))) {
                return Outcome::failure([ValidationOutcome::error('node', PresetManager::E_INVALID, $ref->imported
                    ? 'The component has no node ' . json_encode($node, JSON_UNESCAPED_UNICODE) . ': give one of its nodes.'
                    : 'This component set is not imported yet, so it has no node to name.')]);
            }
            if ($breakpoint !== null && !is_string($breakpoint)) {
                return Outcome::failure([ValidationOutcome::error('breakpoint', PresetManager::E_INVALID, 'The breakpoint must be one of: ' . implode(', ', Versions::BREAKPOINT_ORDER) . '.')]);
            }

            return $this->line->addProblem($ref, $body['message'] ?? null, $body['target'] ?? null, $node, $places->figmaId($node, $breakpoint), $ref->imported ? $places->presetUid($node, null) : null, $breakpoint, $userId);
        });
    }

    // Pre:  $body is {target: figma|preset|importer}
    // Post: Line::moveProblem() of problem $problemId; answers {result: the problem, view}; refuses as it and write()
    //       do
    public function moveProblem(string $fileKey, string $nodeId, ?string $handle, int $problemId, mixed $body, ?int $userId): Outcome
    {
        return $this->write($fileKey, $nodeId, $handle, function (ItemRef $ref) use ($problemId, $body, $userId): Outcome {
            return $this->line->moveProblem($ref, $problemId, is_array($body) ? ($body['target'] ?? null) : null, $userId);
        });
    }

    // Pre:  $body is {status: resolved|dismissed, note?}
    // Post: Line::closeProblem() of problem $problemId; answers {result: the problem, view}; refuses as it and write()
    //       do
    public function closeProblem(string $fileKey, string $nodeId, ?string $handle, int $problemId, mixed $body, ?int $userId): Outcome
    {
        return $this->write($fileKey, $nodeId, $handle, function (ItemRef $ref) use ($problemId, $body, $userId): Outcome {
            return $this->line->closeProblem($ref, $problemId, is_array($body) ? ($body['status'] ?? null) : null, $userId, is_array($body) ? ($body['note'] ?? null) : null);
        });
    }

    // Pre:  $body is {note?}
    // Post: Line::requestCheck() of the item; answers {result: the item, view}; refuses as it and write() do
    public function requestCheck(string $fileKey, string $nodeId, ?string $handle, mixed $body, ?int $userId): Outcome
    {
        return $this->write($fileKey, $nodeId, $handle, function (ItemRef $ref) use ($body, $userId): Outcome {
            return $this->line->requestCheck($ref, is_array($body) ? ($body['note'] ?? null) : null, $userId);
        });
    }

    // Pre:  $body is {channel: <key>, resend?: bool}
    // Post: Line::deliver() of the item through that channel, the Figma one taken for the item (the layer names of
    //       its plan, and posting the sent problems again when resend is true; FigmaCommentChannel::for()); answers
    //       {result: {channel, output (the report's Markdown, the comment's text, or null), posted (the ids of the
    //       problems the channel posted, now sent)}, view}; refuses 'not_found' at 'channel' for a channel the
    //       registry does not hold, 'figma_refused' when Figma refuses the post (a 403 names the scope) and
    //       'figma_unavailable' when the request fails, nothing recorded; and as write() does
    public function deliver(string $fileKey, string $nodeId, ?string $handle, mixed $body, ?int $userId): Outcome
    {
        return $this->write($fileKey, $nodeId, $handle, function (ItemRef $ref, Places $places) use ($body, $userId): Outcome {
            $body = is_array($body) ? $body : [];
            $key = $body['channel'] ?? null;
            $channel = is_string($key) ? $this->channels->get($key) : null;
            if ($channel === null) {
                return Outcome::failure([ValidationOutcome::error('channel', PresetManager::E_NOT_FOUND, 'No channel ' . json_encode($key, JSON_UNESCAPED_UNICODE) . ' delivers on this site: the available ones are ' . implode(', ', $this->channels->keys()) . '.')]);
            }
            if ($channel instanceof FigmaCommentChannel) {
                $channel = $channel->for(($body['resend'] ?? false) === true, static fn (array $problem): ?string => $places->layerName($problem['cmsNode']));
            }
            try {
                $delivery = $this->line->deliver($channel, $ref, $this->links($ref), $userId);
            } catch (FigmaRefusal $e) {
                return Outcome::failure([ValidationOutcome::error('channel', self::E_FIGMA_REFUSED, $e->getMessage())]);
            } catch (\RuntimeException $e) {
                return Outcome::failure([ValidationOutcome::error('channel', self::E_FIGMA_UNAVAILABLE, $e->getMessage())]);
            }

            return Outcome::success(['channel' => $channel->key(), 'output' => $delivery->output, 'posted' => array_map('intval', array_keys($delivery->refs))]);
        });
    }

    // Pre:  $source() returns the FigmaSource to read, throwing \RuntimeException when Figma cannot be read from this
    //       site (no token); $userId is the CP user
    // Post: syncs Figma file $fileKey as figma/sync does (FigmaSync over $source, the file's imports among its sets,
    //       each set handed to a LineSyncRecorder of $userId) and answers {sync: {fileKey, fileName, version,
    //       lastModified, sets (how many Figma listed), warnings: the sets' warnings of the items on the line, each
    //       {nodeId, name, code, message}, comments: the Figma comments the line posted in the file read back
    //       (CommentReadback::file(): {read, resolved: [{name, nodeId, commentId, resolvedAt, problems}], gone: [comment
    //       ids], error: {forbidden, message} or null}, read only when problems of the file were sent, and only from a
    //       source that reads comments)}, file: the file's board now}. Refuses 'invalid_value' at 'fileKey' for a
    //       key that is no file key, 'line_unavailable' without the line's tables, 'not_found' at 'fileKey' for a file
    //       no import comes from and the line holds nothing of (the site's token reads only the site's files; the
    //       console's figma/sync starts watching a new one), 'figma_unavailable' when $source() throws and
    //       'figma_refused' when Figma refuses the file, nothing recorded and, but for the last, Figma not asked; the
    //       last two with the data {retry: retry()'s}, whether trying again later may sync it
    public function sync(string $fileKey, \Closure $source, ?int $userId): Outcome
    {
        if (preg_match('/^' . ImportCatalog::FILE_KEY_PATTERN . '$/D', $fileKey) !== 1) {
            return Outcome::failure([ValidationOutcome::error('fileKey', PresetManager::E_INVALID, "'{$fileKey}' is not a Figma file key: the part of the file's URL after /design/.")]);
        }
        if (!$this->available) {
            return self::unavailable();
        }
        if ($this->catalog->import($fileKey) === null && !$this->line->holds($fileKey)) {
            return Outcome::failure([ValidationOutcome::error('fileKey', PresetManager::E_NOT_FOUND, "No import comes from the Figma file {$fileKey} and the line holds nothing of it: start watching it from the console, php craft fields-library/figma/sync {$fileKey}.")]);
        }
        try {
            $figma = $source();
            assert($figma instanceof FigmaSource);
        } catch (\RuntimeException $e) {
            return Outcome::failure([ValidationOutcome::error('', self::E_FIGMA_UNAVAILABLE, $e->getMessage())], [], ['retry' => null]);
        }
        $imported = [];
        foreach ($this->catalog->import($fileKey)['components'] ?? [] as $component) {
            $imported[$component['nodeId']] ??= $this->catalog->sourceOf($component['handle'])['rootName'] ?? '';
        }
        $recorder = new LineSyncRecorder($this->line, $this->catalog, $userId);
        try {
            $file = (new FigmaSync($figma))->file($fileKey, $imported, $recorder->held($fileKey));
        } catch (\RuntimeException $e) {
            return Outcome::failure([ValidationOutcome::error('fileKey', self::E_FIGMA_REFUSED, $e->getMessage())], [], ['retry' => self::retry($e)]);
        }
        foreach ($file['sets'] as $set) {
            $recorder->record($fileKey, $set);
        }
        $comments = $figma instanceof FigmaComments ? CommentReadback::file($fileKey, $recorder, $figma) : ['read' => false, 'resolved' => [], 'gone' => [], 'error' => null];
        $board = $this->fileBoard($fileKey);
        $onLine = array_flip(array_column($board['items'], 'nodeId'));
        $warnings = [];
        foreach ($file['sets'] as $set) {
            if (isset($onLine[$set['nodeId']])) {
                foreach ($set['warnings'] as $warning) {
                    $warnings[] = ['nodeId' => $set['nodeId'], 'name' => $set['name'], 'code' => $warning['code'], 'message' => $warning['message']];
                }
            }
        }

        return Outcome::success([
            'sync' => [
                'fileKey' => $file['fileKey'],
                'fileName' => $file['fileName'],
                'version' => $file['version'],
                'lastModified' => $file['lastModified'],
                'sets' => count($file['sets']),
                'calls' => $file['calls'],
                'warnings' => $warnings,
                'comments' => $comments,
            ],
            'file' => $board,
        ]);
    }

    // Pre:  $e is what reading Figma for a sync threw
    // Post: returns the seconds to wait before trying again when the failure passes: Figma's Retry-After (else 0) for
    //       its rate limit (429), 0 for an error of its own (5xx) or a request that got no answer; null when it stays
    //       until someone acts: a refusal of the token or the file, a file too large, an answer the sync cannot read
    public static function retry(\RuntimeException $e): ?int
    {
        return match (true) {
            $e instanceof FigmaRefusal => $e->rateLimited() ? ($e->retryAfter ?? 0) : ($e->status >= 500 ? 0 : null),
            $e->getPrevious() instanceof TransferException => 0,
            default => null,
        };
    }

    // Pre:  $board is Line::board()'s rows; $cpUrl(path, params) returns a CP URL
    // Post: returns the board by Figma file: the catalogue's files in its order (by name), then the files only the
    //       line holds, by key; each {fileKey, name (the import's file name, null for a file nothing is imported from),
    //       imported (whether a package imports from it), counts (station => count, every station in line order),
    //       items: row() of its rows, the imported ones by handle, then the others by name and node}
    public static function filesOf(array $board, ImportCatalog $catalog, \Closure $cpUrl): array
    {
        $byFile = [];
        foreach ($board as $row) {
            $byFile[$row['ref']->fileKey][] = self::row($row, $cpUrl);
        }
        $keys = array_values(array_unique([...array_column($catalog->imports(), 'fileKey'), ...array_keys($byFile)]));
        $known = array_flip(array_column($catalog->imports(), 'fileKey'));
        usort($keys, static fn (string $a, string $b): int => [!isset($known[$a]), $known[$a] ?? 0, $a] <=> [!isset($known[$b]), $known[$b] ?? 0, $b]);
        $files = [];
        foreach ($keys as $key) {
            $items = $byFile[$key] ?? [];
            if ($items === [] && $catalog->import($key) === null) {
                continue;
            }
            usort($items, static fn (array $a, array $b): int => [!$a['imported'], $a['handle'] ?? '', strtolower($a['name'] ?? ''), $a['nodeId']] <=> [!$b['imported'], $b['handle'] ?? '', strtolower($b['name'] ?? ''), $b['nodeId']]);
            $counts = array_fill_keys(Station::all(), 0);
            foreach ($items as $item) {
                $counts[$item['station']]++;
            }
            $files[] = array_replace(self::emptyFile($key, $catalog), ['counts' => $counts, 'items' => $items]);
        }

        return $files;
    }

    // Pre:  $fileKey is a Figma file key
    // Post: returns {fileKey, name, imported, counts, items} of a file with nothing on the line: its import's name
    //       when a package imports from it, else null
    private static function emptyFile(string $fileKey, ImportCatalog $catalog): array
    {
        $import = $catalog->import($fileKey);

        return ['fileKey' => $fileKey, 'name' => $import['name'] ?? null, 'imported' => $import !== null, 'counts' => array_fill_keys(Station::all(), 0), 'items' => []];
    }

    // Pre:  $row is a Line::board() row
    // Post: returns the board row as the CP reads it: {fileKey, nodeId, name (the set's Figma name, null when unknown),
    //       handle (null when not imported), imported, station, openProblems (open and sent), figmaStatus and
    //       figmaSyncedAt (null before a sync read it), review (the CP URL of its review page), commands (those that
    //       import it, [] when it is imported)}
    public static function row(array $row, \Closure $cpUrl): array
    {
        $ref = $row['ref'];
        $item = $row['item'];
        $name = $ref->name ?? $item['name'] ?? null;

        return [
            'fileKey' => $ref->fileKey,
            'nodeId' => $ref->nodeId,
            'name' => $name,
            'handle' => $ref->imported ? $ref->handle : null,
            'imported' => $ref->imported,
            'station' => $row['station'],
            'openProblems' => (int) $row['unresolved'],
            'figmaStatus' => $item === null || $item['figmaSyncedAt'] === null ? null : $item['figmaStatus'],
            'figmaSyncedAt' => $item['figmaSyncedAt'] ?? null,
            'review' => $cpUrl(PresetsCpController::reviewPath($ref->fileKey, $ref->imported ? $ref->handle : null, $ref->nodeId), []),
            'commands' => $ref->imported ? [] : self::importCommands($ref->fileKey, $ref->nodeId, $name),
        ];
    }

    // Pre:  $name is the set's Figma name, or null
    // Post: returns the commands that import Figma node $nodeId of file $fileKey, as the CP shows them: the import
    //       sequence (ImportSteps::sequence()), its handle the one a pull gives the set by default
    //       (Naming::kebab(Naming::componentName()))
    public static function importCommands(string $fileKey, string $nodeId, ?string $name): array
    {
        return ImportSteps::sequence($fileKey, $nodeId, Naming::kebab(Naming::componentName($name ?? ''), $nodeId));
    }

    // Pre:  $ref and $places are a subject()
    // Post: returns the item as its review page shows it: {ref: {fileKey, nodeId, name, handle, imported,
    //       importHash}, item (payload or null), station, problems (payloads, each with nodeLabel, figmaUrl and
    //       editorUrl, null where unknown), counts (status => count), history, channels ([{key, takes: how many
    //       of its problems the channel delivers, resends: how many sent ones a resend posts again, null for a
    //       channel that does not resend}], the registry's), targets (the targets a problem may take on this site, in order:
    //       figma and preset, and importer where the plugin makers' QA is on, Line::targets()), links {figma (the set), file (its CP page),
    //       grid and editor (the default preset, null when not imported), review}, nodes (the component's nodes a
    //       problem may name, [{id, label}] in manifest order; [] when not imported), breakpoints, commands (those
    //       that import it, [] when it is imported), brandEdits (the Brand's edits of its Figma file, notes: the check
    //       measures the file's values, FoundationsMerge::edits())}
    public function view(ItemRef $ref, Places $places): array
    {
        $item = $this->line->item($ref);
        $problems = $item === null ? [] : $this->line->problems($item['id']);
        $links = $this->links($ref);
        $labels = $ref->imported && $ref->handle !== null ? ($this->nodeLabels)($ref->handle) : [];
        $nodes = [];
        foreach ($labels as $id => $label) {
            if ($places->has((string) $id)) {
                $nodes[] = ['id' => (string) $id, 'label' => (string) $label];
            }
        }
        $counts = array_fill_keys(Problem::STATUSES, 0);
        foreach ($problems as $problem) {
            $counts[$problem['status']] = ($counts[$problem['status']] ?? 0) + 1;
        }
        $name = $ref->name ?? $item['name'] ?? null;

        return [
            'ref' => ['fileKey' => $ref->fileKey, 'nodeId' => $ref->nodeId, 'name' => $name, 'handle' => $ref->imported ? $ref->handle : null, 'imported' => $ref->imported, 'importHash' => $ref->importHash, 'buildHash' => $ref->buildHash ?? $ref->importHash],
            'item' => $item,
            'station' => Line::station($ref, $item, $problems),
            'problems' => array_map(static fn (array $problem): array => $problem + [
                'nodeLabel' => $problem['cmsNode'] === null ? null : ($labels[$problem['cmsNode']] ?? $places->label($problem['cmsNode'])),
                'figmaUrl' => $problem['figmaNodeId'] === null ? null : $links->figmaNode($problem['figmaNodeId']),
                'editorUrl' => $links->editor($problem['presetUid'], $problem['cmsNode'], $problem['breakpoint']),
            ], $problems),
            'counts' => $counts,
            'history' => $item === null ? [] : $this->line->history($item['id']),
            'targets' => array_keys($this->line->targets()),
            'channels' => array_map(static fn (Channel $channel): array => [
                'key' => $channel->key(),
                'takes' => count(array_filter($problems, $channel->takes(...))),
                'resends' => $channel instanceof FigmaCommentChannel ? count(array_filter($problems, static fn (array $problem): bool => $problem['target'] === Problem::TARGET_FIGMA && $problem['status'] === Problem::STATUS_SENT)) : null,
            ], $this->channels->all()),
            'links' => [
                'figma' => $links->figmaNode($ref->nodeId),
                'file' => ($this->cpUrl)(PresetsCpController::IMPORTS_PREFIX . '/' . $ref->fileKey, []),
                'grid' => $ref->imported && $ref->handle !== null ? ($this->cpUrl)(PresetsCpController::componentPath($ref->handle, $ref->fileKey), []) : null,
                'editor' => $ref->imported && $ref->handle !== null ? $links->editor(Places::defaultPresetUid($ref->handle)) : null,
                'review' => $links->review($ref->nodeId),
            ],
            'nodes' => $nodes,
            'breakpoints' => Versions::BREAKPOINT_ORDER,
            'commands' => $ref->imported ? [] : self::importCommands($ref->fileKey, $ref->nodeId, $name),
            'brandEdits' => $this->brandEditsFor($ref->fileKey) ?? [],
        ];
    }

    // Pre:  none
    // Post: returns the Brand's edits of Figma file $fileKey ($brandEdits), null when the Brand was not loaded from it
    private function brandEditsFor(string $fileKey): ?array
    {
        return $this->brandEdits === null ? null : ($this->brandEdits)($fileKey);
    }

    // Pre:  $write runs one of the line's writes on the subject's ref (and places), answering its Outcome
    // Post: refuses 'line_unavailable' without the line's tables and 'not_found' at 'node' for an item item() does
    //       not find, writing nothing; else answers $write's refusal as it is, or {result: its data, view: the item's
    //       view after it}
    private function write(string $fileKey, string $nodeId, ?string $handle, \Closure $write): Outcome
    {
        if (!$this->available) {
            return self::unavailable();
        }
        $subject = $this->subject($fileKey, $nodeId, $handle);
        if ($subject === null) {
            return self::noItem($fileKey, $nodeId);
        }
        $outcome = $write(...$subject);

        return $outcome->ok ? Outcome::success(['result' => $outcome->data, 'view' => $this->view(...$subject)], $outcome->warnings) : $outcome;
    }

    // Pre:  none
    // Post: returns [ItemRef, Places] of Figma node $nodeId of file $fileKey: when packages import it, the import of
    //       $handle (null: the first by handle) as Subject::forReview() reads it, with its workspace plan and lock; else
    //       the stored item, not imported, with no places; null when $handle is given and imports no such node, or
    //       when neither a package nor the line has the node
    private function subject(string $fileKey, string $nodeId, ?string $handle): ?array
    {
        $handles = [];
        foreach ($this->catalog->import($fileKey)['components'] ?? [] as $component) {
            if ($component['nodeId'] === $nodeId) {
                $handles[] = $component['handle'];
            }
        }
        if ($handle !== null) {
            if (!in_array($handle, $handles, true)) {
                return null;
            }
            $handles = [$handle];
        }
        if ($handles !== []) {
            [$structure, $lockNodes] = ($this->workspace)($handles[0]);

            return Subject::forReview($handles[0], $this->catalog->sourceOf($handles[0]), $structure, $lockNodes);
        }
        $item = $this->line->item(new ItemRef($fileKey, $nodeId));

        return $item === null ? null : [ItemRef::ofItem($item), new Places('', [], [])];
    }

    // Pre:  none
    // Post: returns the links of $ref's item: its Figma file, its package's editor when it is imported
    private function links(ItemRef $ref): Links
    {
        return new Links($ref->fileKey, $ref->imported ? $ref->handle : null, $this->cpUrl);
    }

    // Pre:  none
    // Post: returns the 'not_found' refusal at 'node' of Figma node $nodeId of file $fileKey
    private static function noItem(string $fileKey, string $nodeId): Outcome
    {
        return Outcome::failure([ValidationOutcome::error('node', PresetManager::E_NOT_FOUND, "Figma node {$nodeId} of file {$fileKey} is not on the line: no package imports it, and no sync, check or person touched it.")]);
    }

    // Pre:  none
    // Post: returns the 'line_unavailable' refusal
    private static function unavailable(): Outcome
    {
        return Outcome::failure([ValidationOutcome::error('', self::E_UNAVAILABLE, "The import line's tables are missing: run php craft up (the fields-library migrations).")]);
    }

    // Pre:  none
    // Post: returns the document at $path read as $schema, or null when it is missing or unreadable
    // Pre:  $ref is an item's reference
    // Post: returns its plan [structure, styles, content] when it is imported and its workspace holds the plan of its
    //       Figma node; else the refusal 'not_imported' (no package to measure) or 'no_plan' (with the command that
    //       plans it)
    private function plan(ItemRef $ref): array|Outcome
    {
        if (!$ref->imported || $ref->handle === null) {
            return Outcome::failure([ValidationOutcome::error('node', Line::E_NOT_IMPORTED, "Figma node {$ref->nodeId} of file {$ref->fileKey} has no package to measure: build it first.")]);
        }
        $plan = $this->plans === null ? null : ($this->plans)($ref->handle);
        $source = $plan[0]['source'] ?? [];
        if ($plan === null || ($source['fileKey'] ?? null) !== $ref->fileKey || ($source['nodeId'] ?? null) !== $ref->nodeId) {
            return Outcome::failure([ValidationOutcome::error('node', self::E_NO_PLAN, "The import {$ref->handle} has no plan of its Figma node to measure against: run php craft fields-library/figma/plan {$ref->handle}.")]);
        }

        return $plan;
    }

    // Pre:  none
    // Post: returns the workspace plan [structure, styles, content] of imported component $handle, null when one of
    //       its documents is missing or unreadable
    private static function planOf(string $handle): ?array
    {
        $workspace = Workspace::forHandle($handle);
        $plan = [
            self::readOrNull($workspace->path(Workspace::STRUCTURE), Interpreter::SCHEMA),
            self::readOrNull($workspace->path(Workspace::STYLES), Translator::SCHEMA),
            self::readOrNull($workspace->path(Workspace::CONTENT), Modeler::SCHEMA),
        ];

        return in_array(null, $plan, true) ? null : $plan;
    }

    private static function readOrNull(string $path, string $schema): ?array
    {
        if (!is_file($path)) {
            return null;
        }
        try {
            return Artifact::read($path, $schema);
        } catch (\InvalidArgumentException|\JsonException) {
            return null;
        }
    }

    // Pre:  $lock is a package lock, or null
    // Post: returns its nodes, importer node => breakpoint => Figma layer ([] without)
    private static function lockNodesOf(?array $lock): array
    {
        return is_array($lock['nodes'] ?? null) ? $lock['nodes'] : [];
    }

    // Pre:  none
    // Post: returns the nodes of component $handle's manifest, id => label, every variant's in tree order, each id
    //       once; [] when the component does not load
    public static function manifestLabels(ComponentCatalog $catalog, string $handle): array
    {
        try {
            $view = $catalog->component($handle);
        } catch (\RuntimeException) {
            return [];
        }
        $labels = [];
        foreach ($view->variants ?? [] as $variant) {
            foreach ($variant['nodes'] as $node) {
                $labels[(string) $node['id']] ??= (string) ($node['label'] ?? $node['id']);
            }
        }

        return $labels;
    }
}
