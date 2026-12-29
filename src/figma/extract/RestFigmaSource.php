<?php

namespace celo4ever\fieldslibrary\figma\extract;

use Craft;
use craft\helpers\App;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\BadResponseException;
use GuzzleHttp\HandlerStack;
use Psr\Http\Message\ResponseInterface;

/**
 * The Figma REST API (https://api.figma.com/v1) with the personal access token FIGMA_TOKEN from the site
 * environment (docs/internal/figma/PLAN.md D8): a file's content (scope file_content:read) and, for the import line, its
 * comments (file_comments:read, file_comments:write), Dev resources (file_dev_resources:read,
 * file_dev_resources:write; docs/figma/ASSEMBLY-LINE.md §4) and webhooks (webhooks:read, webhooks:write, on the v2
 * API; §13). The token is sent as a header and never logged or written. A refusal names the file and what to check
 * (refusal(), thrown as a FigmaRefusal).
 *
 * @internal
 */
final class RestFigmaSource implements FigmaSource, FigmaComments, FigmaDevResources, FigmaWebhooks
{
    private const BASE = 'https://api.figma.com/v1';

    private const BASE_V2 = 'https://api.figma.com/v2';

    // The most of an API answer the source decodes: decoding JSON takes about ten times its size in memory, so a
    // larger answer is refused undecoded (FigmaTooLarge), within what a 256 MB web worker holds beside Craft. Measured
    // on 2026-11-20: the largest fixture's set alone (Ilumnia · Pricing, 516 nodes) answers 0.88 MB, 8 MB decoded;
    // the Home file's listing 0.83 MB and its 20 sets together 0.94 MB.
    public const MAX_BODY_BYTES = 16 * 1024 * 1024;

    // The most of a nodes answer a sync decodes (forSync()): it also takes each set's fingerprint, which peaks at
    // about 21 times the answer (measured on 2026-11-20 on Pricing's 0.88 MB: 8.7 times to decode it, 20.8 with its
    // fingerprint), so the answer stays within a 256 MB web worker beside Craft (the webhook receiver, «Check Figma»).
    public const SYNC_NODES_BYTES = 8 * 1024 * 1024;

    // The most of an error answer read for its message: Figma's are a line of JSON.
    private const MAX_ERROR_BYTES = 64 * 1024;

    // The most of a downloaded asset (rendered PNG, SVG icon, image fill) read at once.
    public const MAX_DOWNLOAD_BYTES = self::MAX_BODY_BYTES;

    // The scopes of the calls (docs/figma/ASSEMBLY-LINE.md §4): every read of a file's content, the comments' read
    // and a comment's post, the Dev resources' read and their post and delete, the webhooks' read and their changes.
    public const SCOPE_CONTENT = 'file_content:read';

    public const SCOPE_COMMENTS_READ = 'file_comments:read';

    public const SCOPE_COMMENTS_WRITE = 'file_comments:write';

    public const SCOPE_DEV_RESOURCES_READ = 'file_dev_resources:read';

    public const SCOPE_DEV_RESOURCES_WRITE = 'file_dev_resources:write';

    public const SCOPE_WEBHOOKS_READ = 'webhooks:read';

    public const SCOPE_WEBHOOKS_WRITE = 'webhooks:write';

    private readonly Client $client;

    // Image URLs point at Figma's image host, not the API: they are fetched without the token.
    private readonly Client $downloads;

    // The most of a nodes answer this source decodes: MAX_BODY_BYTES, or SYNC_NODES_BYTES for forSync().
    private readonly int $maxNodesBytes;

    // Pre:  none
    // Post: returns whether FIGMA_TOKEN is set, the token itself never leaving this class
    public static function configured(): bool
    {
        $token = App::env('FIGMA_TOKEN');

        return is_string($token) && $token !== '';
    }

