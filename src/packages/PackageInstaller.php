<?php

namespace celo4ever\fieldslibrary\packages;

use Craft;
use celo4ever\fieldslibrary\BaseFields;
use celo4ever\fieldslibrary\presets\ImportNewParts;
use celo4ever\fieldslibrary\presets\InstallPlanner;
use celo4ever\fieldslibrary\presets\PresetManager;
use celo4ever\fieldslibrary\presets\WriteResult;
use celo4ever\fieldslibrary\services\Presets;

/**
 * Installs and removes a component package of the site (fields-library/components/<handle>/), an import or a
 * developer's own: the content model (PackageModel) through ContentModelApplier, its sample images as assets
 * (SampleAssets), then the package's presets through the same install as the shipped ones
 * (Presets::installComponent()). The migrations MigrationWriter writes call install(); figma/remove and
 * components/remove call remove(), which checks what could refuse before it removes anything, and logs each step,
 * then deleteFiles(). Install and remove run where Project Config is writable.
 *
 * @internal
 */
final class PackageInstaller
{
    // Pre:  the plugin is installed
    // Post: returns the directory of the site package $handle (it may not exist)
    public static function dir(string $handle): string
    {
        $components = BaseFields::componentsService();

        return rtrim((string) Craft::getAlias($components->siteComponentsPath), '/') . '/' . $handle;
    }

    // Pre:  the package $handle exists
    // Post: where Project Config is writable: held to ContentModelApplier::guard() first, changing nothing when a field
    //       it takes off holds content, then its content model applied, its retired lists deleted
    //       (ContentModelApplier::retire()), its sample images and presets installed, each preset the install skips or
    //       adopts logged with its reason. Where it is read-only (readOnlyFor():
    //       production, where `craft up` has applied the YAML before this runs): installed(). Returns false (after
    //       logging why) when a step fails
    public static function install(string $handle, \Closure $log): bool
    {
        $model = PackageModel::read(self::dir($handle));
        $applier = new ContentModelApplier($log);
        if (self::readOnlyFor((bool) Craft::$app->getConfig()->getGeneral()->allowAdminChanges, Craft::$app->getProjectConfig()->readOnly)) {
            return self::installed($handle, $applier->missing($model), $log);
        }
        if (!$applier->guard($model) || !$applier->apply($model) || !$applier->retire($model) || !SampleAssets::install($handle, $log)) {
            return false;
        }
        $presets = BaseFields::presetsService();
        $report = $presets->installComponent($handle);
        if (!$report->ok()) {
            $log('ERROR: the presets did not install: ' . json_encode($report->allErrors()));

            return false;
        }
        $log('presets: ' . json_encode($report->counts()));
        foreach ($report->items() as $item) {
            if (isset($item['reason'])) {
                $log("preset {$handle}/{$item['handle']} {$item['action']}: {$item['reason']}");
            }
        }

        return true;
    }

    // Pre:  $allowAdminChanges is the general config's; $projectConfigReadOnly is ProjectConfig::$readOnly
    // Post: returns whether a package migration must write no Project Config: admin changes off (production), or Project
    //       Config read-only. Craft's migrate command lifts readOnly while YAML changes are pending and never restores
    //       it, so during craft up's content migrations the flag alone reads false on production.
    public static function readOnlyFor(bool $allowAdminChanges, bool $projectConfigReadOnly): bool
    {
        return !$allowAdminChanges || $projectConfigReadOnly;
    }

    // Pre:  the package $handle exists; Project Config is read-only and applied; $missing are the objects of its content
    //       model the site lacks (ContentModelApplier::missing())
    // Post: writes no Project Config: returns false, logging STOP, when the YAML lacks one of the package's objects;
    //       else logs a WARNING per shipped preset the YAML lacks or holds otherwise, a part a rebuild added included (each
    //       renders as the YAML has it),
    //       installs the sample images (database rows) and returns what that returns
    public static function installed(string $handle, array $missing, \Closure $log): bool
    {
        if ($missing !== []) {
            $log('STOP: config/project lacks ' . implode(', ', $missing) . '. Deploy config/project from the environment that built this package, then run php craft up again.');

            return false;
        }
        foreach (BaseFields::presetsService()->installComponent($handle, true)->items() as $item) {
            if (in_array($item['action'] ?? null, [InstallPlanner::ADD, InstallPlanner::UPDATE, ImportNewParts::COMPLETE], true)) {
                $log("WARNING: the preset {$handle}/{$item['handle']} differs from config/project, which production keeps: deploy config/project from the environment that built this package.");
            }
        }

        return SampleAssets::install($handle, $log);
    }

    // Pre:  the package $handle exists; Project Config is writable
    // Post: removal()'s: when its content-model.json reads and the preset domain lets every preset of the package
    //       go, its presets, sample images and content model are removed, in that order, each logged; returns
    //       false, logging why, when nothing is removed (the check refuses) or a step fails (the log says what was
    //       done and what was not)
    public static function remove(string $handle, \Closure $log): bool
    {
        try {
            $model = PackageModel::read(self::dir($handle));
        } catch (\InvalidArgumentException $e) {
            $log("STOP: {$e->getMessage()} Nothing was removed.");

            return false;
        }
        $presets = BaseFields::presetsService();

        return self::removal($presets->getManager(), $handle, [
            'the sample images' => static fn (): bool => SampleAssets::remove($handle, $log),
            'the content model' => static fn (): bool => (new ContentModelApplier($log))->remove($model),
        ], $log);
    }

