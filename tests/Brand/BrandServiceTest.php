<?php

use celo4ever\fieldslibrary\brand\Brand;
use celo4ever\fieldslibrary\brand\BrandCss;
use celo4ever\fieldslibrary\brand\BrandModel;
use celo4ever\fieldslibrary\brand\BrandNames;
use celo4ever\fieldslibrary\brand\BrandValidator;
use celo4ever\fieldslibrary\brand\ColorScale;
use celo4ever\fieldslibrary\brand\FigmaFoundations;
use celo4ever\fieldslibrary\brand\FoundationsMerge;
use celo4ever\fieldslibrary\helpers\StableUid;
use celo4ever\fieldslibrary\presets\ApiEnvelope;
use celo4ever\fieldslibrary\tests\Brand\Support\BrandEdits;
use celo4ever\fieldslibrary\tests\Brand\Support\BrandHarness;

// The Brand service (docs/specs/P4-BRAND.md §2–§5, P4-CONTRACTS §8, P6-PURGE.md §1, BRAND-TOKENS.md §2, §5): reads and
// writes the one Project Config map fieldsLibrary.brand, validates, refuses while read-only, exports the CSS, and
// loads a Figma file's foundations into it.

require_once __DIR__ . '/Support/brand-files.php';

// Pre:  $h is a Brand harness
// Post: $h stores this site's Brand with $edit applied to its model
function fl_brand_store(BrandHarness $h, Closure $edit): void
{
    $h->config['fieldsLibrary']['brand'] = BrandModel::toConfig($edit(BrandHarness::siteModel()));
}

// Pre:  $result is ['status', 'body']
// Post: returns the body as the client receives it
function fl_brand_json(array $result): array
{
    return json_decode(ApiEnvelope::encode($result['body']), true, 512, JSON_THROW_ON_ERROR);
}

// Pre:  $h is a Brand harness; $body is a decoded POST api/brand body
// Post: returns [status, body] as POST api/brand answers Brand::save()'s outcome
function fl_brand_save(BrandHarness $h, mixed $body): array
{
    return ApiEnvelope::fromOutcome($h->brand->save($body));
}

// Pre:  $h holds a Brand
// Post: returns the POST body that saves its current model, after $edit changed it
function fl_brand_body(BrandHarness $h, ?Closure $edit = null, bool $withVersion = true): array
{
    $data = fl_brand_json(['body' => ApiEnvelope::success($h->brand->data())])['data'];
    $brand = $data['brand'];
    if ($edit !== null) {
        $brand = $edit($brand);
    }

    return ['brand' => $brand] + ($withVersion ? ['expectedVersion' => $data['version']] : []);
}

afterEach(function () {
    Brand::swap(null);
});

describe('reading', function () {
    it('reads the map at fieldsLibrary.brand', function () {
        $h = BrandHarness::site();

        expect(Brand::CONFIG_PATH)->toBe('fieldsLibrary.brand')
            ->and($h->brand->current())->toBe(BrandHarness::siteModel())
            ->and($h->brand->current()['uid'])->toBe(BrandHarness::SITE_UID);
    });

    it('falls back to the defaults under the stable default uid when nothing is stored', function () {
        $h = new BrandHarness();

        expect($h->brand->current())->toBe(BrandModel::defaults())
            ->and($h->brand->current()['uid'])->toBe(StableUid::forPreset('brand', 'default'))
            ->and(BrandEdits::hex($h->brand->current(), 'primary-500'))->toBe('#5558e6');
    });

    it('never reads the v1 paths', function () {
        $h = new BrandHarness();
        $h->config['fieldsLibrary']['presets']['brand'][BrandHarness::SITE_UID] = BrandHarness::siteV1Entry();
        $h->config['fieldsLibrary']['brandColors'] = ['aaaaaaaa-0000-4000-8000-000000000001' => ['name' => 'Sand', 'slug' => 'sand', 'hex' => '#d8c3a5', 'sort_order' => 0]];

        expect($h->brand->current())->toBe(BrandModel::defaults())
            ->and(array_column($h->brand->current()['colorGroups'], 'slug'))->toBe(BrandNames::COLOR_GROUPS);
    });

    it('answers GET data with the model, its version, canEdit and the font files', function () {
        $h = BrandHarness::site();
        $h->assets['11111111-2222-4333-8444-555555555555'] = ['uid' => '11111111-2222-4333-8444-555555555555', 'title' => 'Brand Sans', 'filename' => 'brand.woff2', 'url' => 'https://cdn.example/brand.woff2'];
        $h->config['fieldsLibrary']['brand']['fonts']['principal']['assetUid'] = '11111111-2222-4333-8444-555555555555';
        $data = fl_brand_json(['body' => ApiEnvelope::success($h->brand->data())])['data'];

        expect(array_keys($data))->toBe(['brand', 'version', 'canEdit', 'mayLink', 'assets', 'marks', 'provenance'])
            ->and($data['version'])->toBe(Brand::version($h->brand->current()))
            ->and($data['canEdit'])->toBeTrue()
            ->and($data['assets'])->toBe(['11111111-2222-4333-8444-555555555555' => ['uid' => '11111111-2222-4333-8444-555555555555', 'title' => 'Brand Sans', 'filename' => 'brand.woff2', 'url' => 'https://cdn.example/brand.woff2']])
            ->and(ApiEnvelope::encode(ApiEnvelope::success((new BrandHarness())->brand->data())))->toContain('"assets":{}');
    });
});

