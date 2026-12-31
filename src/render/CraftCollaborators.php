<?php

namespace celo4ever\fieldslibrary\render;

use Craft;
use craft\elements\Address;
use craft\elements\Asset;
use craft\elements\Entry;
use craft\helpers\Html;
use craft\helpers\Image;
use craft\web\View;
use celo4ever\fieldslibrary\media\Mp4Head;
use celo4ever\fieldslibrary\media\VideoSources;
use celo4ever\fieldslibrary\presets\Preset;
use celo4ever\fieldslibrary\render\resolvers\EntriesResolver;
use celo4ever\fieldslibrary\render\resolvers\SectionsResolver;
use celo4ever\fieldslibrary\render\views\AssetView;
use celo4ever\fieldslibrary\services\Presets;

// The Craft-backed collaborators of RenderEngine. Each is a small adapter; the logic stays in the pure
// classes so the host tests cover it.
/** @internal */
final class CraftCollaborators
{
    // Pre:  $presets is the plugin's preset storage service
    // Post: returns a PresetSource reading stored presets through it
    public static function presets(Presets $presets): PresetSource
    {
        return new class($presets) implements PresetSource {
            // Pre:  none
            // Post: the source reads through $presets
            public function __construct(private readonly Presets $presets)
            {
            }

            // Pre:  none
            // Post: as PresetSource::byUid()
            public function byUid(string $uid): ?Preset
            {
                return $this->presets->getByUid($uid);
            }

            // Pre:  none
            // Post: as PresetSource::defaultFor()
            public function defaultFor(string $component): ?Preset
            {
                return $this->presets->defaultFor($component);
            }
        };
    }

    // Pre:  Craft is initialized
    // Post: returns an AssetSource running one asset query per batch of unseen uids; in a CP request (a preview, the
    //       editor's JSON render, the picker) it drops what the CP user may not view (ViewableAssetSource), as
    //       PreviewController::requireViewableAssets() refuses for posted uids
    public static function assets(): AssetSource
    {
        $source = self::assetLookup();

        return Craft::$app->getRequest()->getIsCpRequest()
            ? new ViewableAssetSource(
                $source,
                static function (string $uid): bool {
                    $asset = Asset::find()->uid($uid)->status(null)->one();

                    return $asset instanceof Asset && Craft::$app->getElements()->canView($asset);
                },
                static function (array $uids): array {
                    $allowed = [];
                    foreach (Asset::find()->uid($uids)->status(null)->all() as $asset) {
                        if ($asset instanceof Asset && is_string($asset->uid) && $asset->uid !== '') {
                            $allowed[$asset->uid] = Craft::$app->getElements()->canView($asset);
                        }
                    }

                    return $allowed;
                },
            )
            : $source;
    }

    // Pre:  Craft is initialized
    // Post: returns the AssetSource assets() builds on, every asset found
    private static function assetLookup(): AssetSource
    {
        return new class(self::imageTransforms(), self::videoSources()) implements AssetSource {
            /** @var array<string, ?AssetView> */
            private array $seen = [];

            // Pre:  $transforms is imageTransforms(), $videos videoSources()
            // Post: the source builds its views with $transforms and $videos
            public function __construct(private readonly \Closure $transforms, private readonly \Closure $videos)
            {
            }

            // Pre:  none
            // Post: as AssetSource::find(); each uid is queried at most once per request
            public function find(array $uids): array
            {
                $uids = array_values(array_unique(array_filter($uids, static fn (mixed $u): bool => is_string($u) && $u !== '')));
                $missing = array_values(array_diff($uids, array_keys($this->seen)));
                if ($missing !== []) {
                    foreach ($missing as $uid) {
                        $this->seen[$uid] = null;
                    }
                    foreach (Asset::find()->uid($missing)->all() as $asset) {
                        $this->seen[$asset->uid] = AssetView::fromElement($asset, CraftCollaborators::svgLoader(), $this->transforms, $this->videos);
                    }
                }

                return array_intersect_key($this->seen, array_flip($uids));
            }
        };
    }

