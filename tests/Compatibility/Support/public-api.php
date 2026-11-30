<?php

require_once __DIR__ . '/public-surface.php';

// The public surface as the code declares it (docs/guide/reference/compatibility.md), pinned by
// tests/golden/public-api.json: the public classes' members, the console commands and options, the components a preset
// file and a template override name, the file formats and the runtime's exports and hooks.

// The file formats a site keeps or exchanges, by the identifier each file declares
const FL_PUBLIC_FORMATS = [
    'content-model@1',
    'fields-library-brand@1',
    'fields-library-brand@2',
    'fields-library-original@1',
    'fields-library-presets@1',
    'fields-library-structure@1',
    'fields-library-templates@1',
    'figma-origin@1',
];

// Pre:  $type is a reflected type or null; $class the class it is declared in
// Post: returns it as PHP writes it, '' for none, `self` written as $class, as PHP 8.5 resolves it and 8.4 does not
function fl_api_type(?\ReflectionType $type, string $class = ''): string
{
    return $type === null ? '' : (string) preg_replace('/\bself\b/', $class, (string) $type);
}

// Pre:  $method is a reflected method
// Post: returns its signature: 'name(Type $a, Type $b = default): Return'
function fl_api_signature(\ReflectionMethod $method): string
{
    $class = $method->getDeclaringClass()->getName();
    $params = [];
    foreach ($method->getParameters() as $param) {
        $text = trim(fl_api_type($param->getType(), $class) . ' ' . ($param->isVariadic() ? '...' : '') . '$' . $param->getName());
        if ($param->isDefaultValueAvailable()) {
            $text .= ' = ' . ($param->isDefaultValueConstant() ? $param->getDefaultValueConstantName() : str_replace("\n", '', var_export($param->getDefaultValue(), true)));
        }
        $params[] = $text;
    }
    $return = fl_api_type($method->getReturnType(), $class);

    return ($method->isStatic() ? 'static ' : '') . $method->getName() . '(' . implode(', ', $params) . ')' . ($return === '' ? '' : ": {$return}");
}

// Pre:  $class is a public class
// Post: returns its own public constants, properties and method signatures, each sorted, inherited members left out
function fl_api_class(string $class): array
{
    $reflection = new \ReflectionClass($class);
    $constants = [];
    foreach ($reflection->getReflectionConstants(\ReflectionClassConstant::IS_PUBLIC) as $constant) {
        if ($constant->getDeclaringClass()->getName() === $class) {
            $constants[$constant->getName()] = $constant->getValue();
        }
    }
    $properties = [];
    foreach ($reflection->getProperties(\ReflectionProperty::IS_PUBLIC) as $property) {
        if ($property->getDeclaringClass()->getName() === $class) {
            $properties[] = trim(($property->isStatic() ? 'static ' : '') . fl_api_type($property->getType(), $class) . ' $' . $property->getName());
        }
    }
    $methods = [];
    foreach ($reflection->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
        if ($method->getDeclaringClass()->getName() === $class) {
            $methods[] = fl_api_signature($method);
        }
    }
    ksort($constants);
    sort($properties);
    sort($methods);

    return ['constants' => $constants, 'properties' => $properties, 'methods' => $methods];
}

// Pre:  $name is CamelCase
// Post: returns it in kebab-case, as Yii names a controller or an action
function fl_api_kebab(string $name): string
{
    return strtolower((string) preg_replace('/(?<!^)[A-Z]/', '-$0', $name));
}