describe('saving', function () {
    it('is refused with 403 read_only while allowAdminChanges is false, writing nothing', function () {
        $h = BrandHarness::site();
        $h->canEdit = false;
        $result = fl_brand_save($h, fl_brand_body($h));

        expect($result['status'])->toBe(403)
            ->and(fl_brand_json($result)['errors'][0]['code'])->toBe('read_only')
            ->and($h->writes)->toBe([])
            ->and(is_file($h->cssPath))->toBeFalse();
        $h->cleanup();
    });

    it('writes the whole Brand as one map and exports the CSS; an unchanged save changes nothing', function () {
        $h = BrandHarness::site();
        $unchanged = fl_brand_save($h, fl_brand_body($h));

        expect($unchanged['status'])->toBe(200)
            ->and($h->writes)->toBe([])
            ->and(file_get_contents($h->cssPath))->toBe(BrandHarness::siteCss());

        $result = fl_brand_save($h, fl_brand_body($h, function (array $b): array {
            // The page posts the ten stops its scale helper generated, as it shows them.
            $b = BrandEdits::group($b, 'primary', 'Primary', '#ff0000', true, 'Acento estructurals');
            $b = BrandEdits::set($b, 'colors', 'primary-500', ['hex' => '#FF0000']);

            return BrandEdits::set($b, 'textStyles', 'body-md', ['sizes' => ['base' => 17]]);
        }));
        $stored = $h->get(Brand::CONFIG_PATH);

        expect($result['status'])->toBe(200)
            ->and($h->writes)->toBe([['set', Brand::CONFIG_PATH]])
            ->and($stored['colors']['primary-500'])->toBe(['group' => 'primary', 'hex' => '#ff0000', 'sortOrder' => 5])
            ->and($stored['colors']['primary-300']['hex'])->toBe(ColorScale::generate('#ff0000')['300'])
            ->and($stored['textStyles']['body-md']['sizes'])->toBe(['base' => 17])
            ->and(array_keys($stored))->toBe(array_keys(BrandHarness::siteConfig()))
            ->and($h->get('fieldsLibrary.presets'))->toBeNull()
            ->and($h->get('fieldsLibrary.brandColors'))->toBeNull()
            ->and(BrandEdits::hex(fl_brand_json($result)['data']['brand'], 'primary-500'))->toBe('#ff0000')
            ->and(file_get_contents($h->cssPath))->toContain('--fl-primary-300: #ff8c8c;')
            ->and(file_get_contents($h->cssPath))->toBe(BrandCss::build($h->brand->current()));
        $h->cleanup();
    });

    it('stores the defaults under the stable default uid on the first save of a site with nothing stored', function () {
        $h = new BrandHarness();
        $result = fl_brand_save($h, fl_brand_body($h));

        expect($result['status'])->toBe(200)
            ->and($h->writes)->toBe([['set', Brand::CONFIG_PATH]])
            ->and($h->get(Brand::CONFIG_PATH))->toBe(BrandModel::toConfig(BrandModel::defaults()))
            ->and($h->get(Brand::CONFIG_PATH . '.uid'))->toBe(StableUid::forPreset('brand', 'default'))
            ->and(file_get_contents($h->cssPath))->toBe(BrandCss::build(BrandModel::defaults()));
        $h->cleanup();
    });

    it('answers 409 version_conflict with the current data when the brand changed meanwhile', function () {
        $h = BrandHarness::site();
        $body = fl_brand_body($h);
        $h->config['fieldsLibrary']['brand']['colors']['neutral-500']['hex'] = '#000000';
        $result = fl_brand_save($h, $body);
        $json = fl_brand_json($result);

        expect($result['status'])->toBe(409)
            ->and($json['errors'][0])->toBe(['path' => 'expectedVersion', 'code' => 'version_conflict', 'message' => 'Brand was changed elsewhere since this page loaded it.'])
            ->and(BrandEdits::hex($json['data']['brand'], 'neutral-500'))->toBe('#000000')
            ->and($h->writes)->toBe([])
            ->and(fl_brand_save($h, ['brand' => $body['brand'], 'expectedVersion' => Brand::version($h->brand->current())])['status'])->toBe(200);
        $h->cleanup();
    });

    it('requires expectedVersion on save and rejects missing or empty versions without writing', function () {
        $h = BrandHarness::site();
        $body = fl_brand_body($h, static fn (array $b): array => BrandEdits::set($b, 'colors', 'neutral-500', ['hex' => '#111111']), false);

        foreach ([null, ''] as $badVersion) {
            $payload = $badVersion === null ? $body : $body + ['expectedVersion' => $badVersion];
            $result = fl_brand_save($h, $payload);
            expect($result['status'])->toBe(400)
                ->and(fl_brand_json($result)['errors'][0]['code'])->toBe('invalid_type')
                ->and($h->writes)->toBe([]);
        }
    });

    it('validates colours, fonts and text styles, with paths the page maps to its inputs, writing nothing', function () {
        $h = BrandHarness::site();
        $result = fl_brand_save($h, fl_brand_body($h, function (array $b): array {
            $b = BrandEdits::set($b, 'colors', 'primary-500', ['hex' => 'red']);
            $b = BrandEdits::group($b, 'sand', ' ', '#d8c3a5');
            $b['gradient']['to'] = 'neutral';
            $b = BrandEdits::set($b, 'fonts', 'principal', ['family' => "Evil'; }", 'source' => 'link', 'url' => 'javascript:alert(1)']);
            $b = BrandEdits::set($b, 'textStyles', 'display', ['weight' => 450]);
            $b = BrandEdits::set($b, 'textStyles', 'h1', ['sizes' => ['base' => 0]]);
            $b = BrandEdits::set($b, 'textStyles', 'caption', ['slug' => 'h1']);
            $b = BrandEdits::set($b, 'spacing', 'md', ['value' => '16']);
            $b = BrandEdits::set($b, 'radius', 'full', ['value' => '']);
            $b['layout']['sectionPy'] = '1px; color: red';
            // A content width of nothing would hide every block's content.
            $b['layout']['sectionMax'] = '0px';

            return $b;
        }));
        $errors = array_map(static fn (array $e): string => "{$e['path']} {$e['code']}", fl_brand_json($result)['errors']);

        expect($result['status'])->toBe(400)
            ->and($errors)->toBe([
                'brand.colorGroups.3.name required',
                'brand.colors.5.hex invalid_value',
                'brand.fonts.0.family invalid_value',
                'brand.fonts.0.url invalid_value',
                'brand.textStyles.0.weight invalid_value',
                'brand.textStyles.1.sizes.base invalid_value',
                'brand.textStyles.7.slug invalid_value',
                'brand.textStyles required',
                'brand.spacing.3.value invalid_value',
                'brand.radius.3.value required',
                'brand.layout.sectionPy invalid_value',
                'brand.layout.sectionMax invalid_value',
                'brand.gradient.to invalid_value',
            ])
            ->and($h->writes)->toBe([]);
    });

    it('requires each font\'s family, and a link font its URL, and rejects a body that is not an object', function () {
        $h = BrandHarness::site();
        $google = fl_brand_save($h, fl_brand_body($h, static fn (array $b): array => BrandEdits::font($b, ['slug' => 'serif', 'family' => ''])));
        $link = fl_brand_save($h, fl_brand_body($h, static fn (array $b): array => BrandEdits::font($b, ['slug' => 'serif', 'family' => '', 'source' => 'link', 'url' => ''])));
        $upload = fl_brand_save($h, fl_brand_body($h, static fn (array $b): array => BrandEdits::font($b, ['slug' => 'serif', 'family' => 'Lora', 'source' => 'upload'])));

        expect(array_column(fl_brand_json($google)['errors'], 'path'))->toBe(['brand.fonts.1.family'])
            ->and(array_column(fl_brand_json($link)['errors'], 'path'))->toBe(['brand.fonts.1.family', 'brand.fonts.1.url'])
            ->and($upload['status'])->toBe(200)
            ->and(array_column(fl_brand_json($upload)['warnings'], 'path'))->toBe(['brand.fonts.1.assetUid'])
            ->and(fl_brand_save($h, 'nope')['status'])->toBe(400)
            ->and(fl_brand_json(fl_brand_save($h, ['brand' => 'x', 'expectedVersion' => Brand::version($h->brand->current())]))['errors'][0])->toBe(['path' => 'brand', 'code' => 'invalid_type', 'message' => 'The brand must be an object.']);
        $h->cleanup();
    });

    it('renames a colour group without changing its slug, which its colours and presets\' tokens name, and stores the groups keyed by slug', function () {
        $h = BrandHarness::site();
        fl_brand_store($h, static fn (array $m): array => BrandEdits::group(BrandEdits::group($m, 'sand', 'Sand', '#d8c3a5'), 'sky', 'Sky', '#87ceeb'));
        $result = fl_brand_save($h, fl_brand_body($h, function (array $b): array {
            $b = BrandEdits::set(BrandEdits::withoutGroup($b, 'sky'), 'colorGroups', 'sand', ['name' => 'Desert sand']);

            return BrandEdits::group($b, 'dune', 'Dune', '#c2b280');
        }));
        $stored = $h->get(Brand::CONFIG_PATH);

        expect($result['status'])->toBe(200)
            ->and($h->writes)->toBe([['set', Brand::CONFIG_PATH]])
            ->and(array_column($h->brand->current()['colorGroups'], 'slug'))->toBe(['primary', 'secondary', 'neutral', 'sand', 'dune'])
            ->and($stored['colorGroups']['sand'])->toBe(['enabled' => true, 'name' => 'Desert sand', 'role' => '', 'sortOrder' => 3])
            ->and($stored['colorGroups'])->not->toHaveKey('sky')
            ->and(array_keys(array_filter($stored['colors'], static fn (array $c): bool => ($c['group'] ?? null) === 'sand')))->toBe(BrandNames::stops(['sand']))
            ->and(preg_grep('/^sky-/', array_keys($stored['colors'])))->toBe([])
            ->and($stored['colors']['dune-500'])->toBe(['group' => 'dune', 'hex' => '#c2b280', 'sortOrder' => 45]);
        $h->cleanup();
    });

    it('warns when a removed colour group is still used by a preset, and still saves', function () {
        $h = BrandHarness::site();
        fl_brand_store($h, static fn (array $m): array => BrandEdits::group($m, 'sand', 'Sand', '#d8c3a5'));
        $h->tokenUsers['sand-500'] = ['hero/split', 'cta/row'];
        $result = fl_brand_save($h, fl_brand_body($h, static fn (array $b): array => BrandEdits::withoutGroup($b, 'sand')));
        $warning = fl_brand_json($result)['warnings'][0];

        expect($result['status'])->toBe(200)
            ->and($warning['code'])->toBe('extra_color_in_use')
            ->and($warning['path'])->toBe('brand.colorGroups')
            ->and($warning['message'])->toContain('“Sand” is removed but 2 preset(s) still use one of its shades, sand-50 to sand-900 (hero/split, cta/row)')
            ->and($h->get(Brand::CONFIG_PATH . '.colorGroups'))->not->toHaveKey('sand')
            ->and(preg_grep('/^sand-/', array_keys($h->get(Brand::CONFIG_PATH . '.colors'))))->toBe([]);
        $h->cleanup();
    });

    it('warns when the saved Brand drops a named colour or a breakpoint value presets use, and still saves (BRAND-TOKENS.md phase 5)', function () {
        $h = BrandHarness::site();
        fl_brand_store($h, static function (array $m): array {
            $m['colors'][] = ['slug' => 'navy-bg', 'group' => null, 'hex' => '#000080', 'name' => 'navy/bg'];
            foreach ($m['textStyles'] as $i => $style) {
                if ($style['slug'] === 'h1') {
                    $m['textStyles'][$i]['sizes']['lg'] = 72;
                }
            }

            return $m;
        });
        $h->tokenUsers['navy-bg'] = ['hero/split'];
        $h->tokenUsers['h1--lg'] = ['cta/row'];
        $result = fl_brand_save($h, fl_brand_body($h, static function (array $b): array {
            $b['colors'] = array_values(array_filter($b['colors'], static fn (array $c): bool => $c['slug'] !== 'navy-bg'));
            foreach ($b['textStyles'] as $i => $style) {
                if ($style['slug'] === 'h1') {
                    unset($b['textStyles'][$i]['sizes']['lg']);
                }
            }

            return $b;
        }));
        $warnings = array_column(fl_brand_json($result)['warnings'] ?? [], null, 'code');

        expect($result['status'])->toBe(200)
            ->and($warnings)->toHaveKey(Brand::W_TOKENS_IN_USE)
            ->and($warnings[Brand::W_TOKENS_IN_USE]['message'])->toContain('navy-bg')
            ->and($warnings[Brand::W_TOKENS_IN_USE]['message'])->toContain('h1--lg')
            ->and($warnings[Brand::W_TOKENS_IN_USE]['message'])->toContain('hero/split')
            ->and($h->get(Brand::CONFIG_PATH . '.colors'))->not->toHaveKey('navy-bg');
        $h->cleanup();
    });

    it('warns when a cleared size drops <style>--<bp> while the style still sets its line height there (the sets apart)', function () {
        $h = BrandHarness::site();
        fl_brand_store($h, static function (array $m): array {
            foreach ($m['textStyles'] as $i => $style) {
                if ($style['slug'] === 'h1') {
                    $m['textStyles'][$i]['sizes']['lg'] = 72;
                    $m['textStyles'][$i]['lineHeights']['lg'] = 1.1;
                }
            }

            return $m;
        });
        $h->tokenUsers['h1--lg'] = ['cta/row'];
        $result = fl_brand_save($h, fl_brand_body($h, static function (array $b): array {
            foreach ($b['textStyles'] as $i => $style) {
                if ($style['slug'] === 'h1') {
                    unset($b['textStyles'][$i]['sizes']['lg']);
                }
            }

            return $b;
        }));
        $warnings = array_column(fl_brand_json($result)['warnings'] ?? [], null, 'code');

        expect($result['status'])->toBe(200)
            ->and($warnings)->toHaveKey(Brand::W_TOKENS_IN_USE)
            ->and($warnings[Brand::W_TOKENS_IN_USE]['message'])->toContain('(h1--lg; cta/row)');
        $h->cleanup();
    });

    it('checks every stop of a removed colour group, not only -50 and -500', function () {
        $h = BrandHarness::site();
        fl_brand_store($h, static fn (array $m): array => BrandEdits::group($m, 'sand', 'Sand', '#d8c3a5'));
        $h->tokenUsers['sand-300'] = ['feature/grid'];
        $result = fl_brand_save($h, fl_brand_body($h, static fn (array $b): array => BrandEdits::withoutGroup($b, 'sand')));
        $warnings = fl_brand_json($result)['warnings'];

        expect($result['status'])->toBe(200)
            ->and(array_column($warnings, 'code'))->toBe(['extra_color_in_use'])
            ->and($warnings[0]['message'])->toContain('1 preset(s) still use one of its shades, sand-50 to sand-900 (feature/grid)');
        $h->cleanup();
    });

    it('lets only an admin set or change a link font\'s stylesheet, and keeps the one the Brand holds (SECURITY-REVIEW-2026-11.md F23)', function () {
        $h = BrandHarness::site();
        $h->admin = false;
        $before = $h->get(Brand::CONFIG_PATH);
        $set = fl_brand_save($h, fl_brand_body($h, static fn (array $b): array => BrandEdits::set($b, 'fonts', 'principal', ['source' => 'link', 'url' => 'https://attacker.invalid/f.css'])));

        expect($set['status'])->toBe(400)
            ->and(fl_brand_json($set)['errors'][0]['path'])->toBe('brand.fonts.0.url')
            ->and($h->get(Brand::CONFIG_PATH))->toBe($before);

        $h->admin = true;
        $byAdmin = fl_brand_save($h, fl_brand_body($h, static fn (array $b): array => BrandEdits::set($b, 'fonts', 'principal', ['source' => 'link', 'url' => 'https://fonts.example/f.css'])));
        $h->admin = false;
        $kept = fl_brand_save($h, fl_brand_body($h));
        $changed = fl_brand_save($h, fl_brand_body($h, static fn (array $b): array => BrandEdits::set($b, 'fonts', 'principal', ['url' => 'https://attacker.invalid/g.css'])));

        expect([$byAdmin['status'], $kept['status'], $changed['status']])->toBe([200, 200, 400]);
        $h->cleanup();
    });

    it('refuses a font asset its user may not view, new to the Brand, as a missing one, and keeps one the Brand holds (SECURITY-REVIEW-2026-11.md F4)', function () {
        $h = BrandHarness::site();
        $uid = '11111111-2222-4333-8444-555555555555';
        $h->assets[$uid] = ['id' => 42, 'uid' => $uid, 'title' => 'DUMMY private contract', 'filename' => 'contract.pdf', 'url' => 'https://site.test/private/contract.pdf'];
        $h->hidden = [$uid];
        $before = $h->get(Brand::CONFIG_PATH);
        $byId = fl_brand_save($h, fl_brand_body($h, static fn (array $b): array => BrandEdits::set($b, 'fonts', 'principal', ['source' => 'upload', 'url' => '', 'assetId' => 42])));
        $byUid = fl_brand_save($h, fl_brand_body($h, static fn (array $b): array => BrandEdits::set($b, 'fonts', 'principal', ['source' => 'upload', 'url' => '', 'assetUid' => $uid])));

        expect([$byId['status'], fl_brand_json($byId)['errors'][0]['message']])->toBe([400, 'No asset has the id 42.'])
            ->and($byUid['status'])->toBe(400)
            ->and(json_encode(fl_brand_json($byUid)))->not->toContain('contract.pdf')
            ->and($h->get(Brand::CONFIG_PATH))->toBe($before);

        $h->config['fieldsLibrary']['brand']['fonts']['principal']['assetUid'] = $uid;
        $kept = fl_brand_save($h, fl_brand_body($h));

        expect($kept['status'])->toBe(200);
        $h->cleanup();
    });

    it('turns a picked asset id into its uid, and warns about an upload font without a file', function () {
        $h = BrandHarness::site();
        $h->assets['11111111-2222-4333-8444-555555555555'] = ['id' => 42, 'uid' => '11111111-2222-4333-8444-555555555555', 'title' => 'Brand Sans', 'filename' => 'brand.woff2', 'url' => 'https://cdn.example/brand.woff2'];
        $picked = fl_brand_save($h, fl_brand_body($h, static fn (array $b): array => BrandEdits::set($b, 'fonts', 'principal', ['family' => 'Brand Sans', 'source' => 'upload', 'url' => '', 'assetId' => 42])));

        expect($picked['status'])->toBe(200)
            ->and($h->get(Brand::CONFIG_PATH . '.fonts.principal.assetUid'))->toBe('11111111-2222-4333-8444-555555555555')
            ->and(fl_brand_json($picked)['data']['brand']['fonts'][0]['assetUid'])->toBe('11111111-2222-4333-8444-555555555555')
            ->and(fl_brand_json($picked)['data']['assets'])->toHaveKey('11111111-2222-4333-8444-555555555555')
            ->and(file_get_contents($h->cssPath))->toContain("src: url('https://cdn.example/brand.woff2') format('woff2');");

        $missing = fl_brand_save($h, fl_brand_body($h, static fn (array $b): array => BrandEdits::set($b, 'fonts', 'principal', ['assetUid' => null])));
        $unknown = fl_brand_save($h, fl_brand_body($h, static fn (array $b): array => BrandEdits::set($b, 'fonts', 'principal', ['assetId' => 7])));

        expect($missing['status'])->toBe(200)
            ->and(fl_brand_json($missing)['warnings'][0]['code'])->toBe('font_file_missing')
            ->and($unknown['status'])->toBe(400)
            ->and(fl_brand_json($unknown)['errors'][0]['path'])->toBe('brand.fonts.0.assetUid');
        $h->cleanup();
    });

    it('warns instead of failing when the CSS file cannot be written', function () {
        $h = BrandHarness::site();
        $h->brand->useCollaborators($h, fn (): bool => true, $h, null, null, '/nonexistent-dir/x/_fl-brand.css');
        $result = fl_brand_save($h, fl_brand_body($h, static fn (array $b): array => BrandEdits::set($b, 'colors', 'neutral-500', ['hex' => '#111111'])));

        expect($result['status'])->toBe(200)
            ->and(fl_brand_json($result)['warnings'][0]['code'])->toBe('css_not_written')
            ->and($h->get(Brand::CONFIG_PATH . '.colors.neutral-500.hex'))->toBe('#111111');
    });
});