    // Pre:  $handler, when given, carries every request instead of Craft's HTTP client (a test's recorded responses);
    //       $maxNodesBytes caps its nodes answers, never above MAX_BODY_BYTES
    // Post: the source is ready; throws \RuntimeException when FIGMA_TOKEN is not set
    public function __construct(?string $token = null, ?HandlerStack $handler = null, int $maxNodesBytes = self::MAX_BODY_BYTES)
    {
        $this->maxNodesBytes = min($maxNodesBytes, self::MAX_BODY_BYTES);
        $token ??= App::env('FIGMA_TOKEN');
        if (!is_string($token) || $token === '') {
            throw new \RuntimeException('FIGMA_TOKEN is not set: add a Figma personal access token to the site .env, with the scope file_content:read (and file_comments:read and file_comments:write for the import line\'s Figma comments, file_dev_resources:read and file_dev_resources:write for its link on Ok, webhooks:read and webhooks:write for Figma\'s webhooks).');
        }
        // The token rides on every API request, and a redirect to another host would carry it there: Figma's API
        // answers where it is asked, so no redirect is followed.
        $api = ['headers' => ['X-Figma-Token' => $token], 'timeout' => 60, 'allow_redirects' => false];
        $download = ['timeout' => 60, 'allow_redirects' => false];
        $this->client = $handler === null ? Craft::createGuzzleClient($api) : new Client($api + ['handler' => $handler]);
        $this->downloads = $handler === null ? Craft::createGuzzleClient($download) : new Client($download + ['handler' => $handler]);
    }

    // Pre:  as the constructor
    // Post: returns the source a sync reads Figma through: its nodes answers capped at SYNC_NODES_BYTES
    public static function forSync(?string $token = null, ?HandlerStack $handler = null): self
    {
        return new self($token, $handler, self::SYNC_NODES_BYTES);
    }

    // Pre:  as FigmaSource::nodes()
    // Post: as FigmaSource::nodes(), with geometry=paths: only then does REST give each layer its
    //       relativeTransform (a flip), and SnapshotBuilder keeps nothing else of the geometry; throws FigmaTooLarge
    //       for an answer longer than the source's nodes cap (MAX_BODY_BYTES, SYNC_NODES_BYTES for forSync())
    public function nodes(string $fileKey, array $ids): array
    {
        return $this->json(self::BASE . '/files/' . rawurlencode($fileKey) . '/nodes?ids=' . rawurlencode(implode(',', $ids)) . '&geometry=paths', $fileKey, max: $this->maxNodesBytes);
    }

    // Pre:  as FigmaSource::images()
    // Post: as FigmaSource::images()
    public function images(string $fileKey, array $ids, float $scale): array
    {
        if ($ids === []) {
            return [];
        }
        $urls = $this->json(self::BASE . '/images/' . rawurlencode($fileKey) . "?format=png&scale={$scale}&ids=" . rawurlencode(implode(',', $ids)), $fileKey)['images'] ?? [];
        $images = [];
        foreach (is_array($urls) ? $urls : [] as $id => $url) {
            if (is_string($url) && $url !== '') {
                $images[(string) $id] = $this->download($url, $fileKey);
            }
        }

        return $images;
    }

    // Pre:  as FigmaSource::svgs()
    // Post: as FigmaSource::svgs(), without layer ids in the markup
    public function svgs(string $fileKey, array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $urls = $this->json(self::BASE . '/images/' . rawurlencode($fileKey) . '?format=svg&svg_outline_text=true&svg_include_id=false&ids=' . rawurlencode(implode(',', $ids)), $fileKey)['images'] ?? [];
        $svgs = [];
        foreach (is_array($urls) ? $urls : [] as $id => $url) {
            if (is_string($url) && $url !== '') {
                $svgs[(string) $id] = $this->download($url, $fileKey);
            }
        }

        return $svgs;
    }

    // Pre:  as FigmaSource::fills()
    // Post: as FigmaSource::fills()
    public function fills(string $fileKey, array $refs): array
    {
        if ($refs === []) {
            return [];
        }
        $urls = $this->json(self::BASE . '/files/' . rawurlencode($fileKey) . '/images', $fileKey)['meta']['images'] ?? [];
        $fills = [];
        foreach ($refs as $ref) {
            $url = is_array($urls) ? ($urls[$ref] ?? null) : null;
            if (is_string($url) && $url !== '') {
                $fills[$ref] = $this->download($url, $fileKey);
            }
        }

        return $fills;
    }

    // Pre:  none
    // Post: returns whether $url is an HTTPS URL on Figma's CDN or S3 asset hosts, without userinfo or non-443 port
    public static function isAllowedDownloadUrl(string $url): bool
    {
        $parts = parse_url($url);
        if (!is_array($parts)) {
            return false;
        }
        if (strtolower((string) ($parts['scheme'] ?? '')) !== 'https') {
            return false;
        }
        if (isset($parts['user']) || isset($parts['pass']) || (isset($parts['port']) && $parts['port'] !== 443)) {
            return false;
        }
        $host = strtolower(rtrim((string) ($parts['host'] ?? ''), '.'));
        if ($host === '') {
            return false;
        }

        return preg_match('/^(?:[a-z0-9-]+\.)*figma\.com$/D', $host) === 1
            || preg_match('/^(?:figma-alpha[a-z0-9-]*\.)?s3(?:[.-][a-z0-9-]+)*\.amazonaws\.com$/D', $host) === 1;
    }

