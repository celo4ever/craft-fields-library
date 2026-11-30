<?php

namespace celo4ever\fieldslibrary\render;

// A named site-mode resolver for a list prop (manifest prop 'resolver'), such as 'entries'. It returns the
// elements; the PropResolver turns them into ItemViews with the list's sub-props.
/** @internal */
interface ListResolver
{
    // Pre:  $prop is the normalized list prop; $with lists eager-loading paths its sub-props need
    // Post: returns the list's elements, in display order
    public function resolve(SiteReader $reader, object $source, array $prop, array $with): array;
}
