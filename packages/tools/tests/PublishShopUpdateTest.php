<?php
/**
 * NOTICE OF LICENSE
 *
 * This source file is subject to the MIT License
 * that is bundled with this package in the file LICENSE.md.
 * It is also available through the world-wide-web at this URL:
 * https://opensource.org/licenses/MIT
 *
 * @author    George van Engers | PrestaHaven.com
 * @copyright Since 2026 George van Engers
 * @license   https://opensource.org/licenses/MIT MIT License
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * `ps-module publish shop --update` against a fake PrestaShop webservice (tests/Support/fake-webservice.php, run by
 * PHP's built-in server): texts in every language, images replaced with the cover first, nothing else changed, and
 * the failure paths.
 */
final class PublishShopUpdateTest extends TestCase
{
    /** @var resource|null the built-in server */
    private static $server;

    private static string $url = '';

    private static string $stateFile = '';

    private string $repo = '';

    /**
     * Starts the fake webservice once for all tests.
     */
    public static function setUpBeforeClass(): void
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        self::assertNotFalse($socket);
        $port = (int) substr((string) strrchr((string) stream_socket_get_name($socket, false), ':'), 1);
        fclose($socket);
        self::$stateFile = sys_get_temp_dir() . '/ps-module-fake-ws-' . getmypid() . '.json';
        file_put_contents(self::$stateFile, '{}');
        $env = getenv() + ['FAKE_WS_STATE' => self::$stateFile];
        $env['FAKE_WS_STATE'] = self::$stateFile;
        $null = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
        $server = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", __DIR__ . '/Support/fake-webservice.php'], [0 => ['file', $null, 'r'], 1 => ['file', $null, 'w'], 2 => ['file', $null, 'w']], $pipes, __DIR__ . '/Support', $env);
        self::assertIsResource($server);
        self::$server = $server;
        self::$url = "http://127.0.0.1:$port";
        for ($i = 0; $i < 100; ++$i) {
            $probe = @fsockopen('127.0.0.1', $port);
            if ($probe !== false) {
                fclose($probe);

                return;
            }
            usleep(50000);
        }
        self::fail('the fake webservice did not start');
    }

    /**
     * Stops the fake webservice.
     */
    public static function tearDownAfterClass(): void
    {
        if (is_resource(self::$server)) {
            proc_terminate(self::$server);
            proc_close(self::$server);
        }
        @unlink(self::$stateFile);
    }

    /**
     * A module repository with texts in en and nl, a cover and two framed screenshots; a shop with product #12.
     */
    protected function setUp(): void
    {
        $this->repo = str_replace('\\', '/', sys_get_temp_dir()) . '/ps-module-shop-test-' . bin2hex(random_bytes(4));
        $files = [
            'module.spec.json' => json_encode(['display_name' => 'Price Drop Alerts', 'description' => 'Emails when a price drops.']),
            'i18n.json' => json_encode(['source' => 'en', 'languages' => ['nl']]),
            'i18n/nl.json' => json_encode(['strings' => ['ModulesHeavenfooAdmin' => ['Price Drop Alerts' => 'Prijsdalingsmeldingen', 'Emails when a price drops.' => ['text' => 'Mails als een prijs daalt.']]]]),
            'docs/docs.json' => json_encode(['marketing' => ['price' => 69.99], 'screenshots' => [['id' => 'front'], ['id' => 'configure']]]),
            'docs/content/en/marketing.json' => json_encode(['description' => "New **version**.\n\nSecond paragraph.", 'features' => ['Double opt-in']]),
            'docs/content/nl/marketing.json' => json_encode(['description' => 'Nieuwe versie.', 'features' => ['Dubbele opt-in']]),
            'docs/marketing/cover-1000.png' => 'png',
            'docs/framed/en/front.png' => 'png',
            'docs/framed/en/configure.png' => 'png',
            'heavenfoo/heavenfoo.php' => '<?php $this->version = \'1.1.0\';',
        ];
        foreach ($files as $file => $content) {
            @mkdir(dirname("$this->repo/$file"), 0777, true);
            file_put_contents("$this->repo/$file", (string) $content);
        }
        putenv('SALES_SHOP_URL=' . self::$url);
        putenv('SALES_SHOP_WEBSERVICE_KEY=TESTKEY0123456789');
        $this->writeState($this->shopState());
    }

    /**
     * Removes the module repository and the settings.
     */
    protected function tearDown(): void
    {
        putenv('SALES_SHOP_URL');
        putenv('SALES_SHOP_WEBSERVICE_KEY');
        $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->repo, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($items as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($this->repo);
    }

    /**
     * Every shop language gets the module text in its language, or English when the module has none.
     */
    public function testUpdateReplacesTheTextsInEveryShopLanguage(): void
    {
        [$code] = $this->runUpdate();

        $product = $this->state()['products']['12'];
        self::assertSame(0, $code);
        self::assertSame(['1' => 'Price Drop Alerts', '2' => 'Prijsdalingsmeldingen', '3' => 'Price Drop Alerts'], $this->texts($product['lang']['name']));
        self::assertSame(['1' => '<p>Emails when a price drops.</p>', '2' => '<p>Mails als een prijs daalt.</p>', '3' => '<p>Emails when a price drops.</p>'], $this->texts($product['lang']['description_short']));
        self::assertSame("<p>New <strong>version</strong>.</p>\n<p>Second paragraph.</p>\n<ul>\n<li>Double opt-in</li>\n</ul>\n", $product['lang']['description']['1']);
        self::assertSame("<p>Nieuwe versie.</p>\n<ul>\n<li>Dubbele opt-in</li>\n</ul>\n", $product['lang']['description']['2']);
        self::assertSame(['1' => 'old-name', '2' => 'old-name', '3' => 'old-name'], $this->texts($product['lang']['link_rewrite']), 'the friendly URL of an existing product never changes');
        self::assertSame('Prijsdalingsmeldingen', $product['lang']['meta_title']['2']);
        self::assertSame('Mails als een prijs daalt.', $product['lang']['meta_description']['2']);
    }

    /**
     * The new images replace the old ones in docs order, the cover first; old images go only after the texts are saved.
     */
    public function testUpdateReplacesTheImagesWithTheCoverFirst(): void
    {
        $this->runUpdate();

        $state = $this->state();
        $images = array_filter($state['images'], static fn (array $i): bool => $i['product'] === '12');
        self::assertSame(['cover-1000.png', 'front.png', 'configure.png'], array_column(array_values($images), 'file'));
        self::assertSame([102, 103, 104], array_keys($images), 'the old images #100 and #101 are removed');
        self::assertTrue($images[102]['cover']);
        self::assertFalse($images[103]['cover'] || $images[104]['cover']);
        $order = array_values(array_filter($state['log'], static fn (string $l): bool => !str_starts_with($l, 'GET') && (str_contains($l, 'images/products') || str_contains($l, ' products/'))));
        self::assertSame(['POST images/products/12', 'POST images/products/12', 'POST images/products/12', 'PUT products/12', 'DELETE images/products/12/100', 'DELETE images/products/12/101', 'PUT products/12'], $order, 'upload, texts, remove the old images, then the cover');
    }

    /**
     * Price, tax rule, category, active state, stock and the other fields come back as they were; read-only fields are never sent.
     */
    public function testUpdateChangesNothingElse(): void
    {
        $before = $this->state()['products']['12'];

        $this->runUpdate(false, ['texts', 'images', 'features', 'category', 'changelog', 'extra']);

        $after = $this->state()['products']['12'];
        self::assertSame($before['fields'], $after['fields'], 'price, tax rule, category, active state, visibility, reference ... as they were');
        self::assertSame($before['categories'], $after['categories']);
        self::assertSame($before['stock'], $after['stock']);
        self::assertSame(['id' => '9', 'id_feature_value' => '90'], $after['features'][0], 'other features stay');
        self::assertNotContains('5', array_column($after['features'], 'id'), 'the plain feature Multistore is taken off');
        $names = [];
        foreach ($after['features'] as $feature) {
            $names[] = $this->state()['features'][$feature['id']]['name'][0]['value'] ?? '?';
        }
        self::assertSame(['Compatibility', 'PrestaShop versions', 'Multistore compatible', 'Supported languages', 'Supported languages', 'Has overrides'], $names);
        foreach ($this->state()['puts'] as $put) {
            self::assertStringNotContainsString('<manufacturer_name', $put);
            self::assertStringNotContainsString('<position_in_category', $put);
            self::assertStringNotContainsString('<new>', $put);
            self::assertStringNotContainsString('<categories', $put, 'the categories of a product that has them are left alone');
            self::assertStringNotContainsString('<product_bundle', $put);
            self::assertStringNotContainsString('<stock_availables', $put);
        }
    }

    /**
     * A product that still has the technical name as reference gets the short one (H + initials, unique).
     */
    public function testTheOldTechnicalReferenceBecomesTheShortOne(): void
    {
        $this->runUpdate(false, ['reference']);

        $reference = $this->state()['products']['12']['fields']['reference'];
        self::assertSame(publish_shop_reference(basename($this->repo), []), $reference);
        self::assertStringStartsWith('H', $reference);
    }

    /**
     * The changelog follows CHANGELOG.md: a new version is added, a changed one updated, the English text in every
     * shop language; a version that is not in CHANGELOG.md stays. Without Product Changelog the part is skipped.
     */
    public function testTheChangelogIsKeptInSync(): void
    {
        file_put_contents("$this->repo/CHANGELOG.md", "# Changelog\n\n## [1.1.0] - 2026-11-19\n\nPrice alerts for combinations.\n\n### Toegevoegd\n- Intern.\n\n## [1.0.0] - 2026-10-21\n\nFirst release.\n");
        [$code, $output] = $this->runUpdate(false, ['changelog']);
        self::assertSame(0, $code);
        self::assertStringContainsString('skipped: the shop has no heavenproductchangelog_entries', $output);

        $state = $this->shopState();
        $state['changelog_module'] = true;
        $state['changelog'] = [
            '1' => ['id' => '1', 'id_product' => '12', 'version' => '1.0.0', 'date' => '2026-10-21', 'text' => [['id' => '1', 'value' => 'Old text']]],
            '2' => ['id' => '2', 'id_product' => '12', 'version' => '0.9.0', 'date' => '2026-01-01', 'text' => [['id' => '1', 'value' => 'Made by hand']]],
        ];
        $this->writeState($state);

        [$code, $output] = $this->runUpdate(false, ['changelog']);

        $entries = array_column($this->state()['changelog'], null, 'version');
        self::assertSame(0, $code);
        self::assertStringContainsString('changelog: update 1.0.0, add 1.1.0', $output);
        self::assertSame([['id' => '1', 'value' => 'First release.'], ['id' => '2', 'value' => 'First release.'], ['id' => '3', 'value' => 'First release.']], $entries['1.0.0']['text']);
        self::assertSame(['12', '2026-11-19', 'Price alerts for combinations.'], [$entries['1.1.0']['id_product'], $entries['1.1.0']['date'], $entries['1.1.0']['text'][2]['value']]);
        self::assertSame('Made by hand', $entries['0.9.0']['text'][0]['value']);

        [, $output] = $this->runUpdate(false, ['changelog']);
        self::assertStringContainsString('changelog: already in sync', $output);
    }

    /**
     * The FAQ of faq.json goes into the FAQ module: new questions added, changed ones updated, removed ones deleted,
     * hand-made items (no key) left alone; each shop language gets its own text, English when the module has none.
     */
    public function testTheFaqIsKeptInSync(): void
    {
        $faq = static fn (string $iso, string $prefix): string => (string) json_encode(['_meta' => ['module' => 'heavenfoo', 'version' => '1.1.0', 'language' => $iso], 'items' => [
            ['id' => 'multistore', 'question' => "$prefix multistore?", 'answer' => "Yes.\n\n- per shop"],
            ['id' => 'uninstall', 'question' => "$prefix uninstall?", 'answer' => 'Everything is removed.'],
        ]]);
        file_put_contents("$this->repo/docs/content/en/faq.json", $faq('en', 'Does it work with'));
        file_put_contents("$this->repo/docs/content/nl/faq.json", $faq('nl', 'Werkt het met'));
        $state = $this->shopState();
        $state['faq_module'] = true;
        $state['faq'] = [
            '1' => ['id' => '1', 'id_product' => '12', 'key' => 'uninstall', 'position' => '5', 'question' => [['id' => '1', 'value' => 'Old']], 'answer' => [['id' => '1', 'value' => 'Old']]],
            '2' => ['id' => '2', 'id_product' => '12', 'key' => 'gone', 'position' => '1', 'question' => [['id' => '1', 'value' => 'Removed?']], 'answer' => [['id' => '1', 'value' => 'Yes']]],
            '3' => ['id' => '3', 'id_product' => '12', 'key' => '', 'position' => '9', 'question' => [['id' => '1', 'value' => 'By hand']], 'answer' => [['id' => '1', 'value' => 'Stays']]],
        ];
        $state['next_faq'] = 3;
        $this->writeState($state);

        [$code, $output] = $this->runUpdate(false, ['faq']);

        $items = array_column($this->state()['faq'], null, 'key');
        self::assertSame(0, $code);
        self::assertStringContainsString('faq: add 1, update 1, remove 1', $output);
        self::assertSame(['', 'multistore', 'uninstall'], array_keys($items) === [] ? [] : (static function (array $k): array {
            sort($k);

            return $k;
        })(array_keys($items)));
        self::assertSame([['id' => '1', 'value' => 'Does it work with multistore?'], ['id' => '2', 'value' => 'Werkt het met multistore?'], ['id' => '3', 'value' => 'Does it work with multistore?']], $items['multistore']['question']);
        self::assertSame('<p>Yes.</p><ul><li>per shop</li></ul>', $items['multistore']['answer'][0]['value']);
        self::assertSame(['0', '1', '1'], [$items['multistore']['position'], $items['uninstall']['position'], $items['multistore']['active']]);
        self::assertSame('Stays', $items['']['answer'][0]['value']);

        [, $output] = $this->runUpdate(false, ['faq']);
        self::assertStringContainsString('faq: already in sync', $output);
    }

    /**
     * --only=images touches only the images: texts and features stay.
     */
    public function testOnlyTheChosenPartsAreWritten(): void
    {
        $before = $this->state()['products']['12'];

        [$code, $output] = $this->runUpdate(false, ['images']);

        $after = $this->state()['products']['12'];
        self::assertSame(0, $code);
        self::assertSame($before['lang'], $after['lang']);
        self::assertSame($before['features'], $after['features']);
        self::assertStringContainsString('parts: images', $output);
        self::assertCount(3, array_filter($this->state()['images'], static fn (array $i): bool => $i['product'] === '12'));
    }

    /**
     * The step shop is recorded for the version, and the manual steps are printed.
     */
    public function testUpdateRecordsTheStep(): void
    {
        [, $output] = $this->runUpdate();

        $recorded = json_decode((string) file_get_contents("$this->repo/.cache/publish/1.1.0.json"), true);
        self::assertStringContainsString('product #12 updated', $recorded['shop']['note']);
        self::assertStringContainsString('The zip follows through PrestaHaven Sales Sync', $output);
        self::assertStringContainsString('Activate the product when it is ready', $output);
    }

    /**
     * Without a product with the module reference nothing is written and the exit code is 1.
     */
    public function testUpdateWithoutProductStopsWithExitOne(): void
    {
        $state = $this->shopState();
        $state['products'] = [];
        $this->writeState($state);

        [$code, $output] = $this->runUpdate();

        self::assertSame(1, $code);
        self::assertStringContainsString('has no product for heavenfoo', $output);
        self::assertSame([], $this->writes());
    }

    /**
     * A key without products PUT or images DELETE stops the update before anything is written.
     */
    public function testAMissingPermissionStopsBeforeAnyWrite(): void
    {
        $state = $this->shopState();
        $state['denied'] = ['images delete', 'products put'];
        $this->writeState($state);

        [$code, $output] = $this->runUpdate();

        self::assertSame(1, $code);
        self::assertStringContainsString('The webservice key lacks: products PUT, images DELETE', $output);
        self::assertSame([], $this->writes());
    }

    /**
     * A dry run only reads: it shows what would change and records nothing.
     */
    public function testDryRunChangesNothing(): void
    {
        $before = $this->state();

        [$code, $output] = $this->runUpdate(true);

        $after = $this->state();
        self::assertSame(0, $code);
        self::assertSame([], $this->writes());
        self::assertSame($before['products'], $after['products']);
        self::assertSame($before['images'], $after['images']);
        self::assertStringContainsString('new text in 3 of 3 language(s)', $output);
        self::assertStringContainsString('replace the 2 current one(s): #100 #101', $output);
        self::assertStringContainsString('Dry run: nothing changed.', $output);
        self::assertFileDoesNotExist("$this->repo/.cache/publish/1.1.0.json");
    }

    /**
     * A failed upload removes the uploads of the run again and keeps the old images, the cover and the texts.
     */
    public function testAFailedImageUploadKeepsTheOldImagesAndTexts(): void
    {
        $state = $this->shopState();
        $state['fail']['upload_at'] = 2;
        $this->writeState($state);

        try {
            $this->runUpdate();
            self::fail('a failed upload must stop the update');
        } catch (RuntimeException $e) {
            self::assertStringContainsString('image front.png not uploaded', $e->getMessage());
            self::assertStringContainsString('Product #12 is unchanged', $e->getMessage());
        }

        $after = $this->state();
        self::assertSame([100, 101], array_keys($after['images']), 'old images kept, the upload of this run removed again');
        self::assertTrue($after['images'][100]['cover']);
        self::assertSame('Old name', $after['products']['12']['lang']['name']['1']);
        self::assertNotContains('PUT products/12', $after['log']);
        self::assertNotContains('DELETE images/products/12/100', $after['log']);
    }

    /**
     * A PUT the shop refuses leaves the product exactly as it was.
     */
    public function testARefusedPutRemovesTheNewImagesAgain(): void
    {
        $state = $this->shopState();
        $state['fail']['put'] = true;
        $this->writeState($state);

        try {
            $this->runUpdate();
            self::fail('a refused PUT must stop the update');
        } catch (RuntimeException $e) {
            self::assertStringContainsString('the shop refused the product changes', $e->getMessage());
        }

        $after = $this->state();
        self::assertSame([100, 101], array_keys($after['images']));
        self::assertTrue($after['images'][100]['cover']);
        self::assertSame($this->shopState()['products']['12'], $after['products']['12']);
    }

    /**
     * The PUT body: read-only fields out, only the given languages changed, the feature value replaced, the cover set or left out.
     */
    public function testUpdateXmlLeavesOutReadOnlyFieldsAndSetsTheCover(): void
    {
        $doc = new DOMDocument();
        $doc->loadXML('<prestashop><product><id>7</id><manufacturer_name>X</manufacturer_name><price>5.000000</price><id_default_image>3</id_default_image><name><language id="1">Old</language><language id="2">Oud</language></name><associations><product_features><product_feature><id>5</id><id_feature_value>51</id_feature_value></product_feature></product_features></associations></product></prestashop>');

        $xml = publish_shop_update_xml($doc, ['name' => [1 => 'New']], [['feature' => 5, 'value' => 50, 'label' => 'Multistore: Yes']], 9, ['manufacturer_name']);
        $withoutCover = publish_shop_update_xml($doc, [], [], 0, []);

        self::assertStringNotContainsString('manufacturer_name', $xml);
        self::assertStringContainsString('<price>5.000000</price>', $xml);
        self::assertStringContainsString('<language id="1">New</language><language id="2">Oud</language>', $xml);
        self::assertStringContainsString('<id_default_image>9</id_default_image>', $xml);
        self::assertStringContainsString('<product_feature><id>5</id><id_feature_value>50</id_feature_value></product_feature>', $xml);
        self::assertStringNotContainsString('<id_feature_value>51', $xml);
        self::assertStringNotContainsString('id_default_image', $withoutCover);
        self::assertStringNotContainsString('<associations', $withoutCover, 'without features no association is sent: the shop keeps them all');
    }

    /**
     * Creating still sends every text field (the texts are shared with --update).
     */
    public function testCreateXmlStillHasEveryText(): void
    {
        $plan = ['module' => 'heavenfoo', 'source' => 'en', 'name' => ['en' => 'Foo'], 'short' => ['en' => 'Short'], 'description' => ['en' => '<p>Long</p>'], 'price' => 10.0];
        $schema = ['fields' => ['reference', 'active', 'price', 'name', 'description_short', 'description', 'link_rewrite', 'meta_title', 'meta_description'], 'associations' => []];

        $xml = publish_shop_product_xml($plan, [1 => ['iso' => 'en', 'name' => 'English', 'module' => 'en']], $schema, [], 2, 0);

        foreach (['<name><language id="1">Foo</language>', '<link_rewrite><language id="1">foo</language>', '<meta_description><language id="1">Short</language>', '<active>0</active>'] as $part) {
            self::assertStringContainsString($part, $xml);
        }
    }

    /**
     * With the module Language-Specific Product Images in the shop, every screenshot comes in the languages the module
     * has frames for; each image gets its shop languages and its caption, the cover is for every language.
     */
    public function testWithTheImageLanguagesModuleEveryShopLanguageGetsItsOwnFrames(): void
    {
        $this->addLanguageFrames();
        $state = $this->shopState();
        $state['image_languages_module'] = true;
        $this->writeState($state);

        [$code, $output] = $this->runUpdate();

        $after = $this->state();
        $images = array_filter($after['images'], static fn (array $i): bool => $i['product'] === '12');
        self::assertSame(0, $code, $output);
        self::assertSame([102, 103, 104, 105], array_keys($images), 'cover, front (en + de), front (nl), configure (every language)');
        self::assertTrue($images[102]['cover']);
        self::assertSame([
            '102' => ['languages' => [], 'legends' => ['en' => 'Price Drop Alerts', 'nl' => 'Prijsdalingsmeldingen', 'de' => 'Price Drop Alerts']],
            '103' => ['languages' => ['en', 'de'], 'legends' => ['en' => 'See the alert', 'de' => 'See the alert']],
            '104' => ['languages' => ['nl'], 'legends' => ['nl' => 'Bekijk de melding']],
            '105' => ['languages' => [], 'legends' => ['en' => 'Settings', 'nl' => 'Settings', 'de' => 'Settings']],
        ], $after['image_languages']);
        self::assertStringContainsString('languages and captions set for 4/4 image(s)', $output);
        self::assertStringContainsString('front.png (nl)', $output);
    }

    /**
     * Without PUT on heavenlangimages_images the update works as before: the English frames for every language.
     */
    public function testWithoutPermissionForImageLanguagesEveryLanguageGetsTheEnglishFrames(): void
    {
        $this->addLanguageFrames();
        $state = $this->shopState();
        $state['image_languages_module'] = true;
        $state['denied'] = ['heavenlangimages_images put'];
        $this->writeState($state);

        [$code, $output] = $this->runUpdate();

        $images = array_filter($this->state()['images'], static fn (array $i): bool => $i['product'] === '12');
        self::assertSame(0, $code);
        self::assertCount(3, $images);
        self::assertArrayNotHasKey('image_languages', $this->state());
        self::assertStringContainsString('every language: the shop has no heavenlangimages_images resource with GET and PUT', $output);
    }

    /**
     * A refused language PUT keeps the image (for every language) and becomes a manual step; the update goes on.
     */
    public function testARefusedImageLanguagePutIsAManualStep(): void
    {
        $this->addLanguageFrames();
        $state = $this->shopState();
        $state['image_languages_module'] = true;
        $state['fail']['image_languages_at'] = 2;
        $this->writeState($state);

        [$code, $output] = $this->runUpdate();

        self::assertSame(0, $code);
        self::assertCount(3, $this->state()['image_languages']);
        self::assertStringContainsString('languages and captions set for 3/4 image(s)', $output);
        self::assertStringContainsString('1 image(s) without their languages', $output);
    }

    /**
     * Captions are made acceptable for PrestaShop: one line, no < > = { }, at most 128 characters.
     */
    public function testLegendCleansTheCaption(): void
    {
        self::assertSame('A b c', publish_shop_legend("A <b>\nc"));
        self::assertSame('x y', publish_shop_legend('x = y'));
        self::assertSame(128, mb_strlen(publish_shop_legend(str_repeat('é', 200))));
        self::assertSame('', publish_shop_legend(" \t "));
    }

    /**
     * The PUT body of heavenlangimages_images: iso codes, an empty list for every language, captions as CDATA.
     */
    public function testImageLanguagesXml(): void
    {
        $xml = publish_shop_image_languages_xml(['nl', 'de'], ['nl' => 'Voorkant & meer']);
        $all = publish_shop_image_languages_xml([], []);

        self::assertStringContainsString('<languages><language><iso_code>nl</iso_code></language><language><iso_code>de</iso_code></language></languages>', $xml);
        self::assertStringContainsString('<legend><iso_code>nl</iso_code><value><![CDATA[Voorkant & meer]]></value></legend>', $xml);
        self::assertStringContainsString('<heavenlangimages_image><languages/></heavenlangimages_image>', $all);
    }

    /**
     * Dutch frames for one screenshot and the captions of both languages.
     */
    private function addLanguageFrames(): void
    {
        $files = [
            'docs/framed/nl/front.png' => 'png',
            'docs/content/en/screenshots.json' => json_encode(['front' => ['title' => 'See the alert'], 'configure' => ['title' => 'Settings']]),
            'docs/content/nl/screenshots.json' => json_encode(['front' => ['title' => 'Bekijk de melding'], 'configure' => ['title' => 'Instellingen']]),
        ];
        foreach ($files as $file => $content) {
            @mkdir(dirname("$this->repo/$file"), 0777, true);
            file_put_contents("$this->repo/$file", (string) $content);
        }
    }

    /**
     * Runs publish shop --update on the test repository; returns the exit code and the output.
     *
     * @return array{0: int, 1: string}
     */
    private function runUpdate(bool $dryRun = false, array $parts = PUBLISH_SHOP_PARTS): array
    {
        $ctx = publish_context($this->repo, $this->repo . '/heavenfoo');
        ob_start();
        try {
            $code = publish_cmd_shop($ctx, $dryRun, false, true, $parts);
        } finally {
            $output = (string) ob_get_clean();
        }

        return [$code, $output];
    }

    /**
     * The shop: languages en, nl and de (no module texts: English), product #12 with two images (#100 the cover), the
     * feature Multistore (#5) with values Yes (#50) and No (#51, on the product) and another feature (#9).
     *
     * @return array<string, mixed>
     */
    private function shopState(): array
    {
        $old = static fn (string $text): array => ['1' => $text, '2' => $text, '3' => $text];

        return [
            'languages' => [
                ['id' => 1, 'iso_code' => 'en', 'language_code' => 'en-us', 'name' => 'English'],
                ['id' => 2, 'iso_code' => 'nl', 'language_code' => 'nl-nl', 'name' => 'Nederlands'],
                ['id' => 3, 'iso_code' => 'de', 'language_code' => 'de-de', 'name' => 'Deutsch'],
            ],
            'products' => ['12' => [
                'fields' => ['id' => '12', 'id_category_default' => '7', 'id_tax_rules_group' => '1', 'reference' => 'heavenfoo', 'price' => '59.990000', 'wholesale_price' => '0.000000', 'active' => '0', 'state' => '1', 'type' => 'virtual', 'is_virtual' => '1', 'product_type' => 'virtual', 'visibility' => 'both', 'available_for_order' => '1', 'show_price' => '1', 'condition' => 'new', 'minimal_quantity' => '1', 'low_stock_threshold' => null, 'ean13' => '', 'date_upd' => '2026-10-01 10:00:00'],
                'lang' => ['name' => $old('Old name'), 'description_short' => $old('<p>Old</p>'), 'description' => $old('<p>Old</p>'), 'link_rewrite' => $old('old-name'), 'meta_title' => $old('Old name'), 'meta_description' => $old('Old'), 'available_now' => $old('In stock')],
                'categories' => ['2', '7'],
                'features' => [['id' => '9', 'id_feature_value' => '90'], ['id' => '5', 'id_feature_value' => '51']],
                'stock' => [['id' => '33', 'id_product_attribute' => '0']],
            ]],
            'images' => ['100' => ['product' => '12', 'file' => 'old-cover.png', 'cover' => true], '101' => ['product' => '12', 'file' => 'old.png', 'cover' => false]],
            'next_image' => 101,
            'features' => ['5' => ['id' => '5', 'name' => [['id' => '1', 'value' => 'Multistore']]], '9' => ['id' => '9', 'name' => [['id' => '1', 'value' => 'Compatibility']]]],
            'feature_values' => [
                '50' => ['id' => '50', 'id_feature' => '5', 'custom' => '0', 'value' => [['id' => '1', 'value' => 'Yes']]],
                '51' => ['id' => '51', 'id_feature' => '5', 'custom' => '0', 'value' => [['id' => '1', 'value' => 'No']]],
            ],
            'next_feature' => 90,
            'delete_500' => true,
            'log' => [],
            'puts' => [],
        ];
    }

    /**
     * Writes the shop state for the fake webservice.
     *
     * @param array<string, mixed> $state
     */
    private function writeState(array $state): void
    {
        file_put_contents(self::$stateFile, json_encode($state));
    }

    /**
     * The shop state after the requests.
     *
     * @return array<string, mixed>
     */
    private function state(): array
    {
        return json_decode((string) file_get_contents(self::$stateFile), true);
    }

    /**
     * The requests that changed something (everything but GET).
     *
     * @return string[]
     */
    private function writes(): array
    {
        return array_values(array_filter($this->state()['log'], static fn (string $l): bool => !str_starts_with($l, 'GET')));
    }

    /**
     * Texts per language id with string keys, for comparisons.
     *
     * @param array<int|string, string> $texts
     *
     * @return array<string, string>
     */
    private function texts(array $texts): array
    {
        $out = [];
        foreach ($texts as $id => $text) {
            $out[(string) $id] = $text;
        }

        return $out;
    }
}