describe('export', function () {
    it('writes only when the bytes change, and a dry run never writes', function () {
        $h = BrandHarness::site();
        $dry = $h->brand->exportCss(null, null, true);
        $first = $h->brand->exportCss();
        $second = $h->brand->exportCss();

        expect($dry)->toMatchArray(['changed' => true, 'written' => false])
            ->and($first)->toMatchArray(['changed' => true, 'written' => true])
            ->and($second)->toMatchArray(['changed' => false, 'written' => false])
            ->and(fileperms($h->cssPath) & 0777)->toBe(0644)
            ->and(file_get_contents($h->cssPath))->toBe(BrandHarness::siteCss());
        $h->cleanup();
    });

    it('exports CSS only once on save even when Project Config dispatches handleChanged()', function () {
        $h = BrandHarness::site();
        $pc = new class extends \craft\services\ProjectConfig {
            public function __construct()
            {
            }
        };
        $h->brand->registerConfigHandlers($pc);
        $handlerConfig = new class($h, $pc) implements \celo4ever\fieldslibrary\presets\ConfigStore {
            public function __construct(private BrandHarness $h, private \craft\services\ProjectConfig $pc)
            {
            }

            public function get(string $path): mixed
            {
                return $this->h->get($path);
            }

            public function set(string $path, array $value, string $message, bool $force = false): bool
            {
                $old = $this->h->get($path);
                $this->h->set($path, $value, $message, $force);
                $this->pc->handleChangeEvent(new \craft\events\ConfigEvent([
                    'name' => \craft\services\ProjectConfig::EVENT_UPDATE_ITEM,
                    'path' => $path,
                    'newValue' => $value,
                    'oldValue' => $old,
                ]));

                return true;
            }

            public function remove(string $path, string $message): void
            {
                $this->h->remove($path, $message);
            }
        };
        $exports = 0;
        $brand = new class($exports) extends Brand {
            public function __construct(private int &$count)
            {
                parent::__construct();
            }

            public function exportCss(?array $model = null, ?string $path = null, bool $dryRun = false): array
            {
                $this->count++;

                return parent::exportCss($model, $path, $dryRun);
            }
        };
        $brand->useCollaborators($handlerConfig, fn (): bool => true, $h, null, null, $h->cssPath);
        $brand->registerConfigHandlers($pc);
        $data = fl_brand_json(['body' => ApiEnvelope::success($brand->data())])['data'];
        $body = BrandEdits::set($data['brand'], 'colors', 'neutral-500', ['hex' => '#222222']);
        $saved = ApiEnvelope::fromOutcome($brand->save(['brand' => $body, 'expectedVersion' => $data['version']]));

        expect($saved['status'])->toBe(200)
            ->and($exports)->toBe(1)
            ->and(fileperms($h->cssPath) & 0777)->toBe(0644);
        $h->cleanup();
    });
});

