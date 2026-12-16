<?php

use celo4ever\fieldslibrary\brand\SavedBrands;
use celo4ever\fieldslibrary\packages\MigrationWriter;
use celo4ever\fieldslibrary\packages\PackageModel;
use celo4ever\fieldslibrary\packages\Scaffold;
use celo4ever\fieldslibrary\render\RenderEngine;

require_once __DIR__ . '/support.php';
require_once dirname(__DIR__) . '/Figma/support.php';

// The package core (src/packages/, docs/specs/P2-CONTRACTS.md §1.5): a developer's content model completes to the
// objects an import's names, the migration writer's two kinds, and the package `components/create` writes, which
// passes every check of `components/validate` and renders, so the contract the Claude Code skill teaches is proven on
// every push. Each check's failure is a problem with its code and its place.

// Pre:  $model is a content model
// Post: returns it without a uid anywhere, and without its component keys
function fl_pk_strip(array $model): array
{
    unset($model['component'], $model['presetField']['component']);
    $strip = static function (array $value) use (&$strip): array {
        unset($value['uid']);
        foreach ($value as $key => $child) {
            if (is_array($child)) {
                $value[$key] = $strip($child);
            }
        }

        return $value;
    };

    return $strip($model);
}

it('completes a content model with no uids to the objects the importer\'s Build names', function (string $fixture) {
    $file = fl_fg_fixture("{$fixture}/expected/package/{$fixture}/content-model.json");
    $built = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);

    expect(PackageModel::complete($fixture, fl_pk_strip($built)))->toEqualCanonicalizing($built)
        ->and(PackageModel::complete($fixture, $built))->toEqualCanonicalizing($built);
})->with(['area-cta', 'area-comparison', 'area-nav', 'ilumnia-steps']);

it('reads a package\'s content model and an import\'s, and nothing else', function () {
    expect(PackageModel::decode('{"schema": "content-model@1"}'))->toBe(['schema' => 'content-model@1'])
        ->and(PackageModel::decode('{"schema": "figma-content-model@1"}'))->toBe(['schema' => 'figma-content-model@1'])
        ->and(fn () => PackageModel::decode('{"schema": "figma-lock@1"}'))->toThrow(InvalidArgumentException::class, 'Expected a content-model@1 content model, found schema "figma-lock@1".')
        ->and(fn () => PackageModel::decode('{'))->toThrow(InvalidArgumentException::class, 'The content model is not JSON');
});

it('names a developer\'s package migration apart from an import\'s, and finds both as the package\'s', function () {
    $dir = sys_get_temp_dir() . '/fl-pk-migrations-' . bin2hex(random_bytes(4));
    mkdir($dir);
    $at = new DateTimeImmutable('2026-11-04 12:30:00');
    $files = ['content-model.json' => '{"schema": "content-model@1"}'];
    $plan = MigrationWriter::plan($dir, 'key-figures', $files, $at, MigrationWriter::COMPONENT);
    MigrationWriter::apply($dir, $plan);
    file_put_contents("{$dir}/m261101_000000_fl_import_key_figures.php", '<?php');

    expect($plan['class'])->toBe('m261104_123000_fl_component_key_figures')
        ->and($plan['source'])->toContain("Installs the site's component 'key-figures'")
        ->and($plan['source'])->toContain('`php craft fields-library/components/migration key-figures` for content-model ' . MigrationWriter::identity($files))
        ->and($plan['source'])->toContain('use celo4ever\fieldslibrary\packages\PackageInstaller;')
        ->and(MigrationWriter::className('area-cta', $at))->toBe('m261104_123000_fl_import_area_cta')
        ->and(MigrationWriter::files($dir, 'key-figures'))->toBe(['m261101_000000_fl_import_key_figures.php', 'm261104_123000_fl_component_key_figures.php'])
        ->and(MigrationWriter::plan($dir, 'key-figures', $files, $at)['source'])->toBeNull()
        ->and(MigrationWriter::plan($dir, 'key-figures', $files, $at)['remove'])->toBe(['m261101_000000_fl_import_key_figures.php']);

    array_map('unlink', glob("{$dir}/*") ?: []);
    rmdir($dir);
});

// A new Craft project has no migrations/ folder: Craft makes it only for migrate/create.
it('writes a migration into a migrations folder the site does not have yet', function () {
    $site = sys_get_temp_dir() . '/fl-pk-new-site-' . bin2hex(random_bytes(4));
    mkdir($site);
    $dir = "{$site}/migrations";
    $plan = MigrationWriter::plan($dir, 'key-figures', ['content-model.json' => '{"schema": "content-model@1"}'], new DateTimeImmutable('2026-11-11 12:00:00'), MigrationWriter::COMPONENT);
    MigrationWriter::apply($dir, $plan);

    expect(is_file("{$dir}/m261111_120000_fl_component_key_figures.php"))->toBeTrue()
        ->and((string) file_get_contents("{$dir}/m261111_120000_fl_component_key_figures.php"))->toBe($plan['source']);

    array_map('unlink', glob("{$dir}/*") ?: []);
    rmdir($dir);
    rmdir($site);
});

