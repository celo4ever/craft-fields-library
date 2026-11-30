<?php

namespace celo4ever\fieldslibrary\figma;

use celo4ever\fieldslibrary\figma\toolkit\CmsDeclaration;

/**
 * The one sequence that takes a Figma component set to a page block (docs/internal/figma/PLAN.md, F4), as every place that
 * tells it writes it: figma/doctor, figma/import, the next steps figma/pull, figma/plan and figma/build print and the
 * CP's «Not imported yet».
 * Its commands are written for `php craft`; a DDEV project runs them as `ddev craft`. Pure.
 *
 * @internal
 */
final class ImportSteps
{
    public const CRAFT = 'php craft';

    // The step that installs a package's new and changed presets: a migration installs them with its package, and
    // a rebuild that changes no content model writes none.
    public const PRESETS_INSTALL = self::CRAFT . ' fields-library/presets/install';

    // How many steps of install() a console command runs itself.
    private const INSTALLABLE = 4;

    // Pre:  $source is a Figma URL or <fileKey>/<nodeId>
    // Post: returns the command that checks the project can import from $source's file
    public static function doctor(string $source): string
    {
        return self::CRAFT . " fields-library/figma/doctor {$source}";
    }

    // Pre:  $source is a Figma URL or <fileKey>/<nodeId>; $handle a component handle
    // Post: returns the command that imports $source as the component $handle: pull, plan and build in one
    public static function import(string $source, string $handle): string
    {
        return self::CRAFT . " fields-library/figma/import {$source} --handle={$handle}";
    }

    // Pre:  $handle is a pulled component set's handle; $description is that set's description, or null
    // Post: returns the command that comes after figma/pull: figma/styles for a set that declares itself a button or a
    //       link (CMS: button, CMS: link, as figma/styles reads it), whose options become style presets, else
    //       figma/plan
    public static function afterPull(string $handle, ?string $description): string
    {
        $step = CmsDeclaration::buttonRole($description) !== null ? 'styles' : 'plan';

        return self::CRAFT . " fields-library/figma/{$step} {$handle}";
    }

    // Pre:  $handle is a planned component's handle; $failed is whether its plan has an error
    // Post: returns the command that comes after figma/plan: figma/prepare, which writes prepare.md, what the design
    //       still lacks, when the plan has an error (a build refuses it), else figma/build --dry-run
    public static function afterPlan(string $handle, bool $failed): string
    {
        return self::CRAFT . ($failed ? " fields-library/figma/prepare {$handle}" : " fields-library/figma/build {$handle} --dry-run");
    }

    // Pre:  none
    // Post: returns the steps that install a package the importer built, in order: back the database up, apply its
    //       migration, see that Project Config is in step, write the CSS sources and safelist, the site's front-end
    //       build, and check every class has its rule
    public static function install(): array
    {
        return [
            self::CRAFT . ' db/backup',
            self::CRAFT . ' up',
            self::CRAFT . ' project-config/diff',
            self::CRAFT . ' fields-library/css/export',
            "npm run build   # the site's front-end build",
            self::CRAFT . ' fields-library/css/verify',
        ];
    }

    // Pre:  $presets is whether the build added or changed a preset file
    // Post: returns the steps of install() a console command can run itself: the PHP ones before the front-end build,
    //       and with $presets PRESETS_INSTALL after the migration, so the stored presets are the files' before the CSS
    //       is exported from them
    public static function installable(bool $presets = false): array
    {
        $steps = array_slice(self::install(), 0, self::INSTALLABLE);

        return $presets ? [...array_slice($steps, 0, 2), self::PRESETS_INSTALL, ...array_slice($steps, 2)] : $steps;
    }

    // Pre:  none
    // Post: returns the steps of install() after installable()'s: the site's front-end build and the check after it
    public static function frontEnd(): array
    {
        return array_slice(self::install(), self::INSTALLABLE);
    }

    // Pre:  $fileKey and $nodeId name a component set; $handle is the handle a pull gives it by default
    // Post: returns the whole sequence for that set: doctor, import, then install()
    public static function sequence(string $fileKey, string $nodeId, string $handle): array
    {
        return [self::doctor("{$fileKey}/{$nodeId}"), self::import("{$fileKey}/{$nodeId}", $handle), ...self::install()];
    }
}