describe('text marks', function () {
    // Pre:  $h holds a Brand; $marks maps uid => a stored mark
    // Post: the Brand stores $marks
    $store = static function (BrandHarness $h, array $marks): void {
        $h->config['fieldsLibrary']['brand']['marks'] = $marks;
    };
    $row = static fn (?string $uid, string $name, array $set = []): array => $set + ['uid' => $uid, 'name' => $name, 'color' => null, 'fill' => null, 'font' => null, 'weight' => null, 'italic' => null, 'letterSpacing' => null, 'size' => null, 'case' => null, 'decoration' => null];

    it('keeps a stored mark\'s class when it is renamed and gives a new one a class unique among the marks', function () use ($store, $row) {
        $h = BrandHarness::site();
        $store($h, ['bbbbbbbb-0000-4000-8000-000000000001' => ['name' => 'Accent', 'slug' => 'accent', 'sortOrder' => 0, 'color' => 'primary-600']]);
        $result = fl_brand_save($h, fl_brand_body($h, function (array $b) use ($row): array {
            $b['marks'] = [
                $row('bbbbbbbb-0000-4000-8000-000000000001', 'Strong accent', ['color' => 'primary-700', 'weight' => 700]),
                $row(null, 'Accent', ['italic' => true]),
                $row(null, 'Glow', ['color' => 'secondary-300']),
            ];

            return $b;
        }));

        expect($result['status'])->toBe(200)
            ->and(array_column($h->brand->current()['marks'], 'slug'))->toBe(['accent', 'accent-2', 'glow'])
            ->and($h->get(Brand::CONFIG_PATH . '.marks.bbbbbbbb-0000-4000-8000-000000000001'))->toBe(['color' => 'primary-700', 'name' => 'Strong accent', 'slug' => 'accent', 'sortOrder' => 0, 'weight' => 700])
            ->and(file_get_contents($h->cssPath))->toContain(".fl-mark-accent {\n  color: var(--fl-primary-700);\n  font-weight: 700;\n}");
        $h->cleanup();
    });

    it('gives a new mark a class no mark it keeps has, a Figma file\'s included', function () use ($row) {
        $h = BrandHarness::site();
        $current = $h->brand->current();
        $current['marks'] = [['uid' => 'bbbbbbbb-0000-4000-8000-000000000009', 'name' => 'Glow', 'slug' => 'glow', 'color' => 'primary-600', 'fill' => null, 'font' => null, 'weight' => null, 'italic' => null, 'letterSpacing' => null, 'size' => null, 'case' => null, 'decoration' => null]];
        $input = fl_brand_body($h)['brand'];
        $input['marks'] = [$row('bbbbbbbb-0000-4000-8000-000000000009', 'Glow', ['color' => 'primary-600']), $row(null, 'Glow', ['italic' => true])];
        $result = (new BrandValidator($current, $h, static fn (): string => 'cccccccc-0000-4000-8000-000000000001'))->validate($input);

        expect($result['errors'])->toBe([])
            ->and(array_column($result['model']['marks'], 'slug'))->toBe(['glow', 'glow-2']);
    });

    it('accepts only what the Brand draws, with paths the page maps to each mark\'s inputs, writing nothing', function () use ($row) {
        $h = BrandHarness::site();
        $result = fl_brand_save($h, fl_brand_body($h, function (array $b) use ($row): array {
            $b['marks'] = [
                $row(null, ' ', ['weight' => 600]),
                $row(null, 'Sand', ['color' => 'sand-500']),
                $row(null, 'Glow', ['color' => 'gradient', 'weight' => 650, 'font' => 'secondary']),
                $row(null, 'Blink', ['decoration' => 'blink', 'case' => 'shout']),
                $row(null, 'Nothing'),
            ];

            return $b;
        }));
        $errors = array_map(static fn (array $e): string => "{$e['path']} {$e['code']}", fl_brand_json($result)['errors']);

        expect($result['status'])->toBe(400)
            ->and($errors)->toBe([
                'brand.marks.0.name required',
                'brand.marks.1.color invalid_value',
                'brand.marks.1 required',
                'brand.marks.2.color invalid_value',
                'brand.marks.2.font invalid_value',
                'brand.marks.2.weight invalid_value',
                'brand.marks.2 required',
                'brand.marks.3.case invalid_value',
                'brand.marks.3.decoration invalid_value',
                'brand.marks.3 required',
                'brand.marks.4 required',
            ])
            ->and($h->writes)->toBe([]);
    });

    it('warns when a removed mark still marks words in content, and still saves; a renamed one keeps its class and warns nothing', function () use ($store, $row) {
        $h = BrandHarness::site();
        $store($h, [
            'bbbbbbbb-0000-4000-8000-000000000001' => ['name' => 'Accent', 'slug' => 'accent', 'sortOrder' => 0, 'color' => 'primary-600'],
            'bbbbbbbb-0000-4000-8000-000000000002' => ['name' => 'Quiet', 'slug' => 'quiet', 'sortOrder' => 1, 'color' => 'neutral-400'],
        ]);
        $h->markUsers = ['fl-mark-accent' => 3, 'fl-mark-quiet' => 2];
        $result = fl_brand_save($h, fl_brand_body($h, function (array $b) use ($row): array {
            $b['marks'] = [$row('bbbbbbbb-0000-4000-8000-000000000002', 'Calm', ['color' => 'neutral-400'])];

            return $b;
        }));
        $warnings = fl_brand_json($result)['warnings'];

        expect($result['status'])->toBe(200)
            ->and(array_column($warnings, 'code'))->toBe(['text_mark_in_use'])
            ->and($warnings[0]['message'])->toContain('“Accent” is removed but the content of 3 element(s) still marks words with it (fl-mark-accent)')
            ->and(array_column($h->brand->current()['marks'], 'slug'))->toBe(['quiet']);
        $h->cleanup();
    });

    it('loads a Figma mark with the class of one of the Brand\'s own as a row the person chooses: refused unchosen, taken with its uid kept, or kept as the Brand has it', function () use ($store) {
        $section = FigmaFoundations::fromExport(fl_bf_export('ILU', 'Ilumnia') + ['paintStyles' => [['name' => 'Marks/Accent', 'paints' => [['type' => 'SOLID', 'variable' => 'V:ink']]]]])['figma'];
        $own = ['bbbbbbbb-0000-4000-8000-000000000001' => ['name' => 'Accent', 'slug' => 'accent', 'sortOrder' => 0, 'color' => 'primary-600']];
        $taken = BrandHarness::site();
        $store($taken, $own);
        $kept = BrandHarness::site();
        $store($kept, $own);
        $plan = $taken->brand->applyFoundations($section, [], [], true);
        $unchosen = $taken->brand->applyFoundations($section, [], [], false);
        $taken->brand->applyFoundations($section, ['mark:accent' => FoundationsMerge::TAKE], [], false);
        $kept->brand->applyFoundations($section, ['mark:accent' => FoundationsMerge::KEEP], [], false);
        $mark = static fn (BrandHarness $h): array => array_intersect_key($h->brand->current()['marks'][0], array_flip(['uid', 'slug', 'color']));

        expect(array_values(array_filter($plan['rows'], static fn (array $r): bool => $r['kind'] === 'mark')))->toHaveCount(1)
            ->and(array_column($plan['rows'], 'status', 'key')['mark:accent'])->toBe(FoundationsMerge::BOTH)
            ->and($unchosen['status'])->toBe('refused')
            ->and($unchosen['errors'])->toBe(['mark:accent changed both in Figma and in the Brand: choose take or keep.'])
            ->and($mark($taken))->toBe(['uid' => 'bbbbbbbb-0000-4000-8000-000000000001', 'slug' => 'accent', 'color' => 'brand-ink'])
            ->and($mark($kept))->toBe(['uid' => 'bbbbbbbb-0000-4000-8000-000000000001', 'slug' => 'accent', 'color' => 'primary-600']);
        $taken->cleanup();
        $kept->cleanup();
    });

    it('answers GET data with the specimens of the marks the Figma file declares, not the Brand\'s own', function () use ($store) {
        $h = BrandHarness::site();
        $store($h, ['bbbbbbbb-0000-4000-8000-000000000001' => ['name' => 'Quiet', 'slug' => 'quiet', 'sortOrder' => 0, 'color' => 'neutral-400']]);
        $section = FigmaFoundations::fromExport(fl_bf_export('ILU', 'Ilumnia') + ['paintStyles' => [['name' => 'Marks/Glow', 'paints' => [['type' => 'SOLID', 'variable' => 'V:ink', 'opacity' => 0.5]]]]])['figma'];
        $before = fl_brand_json(['body' => ApiEnvelope::success($h->brand->data())])['data']['marks'];
        $h->brand->applyFoundations($section, [], [], false);

        expect($before)->toBe([])
            ->and($h->brand->data()['marks'])->toEqual((object) ['glow' => ['name' => 'Glow', 'css' => 'color: color-mix(in srgb, #051b1d 50%, transparent);']])
            ->and(array_column($h->brand->current()['marks'], 'slug'))->toBe(['quiet', 'glow']);
        $h->cleanup();
    });
});

