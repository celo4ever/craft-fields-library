<?php

namespace celo4ever\fieldslibrary\forms;

// The forms plugins Fields Library adapts, each through its own adapter (docs/internal/integrations/FORMS-PLUGINS.md §18.5): the
// one list the core reads, so supporting another plugin takes its adapter's files and one line here, and no core change.
/** @internal */
final class Adapters
{
    /** @var list<class-string<FormProvider>> in the order the site prefers them when several are enabled */
    public const PROVIDERS = [FormieProvider::class];
}
