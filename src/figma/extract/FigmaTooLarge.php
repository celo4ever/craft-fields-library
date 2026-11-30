<?php

namespace celo4ever\fieldslibrary\figma\extract;

/**
 * Figma's answer is larger than RestFigmaSource reads (RestFigmaSource::MAX_BODY_BYTES, SYNC_NODES_BYTES for a
 * sync's nodes call), so it was never decoded: a sync warns of the sets it asked for (sync.set.too_large), any other
 * caller refuses as for a failed call.
 *
 * @internal
 */
final class FigmaTooLarge extends \RuntimeException
{
}
