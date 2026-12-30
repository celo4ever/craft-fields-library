<?php

namespace celo4ever\fieldslibrary\services;

use Craft;
use craft\base\Component;
use craft\elements\Entry;
use craft\helpers\StringHelper;
use celo4ever\fieldslibrary\BaseFields;
use celo4ever\fieldslibrary\presets\BatchReport;
use celo4ever\fieldslibrary\presets\CraftConfigStore;
use celo4ever\fieldslibrary\presets\Preset;
use celo4ever\fieldslibrary\presets\PresetExport;
use celo4ever\fieldslibrary\render\RenderEngine;
use celo4ever\fieldslibrary\templates\PageContext;
use celo4ever\fieldslibrary\templates\Template;
use celo4ever\fieldslibrary\templates\TemplateManager;
use celo4ever\fieldslibrary\templates\TemplateSlots;
use celo4ever\fieldslibrary\licence\DesignAccess;

/**
 * The page templates (docs/specs/PAGE-TEMPLATES.md §4.1): the plugin component that builds templates\TemplateManager
 * over Craft's Project Config, allowAdminChanges and the stored presets and components.
 *
 * @internal
 */
class Templates extends Component
{
    public const SERVICE_ID = 'templates';

    private ?TemplateManager $manager = null;

    // Pre:  none
    // Post: the service answers through $manager instead of the Craft-backed one (tests)
    public function useManager(TemplateManager $manager): void
    {
        $this->manager = $manager;
    }

    // Pre:  outside tests, the plugin is installed
    // Post: returns the manager, built once over CraftConfigStore, allowAdminChanges, the presets service's presets
    //       and the engine of each component in its catalog, unless useManager() gave one
    public function getManager(): TemplateManager
    {
        return $this->manager ??= new TemplateManager(
            new CraftConfigStore(),
            static fn (): bool => DesignAccess::allowed(),
            static fn (string $uid): ?Preset => BaseFields::presetsService()->getByUid($uid),
            static function (string $component): ?string {
                $view = BaseFields::presetsService()->getCatalog()->component($component);

                return $view === null ? null : (string) ($view->definition()->craft()['engine'] ?? '');
            },
            static fn (): string => StringHelper::UUID(),
            static fn (string $uid): array => PageLinks::linkedTitles($uid),
            static fn (Template $old, Template $new): ?string => PageLinks::changeRefusal($old, $new),
            static fn (Template $old, Template $new): array => PageLinks::changeWarnings($old, $new),
        );
    }

    // Pre:  none
    // Post: returns every stored template (templates\Template), by sortOrder, then name
    public function all(): array
    {
        return $this->getManager()->all();
    }

    // Pre:  Craft is booted
    // Post: returns the resolver of linked pages' slot values over the stored templates (PAGE-TEMPLATES.md §4.6), each
    //       template read once per resolver
    public function slots(): TemplateSlots
    {
        return new TemplateSlots(fn (string $uid): ?Template => $this->getManager()->byUid($uid));
    }

    // Pre:  Craft is booted; $engine is the request's render engine
    // Post: returns the page contexts over $engine: the stored templates, and the canonical page entries of the current
    //       site the current user may view (Elements::canView())
    public function pageContext(RenderEngine $engine): PageContext
    {
        return new PageContext(
            $engine,
            fn (string $uid): ?Template => $this->getManager()->byUid($uid),
            static function (int $id): ?object {
                $entry = Entry::find()->id($id)->status(null)->drafts(false)->revisions(false)->one();
                $user = Craft::$app->getUser()->getIdentity();

                return $entry instanceof Entry && $user !== null && Craft::$app->getElements()->canView($entry, $user) ? $entry : null;
            },
        );
    }

    // Pre:  Craft is booted
    // Post: returns the template file (TemplateManager::export()) of the template $uid names, else of every template,
    //       with the presets they use, named after the site and stamped now (UTC); null when $uid names no template
    public function export(?string $uid = null): ?array
    {
        $presets = BaseFields::presetsService();

        return $this->getManager()->export($uid, static fn (array $uids): array => PresetExport::of(
            array_values(array_filter(array_map($presets->getByUid(...), $uids))),
            $presets->getByUid(...),
            Craft::$app->getSystemName(),
            gmdate('Y-m-d\\TH:i:s\\Z'),
            BaseFields::instance()->schemaVersion,
        ));
    }

    // Pre:  $file is a decoded template file
    // Post: returns TemplateManager::import()'s report, the presets imported by the presets service
    public function import(mixed $file, bool $dryRun = false): BatchReport
    {
        $presets = BaseFields::presetsService();

        return $this->getManager()->import($file, static fn (mixed $payload, bool $dry): BatchReport => $presets->import($payload, $dry), $dryRun);
    }
}
