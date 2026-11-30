<?php

namespace celo4ever\fieldslibrary\services;

use Craft;
use celo4ever\fieldslibrary\forms\Adapters;
use celo4ever\fieldslibrary\forms\FormProvider;
use yii\base\Component;

// The site's forms plugin, if any (docs/internal/integrations/FORMS-PLUGINS.md §18.5): the adapter of the first enabled plugin
// of forms\Adapters, else none, and the site works without it (a form block renders no form, its field says what is
// missing).
/**
 * @property-read FormProvider|null $provider
 * @internal
 */
class Forms extends Component
{
    public const SERVICE_ID = 'forms';

    private ?FormProvider $provider = null;

    private bool $resolved = false;

    // Pre:  none
    // Post: returns the adapter of the first enabled forms plugin, or null when none is enabled; looked up once
    public function getProvider(): ?FormProvider
    {
        if (!$this->resolved) {
            foreach (Adapters::PROVIDERS as $class) {
                if (Craft::$app->getPlugins()->isPluginEnabled($class::plugin())) {
                    $this->provider = new $class();
                    break;
                }
            }
            $this->resolved = true;
        }

        return $this->provider;
    }

    // Pre:  none
    // Post: returns the names of the forms plugins Fields Library adapts, for a person
    public static function supported(): array
    {
        return array_map(static fn (string $class): string => $class::name(), Adapters::PROVIDERS);
    }

    // Pre:  none
    // Post: getProvider() returns $provider from now on (tests)
    public function useProvider(?FormProvider $provider): void
    {
        $this->provider = $provider;
        $this->resolved = true;
    }
}