    // Pre:  $migrations is the site migrations directory; remove() removed the package $handle from Craft
    // Post: when the package had sample images, a removal migration that deletes them on every other environment is
    //       written there (MigrationWriter::removal()); then the package's migrations there (MigrationWriter::files())
    //       and its directory are deleted; each step logged
    public static function deleteFiles(string $handle, string $migrations, \Closure $log): void
    {
        $removal = MigrationWriter::removal($migrations, $handle, SampleAssets::uids($handle, self::dir($handle)), new \DateTimeImmutable());
        if ($removal !== null) {
            $log("wrote migrations/{$removal}: it deletes the sample images on every other environment, so commit it with the removal");
        }
        foreach (MigrationWriter::files($migrations, $handle) as $file) {
            unlink(rtrim($migrations, '/') . "/{$file}");
            $log("deleted migrations/{$file}");
        }
        $dir = self::dir($handle);
        if (is_dir($dir)) {
            $items = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
            foreach ($items as $item) {
                $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
            }
            rmdir($dir);
            $log("deleted {$dir}");
        }
    }

    // Pre:  $steps are what removes the rest of the package $handle after its presets, name => a step that returns
    //       whether it succeeded, in order
    // Post: every dependency is checked before anything is removed: when content still holds the component
    //       ($manager->componentRefusal(), whatever its PresetField holds), or $manager refuses the delete of a preset
    //       of $handle (presetRefusal(): another preset that references one of them), that refusal is logged,
    //       nothing is removed and false returned; else the presets ('the presets', removePresets()) and then $steps
    //       run as run() runs them
    public static function removal(PresetManager $manager, string $handle, array $steps, \Closure $log): bool
    {
        $content = $manager->componentRefusal($handle);
        if ($content !== null) {
            $why = implode(' ', array_column($content->errors, 'message'));
            $log(($content->usage !== null ? 'STOP: ' . lcfirst($why) : "STOP: {$handle} cannot be removed: {$why}") . ' Nothing was removed.');

            return false;
        }
        $refusal = self::presetRefusal($manager, $handle);
        if ($refusal !== null) {
            $log("{$refusal} Nothing was removed.");

            return false;
        }

        return self::run(['the presets' => static fn (): bool => self::removePresets($manager, $handle, $log)] + $steps, $log);
    }

    // Pre:  none
    // Post: returns the refusal removal() stops at, as the preset domain gives it, with its usage when content or
    //       presets use the component: content holding it (componentRefusal()), else the first of its presets whose
    //       delete is refused (deleteRefusal()); null when the package may go
    public static function refusal(PresetManager $manager, string $handle): ?WriteResult
    {
        $content = $manager->componentRefusal($handle);
        if ($content !== null) {
            return $content;
        }
        foreach ($manager->all($handle) as $preset) {
            $refusal = $manager->deleteRefusal($preset->uid);
            if ($refusal !== null) {
                return $refusal;
            }
        }

        return null;
    }

    // Pre:  $steps are name => a step that returns whether it succeeded, in order
    // Post: runs them in order until one fails, logging 'removed <name>' after each that succeeds; when one fails,
    //       the ones after it do not run, 'STOP: <name> failed; removed: <names>; not removed: <names>' is logged and
    //       false returned; else true
    public static function run(array $steps, \Closure $log): bool
    {
        $names = array_keys($steps);
        foreach ($names as $i => $name) {
            if (!$steps[$name]()) {
                $done = array_slice($names, 0, $i);
                $log(sprintf('STOP: %s failed; removed: %s; not removed: %s.', $name, $done === [] ? 'nothing' : implode(', ', $done), implode(', ', array_slice($names, $i))));

                return false;
            }
            $log("removed {$name}");
        }

        return true;
    }

    // Pre:  none
    // Post: returns the STOP line of the first preset of component $handle whose delete $manager refuses
    //       (PresetManager::deleteRefusal(): in use, read-only), or null when it lets every one go
    public static function presetRefusal(PresetManager $manager, string $handle): ?string
    {
        foreach ($manager->all($handle) as $preset) {
            $refusal = $manager->deleteRefusal($preset->uid);
            if ($refusal !== null) {
                return self::refusalLine($handle, $preset->handle, $refusal);
            }
        }

        return null;
    }

    // Pre:  none
    // Post: every preset of component $handle is deleted through $manager, each logged, and true returned;
    //       when $manager refuses the delete of any of them (presetRefusal()), it is checked before any is
    //       deleted, so nothing is deleted: 'STOP: the preset <handle>/<preset> is in use: <message>' (or
    //       'cannot be deleted: <message>') is logged and false returned
    public static function removePresets(PresetManager $manager, string $handle, \Closure $log): bool
    {
        $refusal = self::presetRefusal($manager, $handle);
        if ($refusal !== null) {
            $log($refusal);

            return false;
        }
        foreach ($manager->all($handle) as $preset) {
            $result = $manager->delete($preset->uid);
            if (!$result->ok) {
                $log(self::refusalLine($handle, $preset->handle, $result));

                return false;
            }
            $log("deleted the preset {$handle}/{$preset->handle}");
        }

        return true;
    }

    // Pre:  $result is a refused delete of preset $handle/$preset
    // Post: returns the STOP line of that refusal, with its messages
    private static function refusalLine(string $handle, string $preset, WriteResult $result): string
    {
        $why = $result->usage !== null ? 'is in use' : 'cannot be deleted';

        return "STOP: the preset {$handle}/{$preset} {$why}: " . implode(' ', array_column($result->errors, 'message'));
    }
}