    // Pre:  Craft is initialized
    // Post: returns a TemplateEngine rendering in site template mode, so templates/_fl/… overrides the
    //       plugin's src/components/… (View::_resolveTemplateInternal checks the site templates folder
    //       before the registered site template roots)
    public static function templates(): TemplateEngine
    {
        return new class() implements TemplateEngine {
            // Pre:  none
            // Post: as TemplateEngine::exists()
            public function exists(string $template): bool
            {
                return Craft::$app->getView()->doesTemplateExist($template, View::TEMPLATE_MODE_SITE);
            }

            // Pre:  as TemplateEngine::render()
            // Post: as TemplateEngine::render(), in site template mode whatever the request's mode
            public function render(string $template, array $context): string
            {
                return Craft::$app->getView()->renderTemplate($template, $context, View::TEMPLATE_MODE_SITE);
            }
        };
    }

    // Pre:  Craft is initialized
    // Post: returns a PartialRenderer over Craft's element partials: an entry renders through entry.render() when one
    //       of the templates Craft would try exists in site mode (<partialTemplatesPath>/entry/<the alias a Matrix
    //       gives its type>, /entry/<its global handle>, /entry), so Craft's own order and EVENT_RENDER apply; null
    //       otherwise, where render() would print the entry's title
    public static function partials(): PartialRenderer
    {
        return new class() implements PartialRenderer {
            // Pre:  none
            // Post: as PartialRenderer::render()
            public function render(object $element): ?string
            {
                if (!$element instanceof Entry) {
                    return null;
                }
                $root = Craft::$app->getConfig()->getGeneral()->partialTemplatesPath . '/entry';
                $type = $element->getType();
                $candidates = array_unique([$root . '/' . $type->handle, $root . '/' . ($type->original ?? $type)->handle, $root]);
                $view = Craft::$app->getView();
                foreach ($candidates as $template) {
                    if ($view->doesTemplateExist($template, View::TEMPLATE_MODE_SITE)) {
                        return (string) $element->render();
                    }
                }

                return null;
            }
        };
    }

    // Pre:  $bgSystemClasses is the registry's system bgImage bundle
    // Post: returns a SiteReader over Craft's global sets, sanitized inline SVG assets, the web root's
    //       assets/icons/ files (sanitized and namespaced by Html::svg(), as Twig's svg() does), Craft's image
    //       transforms, its address formatter (plain lines, in the site's language) and the videos' sources
    public static function reader(string $bgSystemClasses): SiteReader
    {
        return new SiteReader(
            static fn (string $handle): ?object => Craft::$app->getGlobals()->getSetByHandle($handle),
            self::svgLoader(),
            $bgSystemClasses,
            static fn (string $name): string => is_file(Craft::getAlias('@webroot/assets/icons/' . $name)) ? Html::svg('@webroot/assets/icons/' . $name) : '',
            self::imageTransforms(),
            static fn (object $address): array => $address instanceof Address
                ? preg_split('/\R/', Craft::$app->getAddresses()->formatAddress($address, ['html' => false])) ?: []
                : [],
            self::videoSources(),
        );
    }

    // Pre:  $isLayer tells a Section drawn as a layer (RenderEngine::isLayer()), null for none
    // Post: returns the list resolvers by name: 'entries' and 'sections' (a page's anchored Sections, docs/specs/TOC.md,
    //       leaving out those $isLayer names)
    public static function listResolvers(?\Closure $isLayer = null): array
    {
        return [
            'entries' => new EntriesResolver(
                static fn (string $section, int $limit, array $with): array => Entry::find()->section($section)->limit($limit)->with($with)->all(),
            ),
            'sections' => new SectionsResolver($isLayer),
        ];
    }

    // Pre:  none
    // Post: returns the loader of an SVG asset's markup: sanitized, with namespaced ids (Html::svg()); '' when Craft
    //       cannot give it (the error logged), so the image fragment draws the file as an <img>
    public static function svgLoader(): \Closure
    {
        return static function (object $asset): string {
            if (!$asset instanceof Asset) {
                return '';
            }
            // Craft's sanitizer gives up on some large files (a regex backtrack limit) and Html::svg() then throws.
            try {
                return Html::svg($asset);
            } catch (\Throwable $e) {
                Craft::error("Fields Library could not inline the SVG asset {$asset->id}: {$e->getMessage()}", 'fields-library');

                return '';
            }
        };
    }

