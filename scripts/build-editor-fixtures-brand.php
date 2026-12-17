<?php
// Generates resources/editor/tests/brand/fixtures/brand-v2.json, the Brand as PHP writes it, for the Brand page's TS
// twins (resources/editor/src/brand/model.ts, css.ts) and its tests: for the default Brand (BrandModel::defaults()),
// this site's (tests/Brand/fixtures/site-brand-config.json), a Brand that uses every part the page reads (an extra
// colour group on and one off, a named colour, the gradient, a secondary font, text styles with values at md, lg and
// xl, an italic one with a case and a percent line height, more spacing and radius names, marks with every property,
// the page transitions on) and the default Brand with the Home's Figma foundations loaded into it (FoundationsMerge::firstLoad() of
// tests/fixtures/figma/foundations-editor-style-guide.json), each {model, vars (BrandCss::vars()), root
// (BrandCss::rootCss()), marksCss (BrandMarks::css()), editorCss (BrandMarks::editorCss()), specimens
// (BrandMarks::specimens())}. The rich and Figma Brands are stored and read back (toConfig(), fromConfig()) and must
// validate as they are.
// Usage: php scripts/build-editor-fixtures-brand.php <plugin root> <out file>

use celo4ever\fieldslibrary\brand\BrandAssets;
use celo4ever\fieldslibrary\brand\BrandCss;
use celo4ever\fieldslibrary\brand\BrandMarks;
use celo4ever\fieldslibrary\brand\BrandModel;
use celo4ever\fieldslibrary\brand\BrandValidator;
use celo4ever\fieldslibrary\brand\ColorScale;
use celo4ever\fieldslibrary\brand\FigmaFoundations;
use celo4ever\fieldslibrary\brand\FoundationsMerge;

$root = rtrim($argv[1], '/');
$out = $argv[2];
require $root . '/vendor/autoload.php';

$model = BrandModel::defaults();

// Pre:  $model is a Brand model; $group one of its groups' slugs
// Post: returns $model with that group's ten stops generated from $hex
$scale = static function (array $model, string $group, string $hex): array {
    $stops = ColorScale::generate($hex);
    foreach ($model['colors'] as $i => $color) {
        if ($color['group'] === $group) {
            $model['colors'][$i]['hex'] = $stops[substr($color['slug'], strlen($group) + 1)];
        }
    }

    return $model;
};
$addGroup = static function (array $model, string $slug, string $name, bool $enabled, string $hex): array {
    $model['colorGroups'][] = ['slug' => $slug, 'name' => $name, 'role' => '', 'enabled' => $enabled];
    foreach (ColorScale::generate($hex) as $stop => $value) {
        $model['colors'][] = ['slug' => "{$slug}-{$stop}", 'group' => $slug, 'hex' => $value, 'name' => ''];
    }

    return $model;
};

