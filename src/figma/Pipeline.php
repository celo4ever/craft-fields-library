<?php

namespace celo4ever\fieldslibrary\figma;

use celo4ever\fieldslibrary\figma\build\Icons;
use celo4ever\fieldslibrary\figma\build\ImportCatalog;
use celo4ever\fieldslibrary\figma\build\PackageBuilder;
use celo4ever\fieldslibrary\figma\build\SampleImages;
use celo4ever\fieldslibrary\figma\extract\SnapshotBuilder;
use celo4ever\fieldslibrary\figma\interpret\Interpreter;
use celo4ever\fieldslibrary\figma\model\Modeler;
use celo4ever\fieldslibrary\figma\styles\StylePresetBuilder;
use celo4ever\fieldslibrary\figma\toolkit\Artifact;
use celo4ever\fieldslibrary\figma\toolkit\Workspace;
use celo4ever\fieldslibrary\figma\translate\Mapping;
use celo4ever\fieldslibrary\figma\translate\StylePresets;
use celo4ever\fieldslibrary\figma\translate\Translator;
use celo4ever\fieldslibrary\figma\translate\Vocabulary;
use celo4ever\fieldslibrary\figma\validate\ContractValidator;
use celo4ever\fieldslibrary\figma\validate\FoundationsCheck;

/**
 * The thin orchestrator of docs/internal/figma/PLAN.md §2: it chains the modules over a workspace, each one reading
 * the artifact files of the one before and writing its own. It holds no rule of its own, so improving a
 * module never touches it, and any module can be re-run alone from the files on disk.
 *
 * @internal
 */
final class Pipeline
{
    public const OVERRIDES_SCHEMA = 'figma-overrides@1';

    // Pre:  $foundations is the Brand's Figma foundations section (brand\FigmaFoundations), or null
    // Post: the pipeline reads a snapshot by its declarations (D11): its tokens through $foundations, against
    //       $vocabulary, and its buttons (which instances are, and their style presets) and version names through
    //       $mapping (map.json; none by default)
    public function __construct(private readonly Vocabulary $vocabulary, private readonly ?Mapping $mapping = null, private readonly ?array $foundations = null)
    {
    }

    // Pre:  the workspace holds snapshot.json; $overridesPath is the package's overrides.json (it may not
    //       exist yet)
    // Post: the workspace holds structure.json, styles.json and content.json from Interpret, Translate and
    //       Model, styles.json with the 'presets' of the style variants (StylePresets, I4i), each keeping the handle
    //       the package's figma.lock.json beside overrides.json gives its variants (Interpreter::styleVariants());
    //       returns them keyed 'structure', 'styles', 'content'
    public function plan(Workspace $workspace, string $handle, string $name, string $overridesPath): array
    {
        $plan = $this->run(Artifact::read($workspace->path(Workspace::SNAPSHOT), SnapshotBuilder::SCHEMA), $handle, $name, self::overrides($overridesPath), self::lockedPresets(dirname($overridesPath) . '/' . ImportCatalog::LOCK));
        Artifact::write($workspace->path(Workspace::STRUCTURE), $plan['structure']);
        Artifact::write($workspace->path(Workspace::STYLES), $plan['styles']);
        Artifact::write($workspace->path(Workspace::CONTENT), $plan['content']);

        return $plan;
    }

    // Pre:  $overrides is a figma-overrides@1 document or []
    // Post: returns the handles of the style presets the site deleted (interpret.presets.<handle>.drop true)
    public static function droppedPresets(array $overrides): array
    {
        $presets = $overrides['interpret']['presets'] ?? [];

        return is_array($presets) ? array_keys(array_filter($presets, static fn (mixed $preset): bool => is_array($preset) && ($preset['drop'] ?? false) === true)) : [];
    }

    // Pre:  $overrides is a figma-overrides@1 document or []
    // Post: returns the Figma ids of the layers it declares icons (interpret.nodes.<id>.role icon), which Extract
    //       draws as it draws a declared icon's component (Extractor::extract())
    public static function iconNodes(array $overrides): array
    {
        $nodes = $overrides['interpret']['nodes'] ?? [];

        return is_array($nodes) ? array_map('strval', array_keys(array_filter($nodes, static fn (mixed $node): bool => is_array($node) && ($node['role'] ?? null) === 'icon'))) : [];
    }

