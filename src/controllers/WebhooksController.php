<?php

namespace celo4ever\fieldslibrary\controllers;

use Craft;
use craft\helpers\Json;
use craft\web\Controller;
use celo4ever\fieldslibrary\figma\extract\FigmaSource;
use celo4ever\fieldslibrary\figma\extract\RestFigmaSource;
use celo4ever\fieldslibrary\figma\sync\WebhookSyncs;
use celo4ever\fieldslibrary\figma\sync\Webhooks;
use celo4ever\fieldslibrary\line\LineApi;
use craft\web\Response;

/**
 * The receiver of the import line's Figma webhooks (docs/figma/ASSEMBLY-LINE.md §13), POST
 * actions/fields-library/webhooks/figma (Webhooks::ROUTE): Figma posts an event of a file whose webhooks
 * figma/webhooks pointed here, and the line syncs that file as «Check Figma» does. Figma signs in as nobody: the
 * event's passcode is the only proof it comes from the site's webhooks.
 *
 * @internal
 */
class WebhooksController extends Controller
{
    // Who the line's history names for what a webhook's sync records.
    public const VIA = 'Figma webhook';

    protected array|bool|int $allowAnonymous = ['figma' => self::ALLOW_ANONYMOUS_LIVE];

    public $enableCsrfValidation = false;

    // Pre:  a POST whose body is a Figma webhook event
    // Post: answers 403 to an event without the site's passcode (Webhooks::accepts()), else 200 {ok: true}, sent and
    //       closed before the sync so Figma does not wait; then, for an event that names a file to sync
    //       (Webhooks::fileOf()), syncs it through the line (sync()). Logs each event, never its passcode
    public function actionFigma(): Response
    {
        $arrived = microtime(true);
        $this->requirePostRequest();
        $payload = json_decode($this->request->getRawBody(), true);
        $payload = is_array($payload) ? $payload : [];
        $event = is_string($payload['event_type'] ?? null) ? $payload['event_type'] : '?';
        if (!Webhooks::accepts($payload, Webhooks::passcode(Craft::$app->getConfig()->getGeneral()->securityKey))) {
            Craft::warning("Figma webhook {$event} refused: its passcode is not the site's.", __METHOD__);

            return $this->answer(false, 403);
        }
        $response = $this->answer(true);
        $fileKey = Webhooks::fileOf($payload);
        if ($fileKey === null) {
            Craft::info("Figma webhook {$event}: nothing to sync.", __METHOD__);

            return $response;
        }
        $response->sendAndClose();
        // The sync waits on Figma after Figma has its answer. Its memory stays the worker's: a sync decodes one Figma
        // answer at a time, a nodes answer within RestFigmaSource::SYNC_NODES_BYTES (with its fingerprints, about 170
        // MB at most) and the listing within MAX_BODY_BYTES (about 140 MB).
        if (!function_exists('set_time_limit') || !set_time_limit(0)) {
            Craft::warning("Figma webhook {$event}: PHP's time limit could not be lifted for the sync of {$fileKey}.", __METHOD__);
        }
        $this->sync($fileKey, $arrived, $event);

        return $response;
    }

    // Pre:  none
    // Post: returns the JSON answer {ok} with $status, written as the response's content: sendAndClose() measures
    //       the content before any formatter would write it
    private function answer(bool $ok, int $status = 200): Response
    {
        $response = $this->response;
        $response->format = Response::FORMAT_RAW;
        $response->content = Json::encode(['ok' => $ok]);
        $response->getHeaders()->set('Content-Type', 'application/json; charset=UTF-8');

        return $response->setStatusCode($status);
    }

    // Pre:  $arrived is when the event of type $event reached the site (microtime)
    // Post: file $fileKey is synced through LineApi::sync() by VIA by a sync that began after the event arrived, this
    //       request's or the one already running (WebhookSyncs: no wait for another's sync, at most one sync of a file
    //       per WebhookSyncs::INTERVAL, the events of a burst coalesced). Logs the outcome
    private function sync(string $fileKey, float $arrived, string $event): void
    {
        $method = __METHOD__;
        $syncs = new WebhookSyncs(
            Craft::$app->getMutex(),
            Craft::$app->getCache() ?? throw new \LogicException('The Figma webhook receiver needs Craft\'s cache component.'),
            static fn (): float => microtime(true),
            static function (float $seconds): void {
                usleep((int) round($seconds * 1_000_000));
            },
            static function (string $line) use ($method): void {
                Craft::info($line, $method);
            },
        );
        $syncs->handle($fileKey, $event, $arrived, static function () use ($fileKey, $event, $method): ?int {
            $outcome = LineApi::craft(self::VIA)->sync($fileKey, static fn (): FigmaSource => RestFigmaSource::forSync(), null);
            if (!$outcome->ok) {
                Craft::warning("Figma webhook {$event} on {$fileKey}: not synced: " . implode(' ', array_map(static fn (array $error): string => (string) ($error['message'] ?? ''), $outcome->errors)), $method);

                return null;
            }
            Craft::info("Figma webhook {$event} on {$fileKey}: synced, {$outcome->data['sync']['sets']} sets.", $method);
            foreach ($outcome->data['sync']['warnings'] as $warning) {
                Craft::warning("Figma webhook {$event} on {$fileKey}: {$warning['name']} ({$warning['nodeId']}): {$warning['code']}: {$warning['message']}", $method);
            }

            return $outcome->data['sync']['calls'];
        });
    }
}