$rich = $scale($model, 'primary', '#4000ff');
$rich = $scale($rich, 'secondary', '#000000');
$rich = $scale($rich, 'neutral', '#8a8478');
$rich['colorGroups'][1]['enabled'] = true;
$rich = $addGroup($rich, 'sand', 'Sand', true, '#d8c3a5');
$rich = $addGroup($rich, 'sky', 'Sky', false, '#87ceeb');
$rich['colors'][] = ['slug' => 'accent', 'group' => null, 'hex' => '#ff6600', 'name' => 'Accent / Orange'];
$rich['gradient'] = ['enabled' => true, 'from' => 'primary-500', 'to' => 'sand-500'];
$rich['pageTransition'] = true;
$rich['fonts'] = [
    ['slug' => 'principal', 'family' => 'Manrope', 'source' => 'link', 'url' => 'https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;600;700;800&display=swap', 'assetUid' => null, 'fallback' => null],
    ['slug' => 'secondary', 'family' => 'Playfair Display', 'source' => 'google', 'url' => '', 'assetUid' => null, 'fallback' => null],
];
foreach ($rich['textStyles'] as $i => $style) {
    $rich['textStyles'][$i]['letterSpacings'] = ['base' => -0.01];
    if (in_array($style['slug'], ['display', 'h1', 'h2'], true)) {
        $rich['textStyles'][$i]['font'] = 'secondary';
        $rich['textStyles'][$i]['weight'] = 500;
        $rich['textStyles'][$i]['lineHeights'] = ['base' => 1.1];
    }
}
$rich['textStyles'][0]['sizes'] = ['base' => 56, 'md' => 80, 'xl' => 105];
$rich['textStyles'][1]['sizes'] = ['base' => 40, 'md' => 56];
$rich['textStyles'][1]['lineHeights'] = ['base' => 1.1, 'lg' => 1.05];
$rich['textStyles'][1]['letterSpacings'] = ['base' => -0.01, 'md' => -0.02];
$rich['textStyles'][7]['letterSpacings'] = ['base' => 0.04, 'sm' => 0];
$rich['textStyles'][7] = ['italic' => true, 'case' => 'uppercase', 'lineHeightUnit' => 'percent'] + $rich['textStyles'][7];
$rich['textStyles'][4] = ['case' => 'small-caps', 'lineHeightUnit' => 'px'] + $rich['textStyles'][4];
$rich['spacing'][] = ['slug' => '3xl', 'value' => '192px', 'name' => 'Spacing / 3XL'];
$rich['radius'] = [['slug' => 'sm', 'value' => '4px', 'name' => ''], ['slug' => 'md', 'value' => '8px', 'name' => ''], ['slug' => 'lg', 'value' => '12px', 'name' => ''], ['slug' => 'full', 'value' => '9999px', 'name' => ''], ['slug' => 'card', 'value' => '20px', 'name' => 'Radius / Card']];
$rich['layout']['sectionPy'] = '120px';
$mark = static fn (int $n, string $name, string $slug, array $set): array => ['uid' => sprintf('bbbbbbbb-0000-4000-8000-%012d', $n), 'name' => $name, 'slug' => $slug] + $set + BrandMarks::blank();
$rich['marks'] = [
    $mark(1, 'Accent', 'accent', ['color' => 'primary-600', 'weight' => 600]),
    $mark(2, 'Glow', 'glow', ['color' => 'gradient']),
    $mark(3, 'Serif', 'serif', ['italic' => true, 'font' => 'secondary']),
    $mark(4, 'Caps', 'caps', ['color' => 'neutral-500', 'decoration' => 'underline', 'case' => 'uppercase']),
    $mark(5, 'Sand', 'sand', ['color' => 'sand-700']),
    $mark(6, 'Faded', 'faded', ['fill' => ['color' => 'primary-500', 'opacity' => 0.35], 'letterSpacing' => 0.05, 'size' => 'h3']),
    $mark(7, 'Sunset', 'sunset', ['fill' => ['gradient' => ['angle' => 135, 'stops' => [['color' => 'sand-500', 'opacity' => 1, 'position' => 0], ['color' => 'primary-500', 'opacity' => 0.5, 'position' => 60], ['color' => null, 'opacity' => 1, 'position' => 100]]]], 'font' => 'principal', 'size' => 'display']),
];
$rich = BrandModel::fromConfig(BrandModel::toConfig($rich));

$foundations = FigmaFoundations::fromExport(json_decode((string) file_get_contents($root . '/tests/fixtures/figma/foundations-editor-style-guide.json'), true, 512, JSON_THROW_ON_ERROR));
if ($foundations['figma'] === null) {
    fwrite(STDERR, 'The Figma foundations do not load: ' . json_encode($foundations['errors']) . "\n");
    exit(1);
}
$figma = BrandModel::fromConfig(BrandModel::toConfig(FoundationsMerge::firstLoad(BrandModel::defaults(), $foundations['figma'])));

$assets = new class implements BrandAssets {
    public function info(string $uid): ?array
    {
        return null;
    }

    public function uidForId(int $id): ?string
    {
        return null;
    }

    public function viewable(string $uid): bool
    {
        return false;
    }
};
foreach (['rich' => $rich, 'figma' => $figma] as $name => $m) {
    $check = (new BrandValidator($m, $assets, static fn (): string => 'cccccccc-0000-4000-8000-000000000000'))->validate(json_decode(json_encode($m), true));
    if ($check['model'] !== $m) {
        fwrite(STDERR, "The {$name} Brand does not validate as it is: " . json_encode($check['errors']) . "\n");
        exit(1);
    }
}

$site = BrandModel::fromConfig(json_decode((string) file_get_contents($root . '/tests/Brand/fixtures/site-brand-config.json'), true, 512, JSON_THROW_ON_ERROR));

$fixture = [];
foreach (['default' => $model, 'site' => $site, 'rich' => $rich, 'figma' => $figma] as $name => $m) {
    $fixture[$name] = [
        'model' => $m,
        'vars' => BrandCss::vars($m),
        'root' => BrandCss::rootCss($m),
        'fallbacks' => (object) BrandCss::fallbacks($m),
        'marksCss' => BrandMarks::css($m),
        'editorCss' => BrandMarks::editorCss($m),
        'specimens' => (object) BrandMarks::specimens($m),
    ];
}

file_put_contents($out, json_encode($fixture, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n");