// Pre:  none
// Post: returns command id => {actions, default, options}: each console controller's action ids, the action it runs
//       when none is named, and its own public properties, the options a command may take
function fl_api_console(): array
{
    $commands = [];
    foreach (glob(dirname(__DIR__, 3) . '/src/console/controllers/*Controller.php') ?: [] as $file) {
        $class = 'celo4ever\\fieldslibrary\\console\\controllers\\' . basename($file, '.php');
        $reflection = new \ReflectionClass($class);
        $actions = [];
        foreach ($reflection->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
            if ($method->getDeclaringClass()->getName() === $class && preg_match('/^action([A-Z]\w*)$/', $method->getName(), $m) === 1) {
                $actions[] = fl_api_kebab($m[1]);
            }
        }
        $options = [];
        foreach ($reflection->getProperties(\ReflectionProperty::IS_PUBLIC) as $property) {
            if ($property->getDeclaringClass()->getName() === $class && !$property->isStatic() && $property->getName() !== 'defaultAction') {
                $options[] = fl_api_kebab($property->getName());
            }
        }
        sort($actions);
        sort($options);
        $default = $reflection->getProperty('defaultAction')->getDefaultValue();
        $commands['fields-library/' . fl_api_kebab(substr(basename($file, '.php'), 0, -strlen('Controller')))] = ['actions' => $actions, 'default' => $default, 'options' => $options];
    }
    ksort($commands);

    return $commands;
}

// Pre:  $nodes is a manifest node tree
// Post: returns its node ids in pre-order
function fl_api_node_ids(array $nodes): array
{
    $ids = [];
    foreach ($nodes as $node) {
        $ids[] = $node['id'];
        array_push($ids, ...fl_api_node_ids($node['children'] ?? []));
    }

    return $ids;
}

// Pre:  none
// Post: returns handle => what a preset file and a template override name of each shipped component: its category,
//       props, toggles, options, and each variant's node ids and blocks
function fl_api_components(): array
{
    $manifests = json_decode((string) file_get_contents(dirname(__DIR__, 3) . '/schemas/manifests.json'), true, 512, JSON_THROW_ON_ERROR)['components'];
    $components = [];
    foreach ($manifests as $handle => $manifest) {
        $variants = [];
        foreach ($manifest['variants'] as $key => $variant) {
            $variants[$key] = ['nodes' => fl_api_node_ids($variant['nodes']), 'blocks' => $variant['blocks'] ?? []];
        }
        $components[$handle] = [
            'category' => $manifest['category'],
            'props' => array_keys($manifest['props']),
            'toggles' => array_keys($manifest['toggles']),
            'options' => array_keys($manifest['options']),
            'variants' => $variants,
        ];
    }
    ksort($components);

    return $components;
}

// Pre:  none
// Post: returns the public file formats whose identifier a source file under src/ declares
function fl_api_formats(): array
{
    $sources = '';
    $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(dirname(__DIR__, 3) . '/src', \FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) {
        if ($file->getExtension() === 'php') {
            $sources .= file_get_contents($file->getPathname());
        }
    }

    return array_values(array_filter(FL_PUBLIC_FORMATS, static fn (string $format): bool => str_contains($sources, "'{$format}'")));
}

// Pre:  none
// Post: returns the runtime's exports (resources/runtime/index.js) and every data-fl-* hook HOOKS.md names, sorted
function fl_api_runtime(): array
{
    $runtime = dirname(__DIR__, 3) . '/resources/runtime';
    preg_match_all('/^export\s+(?:async\s+)?(?:function|const|class)\s+(\w+)/m', (string) file_get_contents("{$runtime}/index.js"), $exports);
    preg_match_all('/data-fl-[a-z][a-z-]*/', (string) file_get_contents("{$runtime}/HOOKS.md"), $hooks);
    $hooks = array_values(array_unique(array_map(static fn (string $hook): string => rtrim($hook, '-'), $hooks[0])));
    sort($hooks);

    return ['exports' => $exports[1], 'hooks' => $hooks];
}

// Pre:  none
// Post: returns the whole public surface, its parts in a fixed order
function fl_api_surface(): array
{
    $classes = [];
    foreach (FL_PUBLIC_CLASSES as $class) {
        $classes[$class] = fl_api_class($class);
    }
    ksort($classes);

    return [
        'read' => 'The public surface (docs/guide/reference/compatibility.md). In a diff, an addition is a minor version; a removed or changed entry is a major one, or needs a deprecation path; none is a patch.',
        'classes' => $classes,
        'console' => fl_api_console(),
        'components' => fl_api_components(),
        'formats' => fl_api_formats(),
        'runtime' => fl_api_runtime(),
    ];
}