    // Pre:  Craft is initialized when the closure runs
    // Post: returns the transforms of image assets (docs/specs/PERFORMANCE.md, Images): the closure maps an asset and a
    //       width to the URL of Craft's transform of it at that width, WebP when the image driver writes WebP, else in
    //       the asset's own format; null for an asset whose format Craft does not manipulate as an image, or whose
    //       transform URL Craft cannot give. The first width asked of an asset loads the transform indexes of all its
    //       widths (AssetView::widths()) in one query: Craft would look each one up on its own
    public static function imageTransforms(): \Closure
    {
        $webp = null;
        $loaded = [];

        return static function (object $asset, int $width) use (&$webp, &$loaded): ?string {
            if (!$asset instanceof Asset || !Image::canManipulateAsImage($asset->getExtension())) {
                return null;
            }
            $webp ??= Craft::$app->getImages()->getSupportsWebP();
            $quality = AssetView::quality($asset->getMimeType());
            if (!isset($loaded[$asset->id]) && $asset->getWidth() !== null) {
                $loaded[$asset->id] = true;
                Craft::$app->getImageTransforms()->eagerLoadTransforms([$asset], array_map(static fn (int $step): array => self::imageTransform($step, $webp, $quality), AssetView::widths($asset->getWidth())));
            }

            return $asset->getUrl(self::imageTransform($width, $webp, $quality));
        };
    }

    // Pre:  $width > 0; $quality is AssetView::quality() of the image
    // Post: returns the Craft transform of an image at $width: the width and the quality alone, so its height keeps
    //       the image's ratio, as WebP when $webp, else in the image's own format
    public static function imageTransform(int $width, bool $webp, int $quality): array
    {
        return ['width' => $width, 'quality' => $quality] + ($webp ? ['format' => 'webp'] : []);
    }

    // Pre:  Craft is initialized when the closure runs
    // Post: returns the sources of video assets (docs/specs/PERFORMANCE.md, Videos): the closure maps a video asset to
    //       VideoSources::of() over it and the files of its folder its renditions may be (one query a video, once a
    //       request), each with its header (mp4Head()); null for any other asset
    public static function videoSources(): \Closure
    {
        $seen = [];

        return static function (object $asset) use (&$seen): ?array {
            if (!$asset instanceof Asset || $asset->kind !== Asset::KIND_VIDEO) {
                return null;
            }
            $id = (int) $asset->id;
            if (!array_key_exists($id, $seen)) {
                $folder = Asset::find()->folderId($asset->folderId)->kind(Asset::KIND_VIDEO)->filename(VideoSources::patterns($asset->getFilename()))->all();
                $seen[$id] = VideoSources::of(self::videoFile($asset), array_map(self::videoFile(...), $folder));
            }

            return $seen[$id];
        };
    }

    // Pre:  $asset is a video
    // Post: returns it as VideoSources and VideoCheck take a file
    public static function videoFile(Asset $asset): array
    {
        $head = self::mp4Head($asset, $error);

        return [
            'path' => $asset->getVolume()->handle . '/' . $asset->getPath(),
            'folder' => (int) $asset->folderId,
            'filename' => $asset->getFilename(),
            'url' => (string) $asset->getUrl(),
            'size' => $asset->size,
            'head' => $head,
            'error' => $error,
        ];
    }

    // Pre:  Craft is initialized
    // Post: returns the header of $asset's file (Mp4Head::read()), null when it is not an MP4, cached under the asset,
    //       its date and its size, so a replaced file is read again; a file Craft cannot open is logged, left
    //       uncached, so it is read again once it can be, and $error says why. Reading only the start of the file, a
    //       miss costs little: a cache cleared by a deploy does not leave a page without its videos' renditions until
    //       they are saved again
    public static function mp4Head(Asset $asset, ?string &$error = null): ?Mp4Head
    {
        $error = null;
        $cache = Craft::$app->getCache();
        $key = sprintf('fields-library:mp4-head:%s:%d:%d', $asset->uid, $asset->dateModified?->getTimestamp() ?? 0, $asset->size ?? 0);
        $hit = $cache?->get($key);
        if (is_array($hit) && array_key_exists('head', $hit)) {
            return $hit['head'] instanceof Mp4Head ? $hit['head'] : null;
        }
        try {
            $stream = $asset->getStream();
            try {
                $head = Mp4Head::read($stream);
            } finally {
                if (is_resource($stream)) {
                    fclose($stream);
                }
            }
        } catch (\Throwable $e) {
            $error = $e->getMessage();
            Craft::warning("Fields Library could not read the video asset {$asset->id}: {$e->getMessage()}", 'fields-library');

            return null;
        }
        $cache?->set($key, ['head' => $head], 0);

        return $head;
    }
}