    // Pre:  $url is a Figma-returned asset URL for file $fileKey
    // Post: returns the response body up to $max bytes; throws \RuntimeException for disallowed URLs or HTTP/transport
    //       failures, and FigmaTooLarge when the body exceeds $max bytes
    private function download(string $url, string $fileKey, int $max = self::MAX_DOWNLOAD_BYTES): string
    {
        if (!self::isAllowedDownloadUrl($url)) {
            throw new \RuntimeException("Refused Figma asset download URL for the file {$fileKey}: only HTTPS Figma download hosts are allowed.");
        }
        try {
            $response = $this->downloads->get($url);
        } catch (BadResponseException $e) {
            throw new \RuntimeException("Figma asset download for the file {$fileKey} failed with HTTP {$e->getResponse()->getStatusCode()}.", 0, $e);
        } catch (\Throwable $e) {
            throw new \RuntimeException("Figma asset download for the file {$fileKey} failed: " . $e->getMessage(), 0, $e);
        }
        if ($response->getStatusCode() >= 300) {
            throw new \RuntimeException("Figma asset download for the file {$fileKey} answered HTTP {$response->getStatusCode()}.");
        }
        $body = self::read($response, $max);
        if ($body === null) {
            throw new FigmaTooLarge("Figma's asset download for the file {$fileKey} is larger than " . ($max >> 20) . ' MiB, the most the plugin reads at once.');
        }

        return $body;
    }

    // Pre:  as FigmaSource::file()
    // Post: as FigmaSource::file()
    public function file(string $fileKey, int $depth): array
    {
        return $this->json(self::BASE . '/files/' . rawurlencode($fileKey) . '?depth=' . max(1, $depth), $fileKey);
    }

    // Pre:  as FigmaComments::postComment()
    // Post: as FigmaComments::postComment(): the comment pinned on the node at its top-left corner
    public function postComment(string $fileKey, string $nodeId, string $message): string
    {
        $comment = $this->json(self::BASE . '/files/' . rawurlencode($fileKey) . '/comments', $fileKey, self::SCOPE_COMMENTS_WRITE, [
            'message' => $message,
            'client_meta' => ['node_id' => $nodeId, 'node_offset' => ['x' => 0, 'y' => 0]],
        ]);
        $id = $comment['id'] ?? null;
        if ((!is_string($id) && !is_int($id)) || (string) $id === '') {
            throw new \RuntimeException("Figma answered the comment on the file {$fileKey} without its id.");
        }

        return (string) $id;
    }

    // Pre:  as FigmaComments::comments()
    // Post: as FigmaComments::comments(); throws \RuntimeException when the answer holds no comment list
    public function comments(string $fileKey): array
    {
        $comments = $this->json(self::BASE . '/files/' . rawurlencode($fileKey) . '/comments', $fileKey, self::SCOPE_COMMENTS_READ)['comments'] ?? null;
        if (!is_array($comments) || !array_is_list($comments)) {
            throw new \RuntimeException("Figma answered the comments of the file {$fileKey} without their list.");
        }

        return array_values(array_filter($comments, 'is_array'));
    }

    // Pre:  as FigmaDevResources::devResources()
    // Post: as FigmaDevResources::devResources(); throws \RuntimeException when the answer holds no list
    public function devResources(string $fileKey, string $nodeId): array
    {
        $resources = $this->json(self::BASE . '/files/' . rawurlencode($fileKey) . '/dev_resources?node_ids=' . rawurlencode($nodeId), $fileKey, self::SCOPE_DEV_RESOURCES_READ)['dev_resources'] ?? null;
        if (!is_array($resources) || !array_is_list($resources)) {
            throw new \RuntimeException("Figma answered the Dev resources of the file {$fileKey} without their list.");
        }

        return array_values(array_filter($resources, 'is_array'));
    }

