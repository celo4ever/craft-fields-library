<?php

namespace celo4ever\fieldslibrary\figma\extract;

/**
 * A Figma file's Dev resources (docs/figma/ASSEMBLY-LINE.md §4): the links Dev Mode shows on a node, where the line
 * links a component set to its review page in the CMS once a person gives its import the Ok
 * (line\channels\DevResourceLink). RestFigmaSource is the REST API's; a test gives it a recorded HandlerStack. Its
 * calls mirror the REST endpoints they stand for; each throws FigmaRefusal when Figma answers an error status (a
 * 403 naming the scope), \RuntimeException on any other failure.
 *
 * @internal
 */
interface FigmaDevResources
{
    // Pre:  $nodeId is a node of the file
    // Post: returns the node's Dev resources as GET /v1/files/<fileKey>/dev_resources?node_ids=<nodeId> lists them
    //       (scope file_dev_resources:read): each {id, name, url, file_key, node_id}
    public function devResources(string $fileKey, string $nodeId): array;

    // Pre:  $nodeId is a node of the file; $url an absolute URL
    // Post: adds the Dev resource {name, url} to the node (POST /v1/dev_resources, scope file_dev_resources:write);
    //       returns its id; throws \RuntimeException with Figma's reason when it answers without creating it (the
    //       node holds 10 already, or one of the same URL)
    public function postDevResource(string $fileKey, string $nodeId, string $name, string $url): string;

    // Pre:  $id is a Dev resource of the file
    // Post: deletes it (DELETE /v1/files/<fileKey>/dev_resources/<id>, scope file_dev_resources:write)
    public function deleteDevResource(string $fileKey, string $id): void;
}
