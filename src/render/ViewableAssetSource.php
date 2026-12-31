<?php

namespace celo4ever\fieldslibrary\render;

/**
 * An AssetSource that drops what the acting user may not view (SECURITY-REVIEW-2026-11.md F5): a CP preview prints an
 * asset's markup or file URL, whether the uid came posted, from a stored preset's samples, from a preset it references
 * or from a node's background, so the view rule belongs to the lookup they all share.
 *
 * @internal
 */
final class ViewableAssetSource implements AssetSource
{
    /** @var array<string, bool> uid => whether its user may view it, asked once */
    private array $answers = [];

    // Pre:  $viewable answers whether the acting user may view the asset with a uid; $viewableMany, when given,
    //       answers uid => bool for a batch of unseen uids in one query
    // Post: the source finds through $inner and drops what $viewable / $viewableMany refuses
    public function __construct(
        private readonly AssetSource $inner,
        private readonly \Closure $viewable,
        private readonly ?\Closure $viewableMany = null,
    ) {
    }

    // Pre:  as AssetSource::find()
    // Post: as $inner's find(), every asset its user may not view null, as a uid that no longer resolves;
    //       unseen uids are checked in one batch when $viewableMany is provided
    public function find(array $uids): array
    {
        $found = $this->inner->find($uids);
        $unseen = [];
        foreach ($found as $uid => $view) {
            $key = (string) $uid;
            if ($view !== null && !array_key_exists($key, $this->answers)) {
                $unseen[] = $key;
            }
        }
        if ($unseen !== []) {
            if ($this->viewableMany !== null) {
                $allowed = ($this->viewableMany)($unseen);
                foreach ($unseen as $key) {
                    $this->answers[$key] = (bool) ($allowed[$key] ?? false);
                }
            } else {
                foreach ($unseen as $key) {
                    $this->answers[$key] = (bool) ($this->viewable)($key);
                }
            }
        }
        foreach ($found as $uid => $view) {
            if ($view !== null && !($this->answers[(string) $uid] ?? false)) {
                $found[$uid] = null;
            }
        }

        return $found;
    }
}