describe('loading a Figma file\'s foundations', function () {
    // Pre:  $fileKey and $fileName name a Figma file, $system its names' prefix
    // Post: returns the FigmaFoundations section of fl_bf_export() for it
    $section = static fn (string $fileKey = 'ILU', string $fileName = 'Ilumnia', string $system = 'brand'): array => FigmaFoundations::fromExport(fl_bf_export($fileKey, $fileName, '#051b1d', $system))['figma'];
    $meta = ['fingerprint' => 'ilu-fingerprint', 'loadedAt' => '2026-11-18T09:00:00Z'];

    it('writes the Brand loaded with every row\'s default once and exports its CSS; the same file again changes nothing', function () use ($section, $meta) {
        $h = BrandHarness::site();
        $first = $h->brand->applyFoundations($section(), [], $meta, false);
        $again = $h->brand->applyFoundations($section(), [], $meta, false);

        expect([$first['status'], $again['status']])->toBe(['saved', 'unchanged'])
            ->and($h->writes)->toBe([['set', Brand::CONFIG_PATH]])
            ->and($first['model'])->toBe($h->brand->current())
            ->and($first['model'])->toBe(FoundationsMerge::apply(BrandHarness::siteModel(), $section(), [], $meta)['model'])
            ->and(array_column($again['rows'], 'status'))->each->toBe(FoundationsMerge::SAME)
            ->and($first['unfilled'])->toBe(FoundationsMerge::unfilled(BrandHarness::siteModel(), $section()))
            ->and($h->brand->current()['source'])->toMatchArray(['fileKey' => 'ILU', 'fileName' => 'Ilumnia'] + $meta)
            ->and((string) file_get_contents($h->cssPath))->toBe($h->brand->css())
            ->and((string) file_get_contents($h->cssPath))->toContain('  --fl-c-brand-ink: #051b1d;');
        $h->cleanup();
    });

    it('writes nothing when the same file is loaded again later, only its time differing', function () use ($section, $meta) {
        $h = BrandHarness::site();
        $h->brand->applyFoundations($section(), [], $meta, false);
        $later = $h->brand->applyFoundations($section(), [], ['loadedAt' => '2026-11-19T09:00:00Z'] + $meta, false);

        expect(array_column($later['rows'], 'status'))->each->toBe(FoundationsMerge::SAME)
            ->and($later['status'])->toBe('unchanged')
            ->and($h->writes)->toHaveCount(1);
        $h->cleanup();
    });

    it('refuses to remove a text style a preset uses by its value at one breakpoint, <slug>--<bp>', function () use ($section, $meta) {
        $h = BrandHarness::site();
        $h->brand->applyFoundations($section(), [], $meta, false);
        $renamed = fl_bf_export('ILU', 'Ilumnia');
        $renamed['textStyles'][0]['name'] = 'brand/Headings/Title';
        $without = FigmaFoundations::fromExport($renamed)['figma'];
        $h->tokenUsers = ['heading-1--lg' => ['hero/split']];

        $used = $h->brand->applyFoundations($without, ['textStyle:heading-1' => FoundationsMerge::REMOVE], $meta, false);

        expect(array_column($used['rows'], 'status', 'key')['textStyle:heading-1'])->toBe(FoundationsMerge::REMOVED)
            ->and($used['status'])->toBe('refused')
            ->and($used['errors'])->toBe(['textStyle:heading-1 is used by hero/split: change them before removing it.'])
            ->and(BrandModel::entry($h->brand->current(), 'textStyles', 'heading-1'))->not->toBeNull();
        $h->cleanup();
    });

    it('refuses to remove a spacing or radius token a preset uses (BRAND-TOKENS.md phase 6)', function (string $kind, string $slug) use ($meta) {
        $h = BrandHarness::site();
        $export = fl_bf_export('ILU', 'Ilumnia');
        $scope = $kind === 'radius' ? ['CORNER_RADIUS'] : ['GAP'];
        $export['variables'][] = ['id' => "V:{$slug}", 'name' => $slug, 'type' => 'FLOAT', 'collection' => 'C:num', 'scopes' => $scope, 'values' => ['n0' => 10]];
        $export['collections'][] = ['id' => 'C:num', 'name' => 'Numbers', 'defaultModeId' => 'n0', 'modes' => [['id' => 'n0', 'name' => 'Value']]];
        $h->brand->applyFoundations(FigmaFoundations::fromExport($export)['figma'], [], $meta, false);
        $without = FigmaFoundations::fromExport(fl_bf_export('ILU', 'Ilumnia'))['figma'];
        $h->tokenUsers = [$slug => ['hero/split']];

        $used = $h->brand->applyFoundations($without, ["{$kind}:{$slug}" => FoundationsMerge::REMOVE], $meta, false);

        expect($used['status'])->toBe('refused')
            ->and($used['errors'])->toBe(["{$kind}:{$slug} is used by hero/split: change them before removing it."]);
        $h->cleanup();
    })->with([['spacing', 'space-10'], ['radius', 'radius-10']]);

    it('removes a Brand radius named like a fixed one although presets use it: they take the fixed radius back', function () use ($meta) {
        $h = BrandHarness::site();
        $export = fl_bf_export('ILU', 'Ilumnia');
        $export['variables'][] = ['id' => 'V:xl', 'name' => 'xl', 'type' => 'FLOAT', 'collection' => 'C:num', 'scopes' => ['CORNER_RADIUS'], 'values' => ['n0' => 16]];
        $export['collections'][] = ['id' => 'C:num', 'name' => 'Numbers', 'defaultModeId' => 'n0', 'modes' => [['id' => 'n0', 'name' => 'Value']]];
        $h->brand->applyFoundations(FigmaFoundations::fromExport($export)['figma'], [], $meta, false);
        $without = FigmaFoundations::fromExport(fl_bf_export('ILU', 'Ilumnia'))['figma'];
        $h->tokenUsers = ['xl' => ['pricing/featured']];

        $removed = $h->brand->applyFoundations($without, ['radius:xl' => FoundationsMerge::REMOVE], $meta, false);

        expect($removed['status'])->toBe('saved')
            ->and($removed['errors'])->toBe([])
            ->and(BrandModel::entry($h->brand->current(), 'radius', 'xl'))->toBeNull();
        $h->cleanup();
    });

    it('answers with the notes of what the file holds that the Brand cannot, and loads the rest', function () use ($meta) {
        $h = BrandHarness::site();
        $export = fl_bf_export('ILU', 'Ilumnia');
        $export['variables'][] = ['id' => 'V:scrim', 'name' => 'brand/scrim', 'type' => 'COLOR', 'collection' => 'C:color', 'values' => ['c0' => '#00000080']];
        $loaded = $h->brand->applyFoundations(FigmaFoundations::fromExport($export)['figma'], [], $meta, false);

        expect($loaded['status'])->toBe('saved')
            ->and($loaded['notes'])->toHaveCount(1)
            ->and($loaded['notes'][0])->toStartWith('The colour “brand/scrim” (#00000080) has transparency')
            ->and(BrandModel::entry($h->brand->current(), 'colors', 'brand-scrim'))->toBeNull()
            ->and(BrandModel::entry($h->brand->current(), 'colors', 'brand-ink'))->not->toBeNull();
        $h->cleanup();
    });

    it('names the Figma file the Brand was loaded from, and none before a load', function () use ($section, $meta) {
        $h = BrandHarness::site();
        $before = $h->brand->sourceFileKey();
        $h->brand->applyFoundations($section(), [], $meta, false);

        expect([$before, $h->brand->sourceFileKey()])->toBe([null, 'ILU']);
    });

    it('plans a load on a dry run, writing nothing, even while read-only, and refuses to write one while read-only', function () use ($section, $meta) {
        $h = BrandHarness::site();
        $plan = $h->brand->applyFoundations($section(), [], $meta, true);
        $h->canEdit = false;
        $readOnlyPlan = $h->brand->applyFoundations($section(), [], $meta, true);
        $readOnly = $h->brand->applyFoundations($section(), [], $meta, false);

        expect([$plan['status'], $readOnlyPlan['status'], $readOnly['status']])->toBe(['planned', 'planned', 'read_only'])
            ->and($plan['model']['source']['fileKey'])->toBe('ILU')
            ->and($readOnly['model'])->toBe(BrandHarness::siteModel())
            ->and($h->writes)->toBe([])
            ->and($h->brand->current())->toBe(BrandHarness::siteModel());
    });

    it('removes a token Figma no longer has only when asked, and refuses while a preset uses it, writing nothing', function () use ($section, $meta) {
        $h = BrandHarness::site();
        $h->brand->applyFoundations($section(), [], $meta, false);
        $h->writes = [];
        $h->tokenUsers = ['brand-ink' => ['hero/split']];
        $area = $section('AREA', 'Area', 'area');
        $used = $h->brand->applyFoundations($area, ['color:brand-ink' => FoundationsMerge::REMOVE], $meta, false);
        $writes = $h->writes;
        $h->tokenUsers = [];
        $kept = $h->brand->applyFoundations($area, [], $meta, true);
        $removed = $h->brand->applyFoundations($area, ['color:brand-ink' => FoundationsMerge::REMOVE], $meta, false);
        $named = static fn (array $model): array => array_column(array_filter($model['colors'], static fn (array $c): bool => $c['group'] === null), 'slug');

        expect($used['status'])->toBe('refused')
            ->and($used['errors'])->toBe(['color:brand-ink is used by hero/split: change them before removing it.'])
            ->and($writes)->toBe([])
            ->and(array_column($kept['rows'], 'status', 'key'))->toMatchArray(['color:brand-ink' => FoundationsMerge::REMOVED, 'color:area-ink' => FoundationsMerge::NEW])
            ->and($named($kept['model']))->toBe(['brand-ink', 'area-ink'])
            ->and($removed['status'])->toBe('saved')
            ->and($named($h->brand->current()))->toBe(['area-ink']);
        $h->cleanup();
    });

    it('refuses to remove a mark content still marks words with', function () use ($meta) {
        $h = BrandHarness::site();
        $marked = FigmaFoundations::fromExport(fl_bf_export('ILU', 'Ilumnia') + ['paintStyles' => [['name' => 'Marks/Glow', 'paints' => [['type' => 'SOLID', 'variable' => 'V:ink']]]]])['figma'];
        $h->brand->applyFoundations($marked, [], $meta, false);
        $h->markUsers = ['fl-mark-glow' => 2];
        $answer = $h->brand->applyFoundations(FigmaFoundations::fromExport(fl_bf_export('ILU', 'Ilumnia'))['figma'], ['mark:glow' => FoundationsMerge::REMOVE], $meta, false);

        expect($answer['status'])->toBe('refused')
            ->and($answer['errors'])->toBe(['mark:glow is used by content: change them before removing it.'])
            ->and(array_column($h->brand->current()['marks'], 'slug'))->toBe(['glow']);
        $h->cleanup();
    });

    it('refuses a load whose Brand does not validate, whose file names a colour as a control\'s own, or whose choices the merge refuses, writing nothing', function () use ($section, $meta) {
        $h = BrandHarness::site();
        $huge = fl_bf_export('H', 'Huge');
        $huge['variables'][1]['values']['d'] = 500;
        $tooLarge = $h->brand->applyFoundations(FigmaFoundations::fromExport($huge)['figma'], [], $meta, false);
        $export = fl_bf_export('R', 'Reserved');
        $export['variables'][0]['name'] = 'transparent';
        $reserved = $h->brand->applyFoundations(FigmaFoundations::fromExport($export)['figma'], [], $meta, false);
        $unknown = $h->brand->applyFoundations($section(), ['color:gone' => FoundationsMerge::TAKE], $meta, false);

        expect($tooLarge['status'])->toBe('refused')
            ->and($tooLarge['errors'])->toBe(['brand.textStyles.8.sizes.lg: Size must be between 1 and 400 px.'])
            ->and($reserved['status'])->toBe('refused')
            ->and($reserved['errors'])->toBe(['The colour “transparent” is named as one of the colours the controls offer beside the Brand\'s (“transparent”): rename it in Figma.'])
            ->and($unknown['status'])->toBe('refused')
            ->and($unknown['errors'])->toBe(['color:gone is no row of this load.'])
            ->and($h->writes)->toBe([]);
    });
});

it('builds the current model once per stored map, and again once the map changes', function () {
    $h = \celo4ever\fieldslibrary\tests\Brand\Support\BrandHarness::site();
    $first = $h->brand->current();

    expect($h->brand->current())->toBe($first);
    $model = $first;
    $model['layout']['sectionMax'] = '1200px';
    $h->config['fieldsLibrary']['brand'] = \celo4ever\fieldslibrary\brand\BrandModel::toConfig($model);
    expect($h->brand->current()['layout']['sectionMax'])->toBe('1200px');
});