it('refuses with an exception, rather than in silence, when it cannot write the migration', function () {
    $dir = sys_get_temp_dir() . '/fl-pk-read-only-' . bin2hex(random_bytes(4));
    mkdir($dir, 0555);
    $plan = MigrationWriter::plan($dir, 'key-figures', ['content-model.json' => '{"schema": "content-model@1"}'], new DateTimeImmutable('2026-11-11 12:00:00'), MigrationWriter::COMPONENT);

    expect(fn () => MigrationWriter::apply($dir, $plan))->toThrow(RuntimeException::class, "Cannot write {$dir}/m261111_120000_fl_component_key_figures.php.");

    chmod($dir, 0775);
    rmdir($dir);
});

it('keeps the class the import migrations already written name', function () {
    $facade = new ReflectionClass(\celo4ever\fieldslibrary\figma\build\PackageInstaller::class);

    expect($facade->getMethod('install')->isStatic())->toBeTrue()
        ->and($facade->getMethod('remove')->isStatic())->toBeTrue()
        ->and((string) $facade->getDocComment())->toContain('@deprecated');
});

it('writes a module and a section the validator finds nothing wrong with', function (string $engine) {
    $dir = fl_pk_write('key-figures', fl_pk_scaffold('key-figures', $engine));

    expect(fl_pk_check($dir))->toBe([]);
    fl_pk_remove($dir);
})->with(['modules', 'sections']);

it('renders the package it writes, in the preview and on the site', function () {
    $dir = fl_pk_write('key-figures', fl_pk_scaffold());
    $preview = fl_pk_render($dir);
    $section = fl_pk_write('key-figures', fl_pk_scaffold('key-figures', 'sections'));

    expect($preview)->toStartWith('<div ')
        ->and($preview)->toContain('Key figures</h2>')
        ->and($preview)->toContain('A short text that introduces this block.')
        ->and($preview)->toContain('Learn more')
        ->and($preview)->toContain('data-fl-node="title"')
        ->and(fl_pk_render($dir, RenderEngine::MODE_SITE))->not->toContain('data-fl-node')
        ->and(fl_pk_render($section))->toStartWith('<section ');
    fl_pk_remove($dir);
    fl_pk_remove($section);
});

it('writes a name in its manifest as data only: no name can end the PHP comment or run code (SECURITY-PATTERNS §1)', function () {
    $name = "Evil ?> <?php echo 'ran'; ?>\n// x";
    $dir = fl_pk_write('key-figures', Scaffold::files('key-figures', $name, 'modules'));
    $source = (string) file_get_contents("{$dir}/component.php");
    ob_start();
    $manifest = include "{$dir}/component.php";
    $printed = ob_get_clean();

    expect($printed)->toBe('')
        ->and($manifest['name'])->toBe($name)
        ->and(strstr($source, 'return [', true))->not->toContain('?>')
        ->and(strstr($source, 'return [', true))->not->toContain('ran');
    fl_pk_remove($dir);
});

it('names its Craft objects without the plugin\'s prefix, in the «Custom» group', function () {
    $model = Scaffold::contentModel('key-figures', 'Key figures', 'modules');

    expect($model['entryType'])->toBe(['handle' => 'keyFigures', 'name' => 'Key figures'])
        ->and($model['presetField'])->toBe(['handle' => 'keyFiguresPreset', 'name' => 'Key figures Style'])
        ->and($model['group'])->toBe('Custom')
        ->and(array_column($model['fields'], 'field'))->toBe(['fl_heading_tag', 'fl_simpleLabel', 'fl_simple_rich_text', 'fl_link'])
        ->and(Scaffold::name('key-figures'))->toBe('Key figures');
});

it('starts its title on the Brand\'s Heading 3, whose weight and line height the title takes', function () {
    $preset = json_decode(Scaffold::files('key-figures', 'Key figures', 'modules')['presets/default.json'], true);

    expect($preset['settings']['nodes']['title']['style'])->toBe(['textStyle' => 'h3', 'textColor' => 'neutral-900']);
});

// Pre:  $mutate changes the scaffold's decoded content model
// Post: returns the scaffold's files with that content model
function fl_pk_model(Closure $mutate): array
{
    $model = Scaffold::contentModel('key-figures', 'Key figures', 'modules');

    return ['content-model.json' => json_encode($mutate($model))];
}