    // Pre:  none
    // Post: returns the presets of the figma.lock.json at $path (handle => {<breakpoint>: variant node id}), the handles
    //       an import's presets already have, or [] when there is none or it does not read
    public static function lockedPresets(string $path): array
    {
        $lock = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;

        return is_array($lock) && is_array($lock['presets'] ?? null) ? $lock['presets'] : [];
    }

    // Pre:  $snapshot is a figma-snapshot@1 document; $overrides a figma-overrides@1 document or []; $kept the handles
    //       its presets already have (lockedPresets())
    // Post: returns Interpret's, Translate's and Model's documents keyed 'structure', 'styles', 'content': the
    //       snapshot read by its declarations (D11), the design contract's issues (ContractValidator, J7) first
    //       among the structure's, the styles with the 'presets' of the style variants (StylePresets, I4i). When
    //       the Brand's Figma foundations are not the snapshot's file's (FoundationsCheck::reads()), the structure's
    //       first issue is the error contract.foundations and Translate does not run: the styles have no nodes.
    //       Writes nothing
    public function run(array $snapshot, string $handle, string $name, array $overrides = [], array $kept = []): array
    {
        $mapping = $this->mapping?->forFile($snapshot['source']['fileKey'] ?? null);
        $versions = $mapping?->versions() ?? [];
        $interpreter = new Interpreter($versions, $mapping);
        $structure = $interpreter->interpret($snapshot, $handle, $name, $overrides['interpret'] ?? []);
        $foundations = FoundationsCheck::reads($snapshot, $this->foundations) ? $this->foundations : null;
        $contract = ContractValidator::attach((new ContractValidator($versions, $mapping, $foundations['contentWidth']['id'] ?? null))->validate($snapshot), $structure);
        $structure['issues'] = [...($foundations === null ? [FoundationsCheck::issue($snapshot, $this->foundations)] : []), ...$contract, ...$structure['issues']];
        $content = (new Modeler())->model($structure, $overrides['model'] ?? []);
        if ($foundations === null) {
            return ['structure' => $structure, 'styles' => Translator::untranslated($structure), 'content' => $content];
        }
        $translator = new Translator($this->vocabulary, $foundations, $mapping);
        $styles = $translator->translate($structure);
        foreach (Interpreter::styleVariants($snapshot, $kept, self::droppedPresets($overrides)) as $variant) {
            $variantStructure = $interpreter->interpret($snapshot, $handle, $name, $overrides['interpret'] ?? [], $variant['properties']);
            $preset = StylePresets::preset($structure, $styles, $variant, $variantStructure, $translator->translate($variantStructure));
            $styles['presets'][$variant['handle']] = $preset['preset'];
            $styles['issues'] = [...$styles['issues'], ...$preset['issues']];
        }

        return ['structure' => $structure, 'styles' => $styles, 'content' => $content];
    }

    // Pre:  $snapshot is a figma-snapshot@1 of a button or link component set; $component a
    //       StylePresetBuilder::COMPONENTS key; $allowed the groups each of its nodes takes (node id => groups);
    //       $options its default options
    // Post: returns the set's style presets document (StylePresetBuilder::build(), docs/figma/CONTRACTS.md §10),
    //       read by its declarations as run() reads a component: when the Brand's Figma foundations are not the
    //       snapshot's file's (FoundationsCheck::reads()), no presets and no map entries, and the error
    //       contract.foundations as its one issue; $system names another design system's presets
    //       (StylePresetBuilder::build()); $read reads the set's workspace files (a declared icon's drawing). Writes
    //       nothing
    public function styles(array $snapshot, string $component, array $allowed, array $options, ?string $system = null, ?\Closure $read = null): array
    {
        if ($this->foundations === null || !FoundationsCheck::reads($snapshot, $this->foundations)) {
            return ['schema' => StylePresetBuilder::SCHEMA, 'component' => $component, 'set' => (string) $snapshot['root']['name'], 'presets' => [], 'map' => [], 'specimens' => [], 'issues' => [FoundationsCheck::issue($snapshot, $this->foundations)]];
        }

        return StylePresetBuilder::build($snapshot, $component, $allowed, $options, $this->vocabulary, $this->foundations, $this->mapping?->forFile($snapshot['source']['fileKey'] ?? null), $system, $read);
    }

