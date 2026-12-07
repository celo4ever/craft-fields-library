<?php

namespace celo4ever\fieldslibrary\figma;

use Craft;
use celo4ever\fieldslibrary\BaseFields;
use celo4ever\fieldslibrary\figma\build\ImportCatalog;
use celo4ever\fieldslibrary\line\ItemRef;
use celo4ever\fieldslibrary\line\Line;
use celo4ever\fieldslibrary\line\channels\DevResourceLink;
use celo4ever\fieldslibrary\packages\PackageInstaller;
use celo4ever\fieldslibrary\presets\PresetManager;

// Removing an imported component as figma/remove does, and the CP's Imports pages with it (one component, or every
// component of a Figma file): the preset domain checks first, then its presets, sample images and content model go
// (PackageInstaller::remove()), its review leaves the line and its set's link leaves Figma unless another import of the
// same set keeps them, and last its package folder and import migrations (PackageInstaller::deleteFiles(), which writes
// the migration that deletes its sample images in the other environments).
/** @internal */
final class ImportRemoval
{
    // Pre:  $catalog is the site's imports; $packageDir maps a handle to its package directory; $remove removes a
    //       package's Craft objects (PackageInstaller::remove()); $forgetItem takes an import's item off the line and
    //       returns its counts {items, problems, events}, or null without the line's tables; $unlink takes the set's
    //       link to its review page out of Figma and returns why it could not, or null; $deleteFiles removes the package
    //       folder and its migrations
    // Post: the removal is ready; nothing is read or written yet
    public function __construct(
        private readonly PresetManager $manager,
        private readonly ImportCatalog $catalog,
        private readonly \Closure $packageDir,
        private readonly \Closure $remove,
        private readonly \Closure $forgetItem,
        private readonly \Closure $unlink,
        private readonly \Closure $deleteFiles,
    ) {
    }

    // Pre:  the Craft application is bootstrapped with the plugin installed
    // Post: returns the removal over the site: its presets, its imports, the line and Figma's Dev resources
    public static function craft(): self
    {
        return new self(
            BaseFields::presetsService()->getManager(),
            BaseFields::componentsService()->getImports(),
            static fn (string $handle): string => PackageInstaller::dir($handle),
            static fn (string $handle, \Closure $log): bool => PackageInstaller::remove($handle, $log),
            static fn (string $handle, array $source): ?array => Line::available() ? Line::craft()->forgetItem(ItemRef::ofImport($handle, $source)) : null,
            static fn (array $source): ?string => DevResourceLink::craft()?->unlink($source['fileKey'], $source['nodeId']),
            static fn (string $handle, \Closure $log) => PackageInstaller::deleteFiles($handle, (string) Craft::getAlias('@root/migrations'), $log),
        );
    }

    // Pre:  none
    // Post: returns whether $handle is an imported component: its package holds an import's lock
    public function isImport(string $handle): bool
    {
        return preg_match('/^[a-z0-9-]+$/D', $handle) === 1 && is_file(($this->packageDir)($handle) . '/' . ImportCatalog::LOCK);
    }

    // Pre:  none
    // Post: returns the handles of the components imported from Figma file $fileKey, sorted
    public function handlesOf(string $fileKey): array
    {
        return array_column($this->catalog->import($fileKey)['components'] ?? [], 'handle');
    }

    // Pre:  none
    // Post: returns handle => the preset domain's refusal (PackageInstaller::refusal(), with its usage) for each of
    //       $handles that may not go; [] when every one may
    public function refusals(array $handles): array
    {
        $refusals = [];
        foreach ($handles as $handle) {
            $refusal = PackageInstaller::refusal($this->manager, $handle);
            if ($refusal !== null) {
                $refusals[$handle] = $refusal;
            }
        }

        return $refusals;
    }

    // Pre:  $handle is an imported component (isImport())
    // Post: figma/remove's steps run, each reported through $log and what is left behind through $warn: when
    //       PackageInstaller::remove() refuses or a step fails, nothing more runs and false is returned, the package
    //       and its migrations kept so it can run again; else its review leaves the line and its set's link leaves
    //       Figma unless another import of the same set keeps them (ImportCatalog::sharing()), then its package folder
    //       and migrations go, and true is returned
    public function remove(string $handle, \Closure $log, \Closure $warn): bool
    {
        $source = $this->catalog->sourceOf($handle);
        $sharing = $this->catalog->sharing($handle);
        if (!($this->remove)($handle, $log)) {
            return false;
        }
        if ($sharing !== []) {
            $log('its review stays on the line: ' . implode(', ', $sharing) . ' import the same Figma set');
        } elseif ($source !== null) {
            // Its review on the line belonged to the import: a set imported again starts at To check.
            try {
                $forgot = ($this->forgetItem)($handle, $source);
                if (($forgot['items'] ?? 0) > 0) {
                    $log('forgot its review on the line (' . self::count($forgot['problems'], 'problem') . ', ' . self::count($forgot['events'], 'event') . ')');
                }
            } catch (\Throwable $e) {
                $warn("its review is left on the line: {$e->getMessage()}");
            }
        }
        // The set's link to the review page would lead nowhere once the package is gone.
        $reason = $source === null || $sharing !== [] ? null : ($this->unlink)($source);
        if ($reason !== null) {
            $warn("the set's link to its review page is left in Figma: {$reason}");
        }
        ($this->deleteFiles)($handle, $log);

        return true;
    }

    // Pre:  $n is a count, $noun singular
    // Post: returns «1 item», «2 items»
    private static function count(int $n, string $noun): string
    {
        return "{$n} {$noun}" . ($n === 1 ? '' : 's');
    }
}
