<?php

namespace celo4ever\fieldslibrary\controllers;

use Craft;
use celo4ever\fieldslibrary\presets\ApiEnvelope;
use yii\web\Response;

/**
 * How the plugin's JSON controllers (the API, the Brand API and the JSON preview) send an ApiEnvelope
 * result, and what they answer for an error no action caught. The status of a result comes from
 * ApiEnvelope; this trait only writes it to the response.
 *
 * @internal
 */
trait EnvelopeResponses
{
    // Pre:  $result is ['status' => int, 'body' => ApiEnvelope body]
    // Post: the response carries the body as JSON with the status, and is returned
    protected function envelope(array $result): Response
    {
        $response = $this->response;
        $response->format = Response::FORMAT_RAW;
        $response->getHeaders()->set('Content-Type', 'application/json; charset=UTF-8');
        $response->setStatusCode($result['status']);
        $response->content = ApiEnvelope::encode($result['body']);

        return $response;
    }

    // Pre:  $e escaped the action
    // Post: $e is logged under this controller's class; returns the 500 'server_error' result, whose message
    //       is $e's only in devMode
    protected static function serverError(\Throwable $e): array
    {
        Craft::error($e, static::class);
        $message = Craft::$app->getConfig()->getGeneral()->devMode ? $e->getMessage() : 'Internal server error.';

        return ApiEnvelope::error(500, ApiEnvelope::E_SERVER, $message);
    }
}
