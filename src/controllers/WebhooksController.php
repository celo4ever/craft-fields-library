<?php

namespace celo4ever\fieldslibrary\controllers;

use Craft;
use craft\helpers\Json;
use craft\web\Controller;
use celo4ever\fieldslibrary\figma\sync\WebhookRetry;
use celo4ever\fieldslibrary\figma\sync\Webhooks;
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
    protected array|bool|int $allowAnonymous = ['figma' => self::ALLOW_ANONYMOUS_LIVE];

    public $enableCsrfValidation = false;

    // Pre:  a POST whose body is a Figma webhook event
    // Post: answers 403 to an event without the site's passcode (Webhooks::accepts()), else 200 {ok: true}, sent and
    //       closed before the sync so Figma does not wait, nor retries the event; then, for an event that names a file
    //       to sync (Webhooks::fileOf()), syncs it through the line, a failure that passes retried from Craft's queue
    //       (WebhookRetry::sync()). Logs each event, never its passcode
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
        WebhookRetry::sync($fileKey, $event, $arrived);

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
}
