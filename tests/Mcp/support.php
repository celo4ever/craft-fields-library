<?php

use celo4ever\fieldslibrary\manifest\ComponentLibrary;
use celo4ever\fieldslibrary\mcp\Tools;
use celo4ever\fieldslibrary\presets\Preset;
use celo4ever\fieldslibrary\tests\Line\Support\MemoryTables;
use celo4ever\fieldslibrary\tests\Presets\Support\Harness;

require_once dirname(__DIR__) . '/Line/support.php';

// Helpers of the CMS connector's tests (docs/figma/ASSEMBLY-LINE.md §12): the tools over the line's fixture import,
// home-entries, with its golden package and default preset stored in a presets harness under the registry
// of its design system, the Fields Library file's.


// Pre:  none
// Post: returns a presets harness over the home-entries package and its design system's registry, its default preset
//       stored as the package ships it
function fl_mcp_harness(): Harness
{
    $packages = fl_fg_fixture(FL_LN_HANDLE . '/expected/package');
    $harness = Harness::of(new ComponentLibrary(fl_fg_system('editor-style-guide')['registry'], ComponentLibrary::discover($packages)));
    $file = json_decode((string) file_get_contents("{$packages}/" . FL_LN_HANDLE . '/presets/default.json'), true, 512, JSON_THROW_ON_ERROR);
    $saved = $harness->manager()->save(Preset::fromConfig($file['component'], $file['uid'], $file + ['source' => Preset::SOURCE_DEFAULT]));
    expect($saved->ok)->toBeTrue(json_encode($saved->errors));

    return $harness;
}

// Pre:  $figma, when given, returns the FigmaSource a sync reads (default: none, as on a site without FIGMA_TOKEN)
// Post: returns [Tools as user 7 over fl_ln_api()'s line and $harness's presets, the line, its tables]
function fl_mcp_tools(Harness $harness, ?MemoryTables $tables = null, ?Closure $figma = null): array
{
    [$api, $line, $tables] = fl_ln_api($tables);
    $figma ??= static fn () => throw new RuntimeException('Figma cannot be read from this site: set FIGMA_TOKEN in .env.');

    return [new Tools($api, fl_ln_catalog(), $harness->manager(), $figma, 7), $line, $tables];
}

// Pre:  $tools is fl_mcp_tools()'s
// Post: returns tool $name's answer to $arguments: {error, text, data (the text as JSON, null when it is not)}
function fl_mcp_call(Tools $tools, string $name, array $arguments = []): array
{
    $result = $tools->call($name, $arguments);
    $text = $result['content'][0]['text'];

    return ['error' => $result['isError'] ?? false, 'text' => $text, 'data' => json_decode($text, true)];
}
