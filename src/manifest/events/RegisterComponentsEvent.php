<?php

namespace celo4ever\fieldslibrary\manifest\events;

use yii\base\Event;

/**
 * Triggered by services\Components (EVENT_REGISTER_COMPONENTS) while it assembles the component list,
 * after the plugin's and the site's components were discovered. Append, don't replace:
 *
 * ```php
 * Event::on(Components::class, Components::EVENT_REGISTER_COMPONENTS, function (RegisterComponentsEvent $event) {
 *     $event->dirs[] = __DIR__ . '/components/pricing-table';   // a directory holding component.php
 *     $event->fragments[] = PriceFragment::class;               // a manifest\Fragment implementation
 * });
 * ```
 */
class RegisterComponentsEvent extends Event
{
    /** @var string[] component directories, in precedence order (a later directory name overrides an earlier one) */
    public array $dirs = [];

    /** @var string[] extra manifest\Fragment class names; one whose name() matches a built-in replaces it */
    public array $fragments = [];
}