    // Pre:  as FigmaDevResources::postDevResource()
    // Post: as FigmaDevResources::postDevResource(): the one link created, its id from links_created, else the
    //       first of errors as the reason
    public function postDevResource(string $fileKey, string $nodeId, string $name, string $url): string
    {
        $answer = $this->json(self::BASE . '/dev_resources', $fileKey, self::SCOPE_DEV_RESOURCES_WRITE, [
            'dev_resources' => [['name' => $name, 'url' => $url, 'file_key' => $fileKey, 'node_id' => $nodeId]],
        ]);
        $id = $answer['links_created'][0]['id'] ?? null;
        if ((!is_string($id) && !is_int($id)) || (string) $id === '') {
            $reason = $answer['errors'][0]['error'] ?? null;

            throw new \RuntimeException("Figma did not link the node {$nodeId} of the file {$fileKey}" . (is_string($reason) && $reason !== '' ? ": {$reason}" : '') . '.');
        }

        return (string) $id;
    }

    // Pre:  as FigmaDevResources::deleteDevResource()
    // Post: as FigmaDevResources::deleteDevResource()
    public function deleteDevResource(string $fileKey, string $id): void
    {
        $this->request('DELETE', self::BASE . '/files/' . rawurlencode($fileKey) . '/dev_resources/' . rawurlencode($id), $fileKey, self::SCOPE_DEV_RESOURCES_WRITE);
    }

    // Pre:  as FigmaWebhooks::webhooks()
    // Post: as FigmaWebhooks::webhooks(); throws \RuntimeException when the answer holds no list
    public function webhooks(string $fileKey): array
    {
        $webhooks = $this->json(self::BASE_V2 . '/webhooks?context=file&context_id=' . rawurlencode($fileKey), $fileKey, self::SCOPE_WEBHOOKS_READ)['webhooks'] ?? null;
        if (!is_array($webhooks) || !array_is_list($webhooks)) {
            throw new \RuntimeException("Figma answered the webhooks of the file {$fileKey} without their list.");
        }

        return array_values(array_filter($webhooks, 'is_array'));
    }

    // Pre:  as FigmaWebhooks::createWebhook()
    // Post: as FigmaWebhooks::createWebhook()
    public function createWebhook(string $fileKey, string $event, string $endpoint, string $passcode, string $description): array
    {
        return $this->json(self::BASE_V2 . '/webhooks', $fileKey, self::SCOPE_WEBHOOKS_WRITE, [
            'event_type' => $event,
            'context' => 'file',
            'context_id' => $fileKey,
            'endpoint' => $endpoint,
            'passcode' => $passcode,
            'status' => 'ACTIVE',
            'description' => $description,
        ]);
    }

    // Pre:  as FigmaWebhooks::updateWebhook()
    // Post: as FigmaWebhooks::updateWebhook()
    public function updateWebhook(string $fileKey, string $id, array $changes): array
    {
        return $this->json(self::BASE_V2 . '/webhooks/' . rawurlencode($id), $fileKey, self::SCOPE_WEBHOOKS_WRITE, $changes, 'PUT');
    }

    // Pre:  as FigmaWebhooks::deleteWebhook()
    // Post: as FigmaWebhooks::deleteWebhook()
    public function deleteWebhook(string $fileKey, string $id): void
    {
        $this->request('DELETE', self::BASE_V2 . '/webhooks/' . rawurlencode($id), $fileKey, self::SCOPE_WEBHOOKS_WRITE);
    }

    // Pre:  as FigmaWebhooks::webhookRequests()
    // Post: as FigmaWebhooks::webhookRequests(); throws \RuntimeException when the answer holds no list
    public function webhookRequests(string $fileKey, string $id): array
    {
        $requests = $this->json(self::BASE_V2 . '/webhooks/' . rawurlencode($id) . '/requests', $fileKey, self::SCOPE_WEBHOOKS_READ)['requests'] ?? null;
        if (!is_array($requests) || !array_is_list($requests)) {
            throw new \RuntimeException("Figma answered the requests of the webhook {$id} without their list.");
        }

        return array_values(array_filter($requests, 'is_array'));
    }

    // Pre:  $status is the HTTP status Figma answered a request on file $fileKey with; $figma is its own message
    //       ('' when it gave none); $scope is the token scope the request needs; $retryAfter the seconds a 429's
    //       Retry-After asks to wait, or null
    // Post: returns the message that says what was refused and what to check: for 403 the scope, the file's access
    //       and the token's life, for 404 the key, for 429 the rate limit and the wait; never the token
    public static function refusal(string $fileKey, int $status, string $figma, string $scope = self::SCOPE_CONTENT, ?int $retryAfter = null): string
    {
        $said = $figma === '' ? '' : ": {$figma}";

        return match ($status) {
            403 => "Figma refused the file {$fileKey} (403{$said}): FIGMA_TOKEN needs the scope {$scope} and an account that can open the file. A personal access token's scopes are set when it is created, and it lasts 90 days at most: create a new one with the scope if it lacks it or expired.",
            404 => "Figma has no file {$fileKey} (404{$said}): check the key, the part of the file's URL after /design/, and that FIGMA_TOKEN's account can open the file.",
            429 => $retryAfter === null
                ? "Figma's rate limit stopped the request on the file {$fileKey} (429{$said}): wait a minute and run it again."
                : "Figma's rate limit stopped the request on the file {$fileKey} (429{$said}): wait {$retryAfter} seconds (Retry-After) and run it again.",
            default => "Figma answered {$status}{$said} on the file {$fileKey}.",
        };
    }

