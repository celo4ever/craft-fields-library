<?php

namespace celo4ever\fieldslibrary\figma\extract;

/**
 * A Figma file's webhooks (docs/figma/ASSEMBLY-LINE.md §13): Figma posts an event to an endpoint when it happens in
 * the file, so the line syncs without a person asking. RestFigmaSource is the REST API's (v2); a test gives it a
 * recorded HandlerStack. Its calls mirror the REST endpoints they stand for; each throws FigmaRefusal when Figma
 * answers an error status (a 403 naming the scope), \RuntimeException on any other failure.
 *
 * @internal
 */
interface FigmaWebhooks
{
    // Pre:  none
    // Post: returns the file's webhooks as GET /v2/webhooks?context=file&context_id=<fileKey> lists them (scope
    //       webhooks:read): each {id, event_type, status (ACTIVE, PAUSED), endpoint, description, …}
    public function webhooks(string $fileKey): array;

    // Pre:  $event is a Figma webhook event type; $endpoint an absolute https URL; $passcode at most 100 characters;
    //       $description at most 140
    // Post: creates an active webhook of the file (POST /v2/webhooks, scope webhooks:write), which Figma confirms
    //       with a PING to $endpoint; returns it as webhooks() lists one
    public function createWebhook(string $fileKey, string $event, string $endpoint, string $passcode, string $description): array;

    // Pre:  $id is a webhook of the file; $changes holds some of endpoint, passcode, status (ACTIVE, PAUSED)
    // Post: changes them (PUT /v2/webhooks/<id>, scope webhooks:write); returns the webhook as Figma keeps it
    public function updateWebhook(string $fileKey, string $id, array $changes): array;

    // Pre:  $id is a webhook of the file
    // Post: deletes it for good (DELETE /v2/webhooks/<id>, scope webhooks:write)
    public function deleteWebhook(string $fileKey, string $id): void;

    // Pre:  $id is a webhook of the file
    // Post: returns what Figma sent it in the last week (GET /v2/webhooks/<id>/requests, scope webhooks:read): each
    //       {webhook_id, request_info {id, endpoint, payload, sent_at}, response_info {status, received_at} or null,
    //       error_msg}
    public function webhookRequests(string $fileKey, string $id): array;
}