it('reports each problem with its code and place', function (array $changes, array $expected) {
    $dir = fl_pk_write('key-figures', fl_pk_scaffold('key-figures', 'modules', $changes));
    $problems = array_map(static fn (array $p): string => "[{$p['code']}] {$p['path']}", fl_pk_check($dir));
    fl_pk_remove($dir);

    expect($problems)->toBe($expected);
})->with([
    'a manifest that returns no array' => [['component.php' => '<?php return 1;'], ['[manifest.load_failed] component.php']],
    'a manifest with an unknown key' => [['component.php' => str_replace("'settingsVersion' => 1,", "'settingsVersion' => 1, 'colour' => 'red',", Scaffold::files('key-figures', 'Key figures', 'modules')['component.php'])], ['[manifest.unknown_key] component.php: colour']],
    'no content model' => [['content-model.json' => null], ['[model.missing] content-model.json']],
    'another schema' => [['content-model.json' => '{"schema": "figma-lock@1"}'], ['[model.schema] content-model.json']],
    'another component' => [fl_pk_model(fn (array $m) => ['component' => 'hero'] + $m), ['[model.component] content-model.json: component']],
    'an unknown kit' => [fl_pk_model(function (array $m) { $m['fields'][1]['kit'] = 'date'; return $m; }), ['[model.kit] content-model.json: fields[1].kit']],
    'another field than the kit\'s' => [fl_pk_model(function (array $m) { $m['fields'][1]['field'] = 'fl_excerpt'; return $m; }), ['[model.kit] content-model.json: fields[1].field']],
    'a handle twice' => [fl_pk_model(function (array $m) { $m['fields'][2]['handle'] = 'headline'; return $m; }), ['[model.handle] content-model.json: fields[2].handle', '[prop.source] component.php: props.text.source']],
    'a list in no lists' => [fl_pk_model(function (array $m) { $m['fields'][] = ['kit' => 'list', 'field' => 'keyFiguresItems', 'label' => 'Items']; return $m; }), ['[model.list] content-model.json: fields[4].field']],
    'a list in no layout' => [fl_pk_model(function (array $m) { $m['lists'] = [['prop' => 'items', 'field' => ['handle' => 'keyFiguresItems', 'name' => 'Items'], 'entryType' => ['handle' => 'keyFiguresItem', 'name' => 'Item'], 'fields' => []]]; return $m; }), ['[model.list] content-model.json: lists[0]']],
    'an empty group' => [fl_pk_model(fn (array $m) => ['group' => ' '] + $m), ['[model.group] content-model.json: group']],
    'another entry type than the manifest\'s' => [fl_pk_model(function (array $m) { $m['entryType']['handle'] = 'keyFiguresModule'; return $m; }), ['[binding.entryType] component.php: craft.entryType']],
    'a prop of no field' => [fl_pk_model(function (array $m) { array_splice($m['fields'], 3, 1); return $m; }), ['[prop.source] component.php: props.button.source']],
    'a variant with no template' => [['templates/default.twig' => null], ['[template.missing] templates/default.twig']],
    'a preset value of no group' => [['presets/default.json' => str_replace('"gap": "md"', '"gap": "huge"', Scaffold::files('key-figures', 'Key figures', 'modules')['presets/default.json'])], ['[preset.invalid_value] presets/default.json: settings.nodes.section.style.gap']],
    'a template that does not render' => [['templates/default.twig' => '<div {{ fl.attrs(c, \'section\') }}>{{ p.nothing.here }}</div>'], ['[render] presets/default.json']],
]);

it('lets a preset wait for its Brand, as presets/install does, when every value it fails on is a token of a saved Brand that is not active', function () {
    $preset = Scaffold::files('key-figures', 'Key figures', 'modules')['presets/default.json'];
    $saved = "its values are tokens of the Brand saved in home.json (“Home”, HOME), whose Figma file is not the active Brand's.";
    // The site's own package (no lock) built on the Brand saved in home.json, whose spacing space-53 the active Brand lacks.
    $waiting = SavedBrands::waiting(static fn (string $component): ?string => null, ['space-53' => ['file' => 'home.json', 'fileName' => 'Home', 'fileKey' => 'HOME']]);
    $onSaved = fl_pk_write('key-figures', fl_pk_scaffold('key-figures', 'modules', ['presets/default.json' => str_replace('"gap": "md"', '"gap": "space-53"', $preset)]));
    $validator = fl_pk_validator($onSaved, $waiting);
    $problems = $validator->check($onSaved);
    $waited = $validator->waiting();
    fl_pk_remove($onSaved);
    $wrong = fl_pk_write('key-figures', fl_pk_scaffold('key-figures', 'modules', ['presets/default.json' => str_replace('"gap": "md"', '"gap": "huge"', $preset)]));
    $validator = fl_pk_validator($wrong, $waiting);
    $wrongProblems = array_map(static fn (array $p): string => "[{$p['code']}] {$p['path']}", $validator->check($wrong));
    $wrongWaited = $validator->waiting();
    fl_pk_remove($wrong);

    expect($problems)->toBe([])
        ->and($waited)->toBe(['presets/default.json' => $saved])
        ->and($wrongProblems)->toBe(['[preset.invalid_value] presets/default.json: settings.nodes.section.style.gap'])
        ->and($wrongWaited)->toBe([]);
});
