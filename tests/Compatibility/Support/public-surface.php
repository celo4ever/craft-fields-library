<?php

// The plugin's public PHP classes (docs/guide/reference/compatibility.md): a site may name them, so their names and
// their public members change only as the promise allows. Every other class under src/ is marked @internal.
const FL_PUBLIC_CLASSES = [
    \celo4ever\fieldslibrary\BaseFields::class,
    \celo4ever\fieldslibrary\models\Settings::class,
    \celo4ever\fieldslibrary\services\Components::class,
    \celo4ever\fieldslibrary\manifest\events\RegisterComponentsEvent::class,
    \celo4ever\fieldslibrary\twig\FlHelper::class,
    \celo4ever\fieldslibrary\fields\AnchorField::class,
    \celo4ever\fieldslibrary\fields\AnimationField::class,
    \celo4ever\fieldslibrary\fields\EntriesSourceDropdownField::class,
    \celo4ever\fieldslibrary\fields\FormField::class,
    \celo4ever\fieldslibrary\fields\PresetField::class,
    \celo4ever\fieldslibrary\fields\TemplateField::class,
    \celo4ever\fieldslibrary\fields\VideoLinkField::class,
];

// Pre:  none
// Post: returns name => path of every class, interface, trait and enum declared under src/, read from the files
function fl_compat_declared(): array
{
    $root = dirname(__DIR__, 3) . '/src';
    $declared = [];
    $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) {
        if ($file->getExtension() !== 'php') {
            continue;
        }
        $source = (string) file_get_contents($file->getPathname());
        if (preg_match('/^namespace\s+([^;]+);/m', $source, $ns) !== 1 || preg_match('/^(?:(?:final|abstract|readonly)\s+)*(?:class|interface|trait|enum)\s+(\w+)/m', $source, $decl) !== 1) {
            continue;
        }
        $declared[$ns[1] . '\\' . $decl[1]] = $file->getPathname();
    }
    ksort($declared);

    return $declared;
}

// Pre:  $path is a PHP file declaring one class, interface, trait or enum
// Post: returns whether the docblock right above that declaration holds @internal
function fl_compat_is_internal(string $path): bool
{
    $source = (string) file_get_contents($path);
    if (preg_match('/^(?:(?:final|abstract|readonly)\s+)*(?:class|interface|trait|enum)\s+\w+/m', $source, $m, PREG_OFFSET_CAPTURE) !== 1) {
        return false;
    }
    $before = rtrim(substr($source, 0, $m[0][1]));
    if (!str_ends_with($before, '*/')) {
        return false;
    }
    $doc = substr($before, (int) strrpos($before, '/**'));

    return preg_match('/@internal\b/', $doc) === 1;
}
