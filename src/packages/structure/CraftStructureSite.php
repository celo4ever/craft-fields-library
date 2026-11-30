<?php

namespace celo4ever\fieldslibrary\packages\structure;

use Craft;
use craft\helpers\App;
use celo4ever\fieldslibrary\BaseFields;
use celo4ever\fieldslibrary\figma\verify\PreviewRenderer;
use celo4ever\fieldslibrary\manifest\ManifestLoader;
use celo4ever\fieldslibrary\packages\ContentModelApplier;
use celo4ever\fieldslibrary\packages\PackageValidator;
use celo4ever\fieldslibrary\presets\Preset;
use celo4ever\fieldslibrary\render\RenderEngine;
use celo4ever\fieldslibrary\services\Usage;

/**
 * Craft's StructureSite, and the StructureApi it serves: the current user's admin and elevated session, devMode, the
 * site's components and Craft's objects.
 *
 * @internal
 */
final class CraftStructureSite implements StructureSite
{
    public function lock(string $name): bool
    {
        return Craft::$app->getMutex()->acquire($name, 10);
    }

    public function unlock(string $name): void
    {
        Craft::$app->getMutex()->release($name);
    }

    public function isAdmin(): bool
    {
        return (bool) Craft::$app->getUser()->getIsAdmin();
    }

    public function devMode(): bool
    {
        return App::devMode();
    }

    public function elevated(): bool
    {
        $user = Craft::$app->getUser();

        return $user instanceof \craft\web\User && $user->getHasElevatedSession();
    }

    public function has(string $handle): bool
    {
        return BaseFields::componentsService()->getLibrary()->has($handle);
    }

    public function conflicts(array $model): array
    {
        return (new ContentModelApplier())->conflicts($model);
    }

    public function holders(array $layoutUids, array $listFieldUids, array $entryTypeUids = []): array
    {
        return Usage::contentHolders($layoutUids, $listFieldUids, $entryTypeUids);
    }

    public function removedHolders(array $model): array
    {
        return (new ContentModelApplier())->removedHolders($model);
    }

    public function presets(string $component): array
    {
        return BaseFields::presetsService()->getAll($component);
    }

    public function savePreset(Preset $preset): array
    {
        $result = BaseFields::presetsService()->save($preset);

        return $result->ok ? [] : array_map(static fn (array $error): string => (string) ($error['message'] ?? $error['code'] ?? ''), $result->errors);
    }

    public function reload(): void
    {
        BaseFields::presetsService()->reload();
    }

    public function installPresets(string $handle): array
    {
        $presets = BaseFields::presetsService();
        $presets->reload();
        $report = $presets->installComponent($handle);

        return $report->ok() ? [] : array_map(static fn (mixed $error): string => is_array($error) ? (string) ($error['message'] ?? json_encode($error)) : (string) $error, $report->allErrors());
    }

    public function check(string $dir): array
    {
        $components = BaseFields::componentsService();
        $render = static function (string $variant, array $settings) use ($dir): void {
            PreviewRenderer::engineFor(basename($dir), $dir)->renderPreset(basename($dir), null, ['mode' => RenderEngine::MODE_PREVIEW, 'variant' => $variant, 'settings' => $settings]);
        };

        return (new PackageValidator($components->getRegistry(), new ManifestLoader(), $render))->check($dir);
    }

    // Pre:  the plugin is installed
    // Post: returns the API over this site: drafts under storage/runtime/fields-library/structure, the site's components
    //       folder and its migrations folder
    public static function api(): StructureApi
    {
        $components = BaseFields::componentsService();
        $preview = new StructurePreview(
            (string) Craft::getAlias('@storage/runtime/fields-library/structure'),
            $components->getRegistry(),
            static fn (string $handle, string $dir): RenderEngine => PreviewRenderer::engineFor($handle, $dir),
        );

        return new StructureApi(new self(), $preview, $components->getRegistry(), rtrim((string) Craft::getAlias($components->siteComponentsPath), '/'), (string) Craft::getAlias('@root/migrations'), static fn (): \DateTimeImmutable => new \DateTimeImmutable());
    }
}
