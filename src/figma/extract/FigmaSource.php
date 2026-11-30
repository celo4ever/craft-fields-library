<?php

namespace celo4ever\fieldslibrary\figma\extract;

/**
 * Where Extract reads Figma from. The REST API is the source of v1 (RestFigmaSource); a test passes a
 * fixture source, and the CP version may add others. Its calls mirror the REST endpoints they stand for.
 *
 * @internal
 */
interface FigmaSource
{
    // Pre:  $ids are node ids of the file ('220:4217')
    // Post: returns the decoded GET /v1/files/<fileKey>/nodes?ids=… payload: {name, lastModified, version,
    //       nodes: {<id>: {document, components, componentSets, styles}}}; throws \RuntimeException on failure
    public function nodes(string $fileKey, array $ids): array;

    // Pre:  $ids are node ids of the file; $scale is the PNG scale (1 = one pixel per CSS pixel)
    // Post: returns id => PNG bytes for every id Figma rendered; throws \RuntimeException on failure
    public function images(string $fileKey, array $ids, float $scale): array;

    // Pre:  $ids are node ids of the file (an icon component's, C15)
    // Post: returns id => the node's SVG markup for every id Figma rendered (GET /v1/images/<fileKey>?format=svg),
    //       its texts outlined; throws \RuntimeException on failure
    public function svgs(string $fileKey, array $ids): array;

    // Pre:  $refs are image fill refs of the file (a paint's imageRef)
    // Post: returns ref => the image's bytes, as uploaded to Figma, for every ref the file has (GET
    //       /v1/files/<fileKey>/images); throws \RuntimeException on failure
    public function fills(string $fileKey, array $refs): array;

    // Pre:  $depth >= 1 (1: the pages; 2: and their top-level nodes; 3: and those nodes' children)
    // Post: returns the decoded GET /v1/files/<fileKey>?depth=<depth> payload: {name, lastModified, version,
    //       document (its nodes to that depth, each with its devStatus when Figma has one), components,
    //       componentSets}; throws \RuntimeException on failure, naming the file
    public function file(string $fileKey, int $depth): array;
}