    // Pre:  $url is an API URL about the file $fileKey; $scope is the token scope the request needs; $body, when
    //       given, is sent as JSON, by $method or else as a POST; without it the request is a GET
    // Post: returns the decoded JSON object; throws as request(), FigmaTooLarge when Figma answers more than $max
    //       bytes (left undecoded), and \RuntimeException when it answers no JSON object
    private function json(string $url, string $fileKey, string $scope = self::SCOPE_CONTENT, ?array $body = null, ?string $method = null, int $max = self::MAX_BODY_BYTES): array
    {
        $response = $this->request($method ?? ($body === null ? 'GET' : 'POST'), $url, $fileKey, $scope, $body);
        $text = self::read($response, $max);
        if ($text === null) {
            throw new FigmaTooLarge('Figma\'s answer to ' . (string) parse_url($url, PHP_URL_PATH) . ' is larger than ' . ($max >> 20) . " MiB, the most the plugin reads from Figma at once there: nothing of it was read for the file {$fileKey}.");
        }
        $data = json_decode($text, true);
        if (!is_array($data)) {
            throw new \RuntimeException("Figma API returned no JSON object for the file {$fileKey} ({$response->getStatusCode()}).");
        }

        return $data;
    }

    // Pre:  $method is an HTTP method; $url, $fileKey and $scope as json()'s; $body, when given, is sent as JSON
    // Post: returns Figma's answer; throws FigmaRefusal with refusal()'s message when Figma answers with an error
    //       status, else \RuntimeException naming the file and what failed
    private function request(string $method, string $url, string $fileKey, string $scope, ?array $body = null): ResponseInterface
    {
        try {
            return $this->client->request($method, $url, $body === null ? [] : ['json' => $body]);
        } catch (BadResponseException $e) {
            $status = $e->getResponse()->getStatusCode();
            $retryAfter = $status === 429 ? self::retryAfter($e->getResponse()->getHeaderLine('Retry-After')) : null;

            throw new FigmaRefusal(self::refusal($fileKey, $status, self::figmaMessage($e->getResponse()), $scope, $retryAfter), $status, $scope, $retryAfter, $e);
        } catch (\Throwable $e) {
            throw new \RuntimeException("Figma API request on the file {$fileKey} failed: " . $e->getMessage(), 0, $e);
        }
    }

    // Pre:  $header is a Retry-After header's value: seconds, or an HTTP date
    // Post: returns the seconds to wait (0 for a date already past), or null for a value that is neither
    public static function retryAfter(string $header): ?int
    {
        $header = trim($header);
        if ($header === '') {
            return null;
        }
        if (ctype_digit($header)) {
            return (int) $header;
        }
        $at = strtotime($header);

        return $at === false ? null : max(0, $at - time());
    }

    // Pre:  none
    // Post: returns the body of $response from its start, or null when it is longer than $max bytes, read no further
    //       than that (Guzzle keeps an answer above 2 MB in a temporary file, not in memory)
    private static function read(ResponseInterface $response, int $max): ?string
    {
        $stream = $response->getBody();
        if ($stream->isSeekable()) {
            $stream->rewind();
        }
        $text = '';
        while (!$stream->eof() && strlen($text) <= $max) {
            $text .= $stream->read(min(1024 * 1024, $max + 1 - strlen($text)));
        }

        return strlen($text) > $max ? null : $text;
    }

    // Pre:  $response is an error response of the Figma API
    // Post: returns its own message, {err} or {message} of its JSON body, or '' when it has none
    private static function figmaMessage(ResponseInterface $response): string
    {
        try {
            $body = json_decode(self::read($response, self::MAX_ERROR_BYTES) ?? '', true);
        } catch (\RuntimeException) {
            return '';
        }
        $message = is_array($body) ? ($body['err'] ?? $body['message'] ?? null) : null;

        return is_string($message) ? trim($message) : '';
    }
}