    // Pre:  the workspace holds the plan's three documents and snapshot.json
    // Post: returns relative path => contents of the component package (PackageBuilder), with the sample
    //       image of every image node whose fill Extract kept (SampleImages) and every icon's drawing (Icons); throws \InvalidArgumentException when
    //       a document is missing, or when the plan was not translated (contract.foundations), since a package needs
    //       every node's style. $earlier are the names the package's presets had before, $before the lock of the build
    //       before (PackageBuilder::build())
    public static function package(Workspace $workspace, array $earlier = [], ?array $before = null): array
    {
        $structure = Artifact::read($workspace->path(Workspace::STRUCTURE), Interpreter::SCHEMA);
        $snapshot = Artifact::read($workspace->path(Workspace::SNAPSHOT), SnapshotBuilder::SCHEMA);
        $styles = Artifact::read($workspace->path(Workspace::STYLES), Translator::SCHEMA);
        $unread = FoundationsCheck::of($structure);
        if ($unread !== [] || array_diff(array_column($structure['nodes'], 'id'), array_keys($styles['nodes'])) !== []) {
            throw new \InvalidArgumentException('The plan was not translated, so there is no package: ' . ($unread[0]['message'] ?? 'styles.json lacks nodes of structure.json; plan it again.'));
        }

        $read = static fn (string $path): ?string => is_file($workspace->path($path)) ? (string) file_get_contents($workspace->path($path)) : null;

        return PackageBuilder::build(
            $structure,
            $styles,
            Artifact::read($workspace->path(Workspace::CONTENT), Modeler::SCHEMA),
            Artifact::hash($snapshot),
            SampleImages::of($structure, $snapshot, $read, $styles),
            Icons::of($structure, $snapshot, $read),
            $earlier,
            $before,
        );
    }

    // Pre:  $packageDir is the installed package of $workspace's handle
    // Post: returns {images, reason}: the images its samples are taken from, as Figma gave them
    //       (SampleImages::originals()), when the workspace holds the pull the package was built from (its
    //       snapshot's hash is the lock's); else no image and why, for figma/demo to say it uploads the package's
    //       samples instead (#313)
    public static function originals(Workspace $workspace, string $packageDir): array
    {
        $handle = basename($workspace->dir);
        if (!is_file($workspace->path(Workspace::STRUCTURE)) || !is_file($workspace->path(Workspace::SNAPSHOT))) {
            return ['images' => [], 'reason' => "no Figma pull of {$handle} here"];
        }
        $snapshot = Artifact::read($workspace->path(Workspace::SNAPSHOT), SnapshotBuilder::SCHEMA);
        $lock = is_file("{$packageDir}/figma.lock.json") ? Artifact::read("{$packageDir}/figma.lock.json", PackageBuilder::LOCK_SCHEMA) : [];
        if (($lock['snapshot'] ?? null) !== Artifact::hash($snapshot)) {
            return ['images' => [], 'reason' => "the pull in {$workspace->dir} is not the one this package was built from: pull and build {$handle} again"];
        }
        $read = static fn (string $path): ?string => is_file($workspace->path($path)) ? (string) file_get_contents($workspace->path($path)) : null;
        $styles = is_file($workspace->path(Workspace::STYLES)) ? Artifact::read($workspace->path(Workspace::STYLES), Translator::SCHEMA) : [];

        return ['images' => SampleImages::originals(Artifact::read($workspace->path(Workspace::STRUCTURE), Interpreter::SCHEMA), $snapshot, $read, $styles), 'reason' => null];
    }

    // Pre:  none
    // Post: returns the overrides.json at $path (figma-overrides@1: {interpret, translate, model}), or []
    //       when there is none. It lives in the component package, under git: the corrections of an import
    //       are decisions, the workspace only regenerable output
    public static function overrides(string $path): array
    {
        return is_file($path) ? Artifact::read($path, self::OVERRIDES_SCHEMA) : [];
    }

    // Pre:  none
    // Post: returns the map.json at $path as a Mapping (empty when there is none)
    public static function mapping(string $path): Mapping
    {
        return new Mapping(is_file($path) ? Artifact::read($path, Mapping::SCHEMA) : []);
    }
}
