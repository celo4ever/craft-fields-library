<?php

namespace celo4ever\fieldslibrary\figma\sync;

use celo4ever\fieldslibrary\figma\build\ImportCatalog;
use celo4ever\fieldslibrary\figma\extract\FigmaWebhooks;

/**
 * The import line's Figma webhooks (docs/figma/ASSEMBLY-LINE.md §13): on a Figma file the site imports from, one
 * webhook per event that can move a station (EVENTS), each posting to the site's receiver
 * (controllers\WebhooksController), which syncs the file as «Check Figma» does. The line's webhooks are told from the
 * file's others by their description, and the passcode Figma sends back with every event derives from the site's
 * security key, so the site stores nothing. Pure over its FigmaWebhooks.
 *
 * @internal
 */
final class Webhooks
{
    // A set's Dev Mode status changed (at once), and the file was edited (within 30 minutes, Figma says), when a set's
    // fingerprint may have changed. Figma sends no event when a comment is resolved, the one thing the line
    // reads of comments, so it takes no FILE_COMMENT: the next sync reads the resolutions.
    public const EVENTS = ['DEV_MODE_STATUS_UPDATE', 'FILE_UPDATE'];

    public const DESCRIPTION = 'Fields Library import line';

    // The receiver's action route (controllers\WebhooksController::actionFigma()).
    public const ROUTE = 'fields-library/webhooks/figma';

    // Pre:  $passcode is passcode() of the site's security key
    // Post: the webhooks are managed through $figma
    public function __construct(private readonly FigmaWebhooks $figma, private readonly string $passcode)
    {
    }

    // Pre:  $securityKey is the site's security key
    // Post: returns the passcode of the site's webhooks: 64 hexadecimal characters, the same for the same key and
    //       revealing nothing of it
    public static function passcode(string $securityKey): string
    {
        return hash_hmac('sha256', 'fields-library/figma-webhooks', $securityKey);
    }

    // Pre:  $payload is the JSON object a webhook posted
    // Post: returns whether it carries $passcode, compared in constant time
    public static function accepts(array $payload, string $passcode): bool
    {
        $sent = $payload['passcode'] ?? null;

        return is_string($sent) && hash_equals($passcode, $sent);
    }

    // Pre:  $payload is an accepted event
    // Post: returns the file to sync: the file_key of an event of EVENTS, when it is a file key; null for any other
    //       (the PING Figma sends a webhook it creates)
    public static function fileOf(array $payload): ?string
    {
        $fileKey = $payload['file_key'] ?? null;

        return in_array($payload['event_type'] ?? null, self::EVENTS, true) && is_string($fileKey) && preg_match('/^' . ImportCatalog::FILE_KEY_PATTERN . '$/D', $fileKey) === 1 ? $fileKey : null;
    }

    // Pre:  none
    // Post: returns {ours, others}: the line's webhooks of file $fileKey, each {id, event, status, endpoint, last},
    //       last the newest request Figma sent it in the last week ({event, sentAt, status: the HTTP status the site
    //       answered or null, error}) or null; and how many other webhooks the file has
    public function report(string $fileKey): array
    {
        $all = $this->figma->webhooks($fileKey);
        $ours = [];
        foreach (self::ours($all) as $webhook) {
            $id = (string) $webhook['id'];
            $ours[] = ['id' => $id, 'event' => (string) ($webhook['event_type'] ?? ''), 'status' => (string) ($webhook['status'] ?? ''), 'endpoint' => (string) ($webhook['endpoint'] ?? ''), 'last' => self::last($this->figma->webhookRequests($fileKey, $id))];
        }

        return ['ours' => $ours, 'others' => count($all) - count($ours)];
    }

    // Pre:  $endpoint is the receiver's absolute https URL
    // Post: every event of EVENTS has an active webhook of the line on file $fileKey posting to $endpoint with the
    //       site's passcode: one created where the line had none, else each of the line's changed; the file's other
    //       webhooks are left alone. Returns what was done, each {event, id, action (created, pointed), was: the
    //       endpoint a pointed webhook posted to before when it was another, else null}
    public function point(string $fileKey, string $endpoint): array
    {
        $ours = self::ours($this->figma->webhooks($fileKey));
        $done = [];
        foreach (self::EVENTS as $event) {
            $mine = array_values(array_filter($ours, static fn (array $webhook): bool => ($webhook['event_type'] ?? null) === $event));
            if ($mine === []) {
                $created = $this->figma->createWebhook($fileKey, $event, $endpoint, $this->passcode, self::DESCRIPTION);
                $done[] = ['event' => $event, 'id' => (string) ($created['id'] ?? ''), 'action' => 'created', 'was' => null];
                continue;
            }
            foreach ($mine as $webhook) {
                $this->figma->updateWebhook($fileKey, (string) $webhook['id'], ['endpoint' => $endpoint, 'passcode' => $this->passcode, 'status' => 'ACTIVE']);
                $was = (string) ($webhook['endpoint'] ?? '');
                $done[] = ['event' => $event, 'id' => (string) $webhook['id'], 'action' => 'pointed', 'was' => $was === $endpoint ? null : $was];
            }
        }

        return $done;
    }

    // Pre:  none
    // Post: the line's active webhooks of file $fileKey are paused, so Figma sends them nothing until point() again;
    //       returns those paused, each {event, id}
    public function pause(string $fileKey): array
    {
        $paused = [];
        foreach (self::ours($this->figma->webhooks($fileKey)) as $webhook) {
            if (($webhook['status'] ?? null) !== 'PAUSED') {
                $this->figma->updateWebhook($fileKey, (string) $webhook['id'], ['status' => 'PAUSED']);
                $paused[] = ['event' => (string) ($webhook['event_type'] ?? ''), 'id' => (string) $webhook['id']];
            }
        }

        return $paused;
    }

    // Pre:  none
    // Post: the line's webhooks of file $fileKey are deleted; returns them, each {event, id}
    public function remove(string $fileKey): array
    {
        $removed = [];
        foreach (self::ours($this->figma->webhooks($fileKey)) as $webhook) {
            $this->figma->deleteWebhook($fileKey, (string) $webhook['id']);
            $removed[] = ['event' => (string) ($webhook['event_type'] ?? ''), 'id' => (string) $webhook['id']];
        }

        return $removed;
    }

    // Pre:  $webhooks are a file's, as FigmaWebhooks::webhooks() lists them
    // Post: returns the line's among them (DESCRIPTION), with an id, in order
    private static function ours(array $webhooks): array
    {
        return array_values(array_filter($webhooks, static fn (array $webhook): bool => ($webhook['description'] ?? null) === self::DESCRIPTION && (is_string($webhook['id'] ?? null) || is_int($webhook['id'] ?? null))));
    }

    // Pre:  $requests are a webhook's, as FigmaWebhooks::webhookRequests() lists them
    // Post: returns the newest by its sent time, as {event, sentAt, status, error}, or null when there is none
    private static function last(array $requests): ?array
    {
        $last = null;
        foreach ($requests as $request) {
            $sentAt = (string) ($request['request_info']['sent_at'] ?? '');
            if ($last === null || strcmp($sentAt, $last['sentAt']) > 0) {
                $status = $request['response_info']['status'] ?? null;
                $last = [
                    'event' => (string) ($request['request_info']['payload']['event_type'] ?? ''),
                    'sentAt' => $sentAt,
                    'status' => is_numeric($status) ? (int) $status : null,
                    'error' => is_string($request['error_msg'] ?? null) && $request['error_msg'] !== '' ? $request['error_msg'] : null,
                ];
            }
        }

        return $last;
    }
}
