<?php

namespace celo4ever\fieldslibrary\manifest;

// A reusable subtree of a component manifest (docs/specs/P2-CONTRACTS.md §1.3). A manifest uses one as a
// node (`['use' => '<name>', 'id' => '<useId>', ...params]`) or as a prop (`['use' => '<name>',
// 'source' => '<path>', ...params]`); ManifestLoader calls expand() in both cases and takes the nodes
// and toggles for a node use, the props for a prop use.
//
// Everything a fragment returns is namespaced under the use id: its root node or prop (if any) is
// '<useId>' itself and every other one is '<useId>.<localId>'. Returned nodes and props are raw specs
// that the loader normalizes and validates like hand-written ones; prop sources are relative to the
// prop use's 'source' (null = the base path itself).
/** @internal */
interface Fragment
{
    // Pre:  none
    // Post: returns the fragment name a manifest refers to in 'use', e.g. 'heading'
    public static function name(): string;

    // Pre:  none
    // Post: returns every parameter the fragment accepts with its default value; the loader rejects any
    //       other key and requires a given value to have the default's type (bool, string, int, array),
    //       except for null defaults, which the fragment checks itself in expand()
    public static function params(): array;

    // Pre:  $id matches ManifestLoader::NODE_ID; $params holds every key of params(), defaults merged in
    // Post: returns ['nodes' => list<node spec>, 'toggles' => array<name, toggle spec>,
    //       'props' => array<key, prop spec>] and optionally 'serverNodes' => list<node id> (nodes whose markup
    //       depends on their own compiled classes, joined to the manifest's editor.serverNodes), 'previewStates'
    //       => list<preview state> (joined to the manifest's editor.previewStates) and 'states' => runtime state =>
    //       list<node id> (the nodes the runtime marks in that state, joined to the manifest's editor.states), with
    //       every node id and prop key equal to $id or prefixed '$id.'; throws InvalidParamException naming the
    //       offending parameter
    public static function expand(string $id, array $params): array;
}
