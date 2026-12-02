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

/*
 * `ps-module publish shop`: the module as a product in the own sales shop, through the PrestaShop webservice
 * (loaded by publish.php). Runs only on command, never in CI. Without options it creates the product once and never
 * changes an existing one; the product is always created INACTIVE (the user activates it by hand) and read back to
 * make sure.
 *
 * `publish shop --update` changes the existing product (found by its reference) for a new version: the texts in every
 * shop language and the images (the new set uploaded first, then the old images removed, the cover first) are
 * replaced, and the features are made sure of. Everything else stays as it is: price, tax rule, categories, active
 * state, stock, the virtual product file, visibility and reference. A webservice PUT replaces the whole product (a
 * field it does not get is emptied): the command reads the full product, changes only the texts, the features and the
 * cover in it, leaves out what the shop refuses on PUT (its read-only fields) and sends the other fields back as they
 * were. Of the associations only product_features is sent: the shop leaves the others (categories, combinations,
 * images, stock) alone when they are not in the PUT.
 * Afterwards it reads the product again and compares what must not change.
 *
 * What goes in, all from the module repository:
 *   - name               module.spec.json display_name, translated from i18n/<iso>.json (the module's own catalogue)
 *   - short description  module.spec.json description, translated the same way
 *   - description        docs/content/<iso>/marketing.json: description (paragraphs) + features (a list)
 *   - meta title/description, friendly URL (Latin scripts transliterated; other scripts get the English one)
 *   - price              docs.json > marketing > price, without tax
 *   - images             docs/marketing/cover-1000.png first (the cover), then docs/framed/en/<id>.png in the order
 *                        of docs.json > screenshots. When the shop has the module Language-Specific Product Images
 *                        (webservice resource heavenlangimages_images, GET + PUT for the key), every screenshot comes
 *                        as one frame per shop language (docs/framed/<iso>/<id>.png, English for a language without
 *                        its own), and each image gets its languages and its caption (the frame title, for the cover
 *                        the product name) through that resource
 *   - features, reference, category, changelog, extra fields: publish-shop-content.php
 *   - reference          the technical module name: how the command finds the product again
 * Every language installed in the shop gets its texts; a shop language the module has no texts for gets English.
 * The zip of the virtual product stays a manual step: PrestaShop has no API for virtual product files.
 *
 * Settings (environment or .env): SALES_SHOP_URL (the shop's address, e.g. https://www.example.com),
 * SALES_SHOP_WEBSERVICE_KEY (Advanced Parameters > Webservice; permissions below), optional
 * SALES_SHOP_CATEGORY_ID (default 2, Home) and SALES_SHOP_TAX_RULES_GROUP_ID (default: none, set it by hand).
 * Webservice permissions: languages GET; products GET + POST; images POST; product_features and
 * product_feature_values GET + POST. --update also needs products PUT and images DELETE. Images per language also need
 * heavenlangimages_images GET + PUT (without it every image is shown in every language).
 */

declare(strict_types=1);

require_once __DIR__ . '/publish-shop-content.php';

/**
 * Product fields the webservice returns but refuses on PUT ("not writable", PrestaShop 8 and 9), or that a PUT would
 * act on: position_in_category moves the product in its category (and a position 0 from the GET is an error). Left out
 * of the PUT of --update, together with every field the shop's synopsis marks read-only.
 */
const PUBLISH_SHOP_PUT_SKIP = ['manufacturer_name', 'quantity', 'new', 'position_in_category'];

/**
 * Product fields --update must leave as they are; compared before and after (associations: categories and stock).
 */
const PUBLISH_SHOP_KEEP = ['active', 'reference', 'price', 'id_tax_rules_group', 'id_category_default', 'visibility', 'is_virtual', 'available_for_order', 'show_price', 'state'];

/**
 * The webservice resource of the module Language-Specific Product Images (heavenlangimages): sets the languages and the
 * captions of a product image. When the sales shop has it, every shop language gets the frames in its own language.
 */
const PUBLISH_SHOP_IMAGE_LANGUAGES = 'heavenlangimages_images';

/**
 * Creates the product of the module in the sales shop, inactive, with texts in every shop language, images and
 * features; prints the manual steps that are left. A product with the module's reference is never changed, except
 * with $update (publish_shop_update()); when a product with the same name exists (made by hand), nothing is created
 * unless $force.
 *
 * @param array<string, mixed> $ctx
 */
function publish_cmd_shop(array $ctx, bool $dryRun, bool $force = false, bool $update = false, array $parts = PUBLISH_SHOP_PARTS): int
{
    $plan = publish_shop_plan($ctx);
    $url = rtrim(publish_env($ctx, 'SALES_SHOP_URL'), '/');
    $key = publish_env($ctx, 'SALES_SHOP_WEBSERVICE_KEY');
    $category = (int) (publish_env($ctx, 'SALES_SHOP_CATEGORY_ID') ?: 2);
    $tax = (int) publish_env($ctx, 'SALES_SHOP_TAX_RULES_GROUP_ID');
    if ($url === '' || $key === '') {
        if (!$dryRun) {
            throw new RuntimeException('publish shop needs SALES_SHOP_URL and SALES_SHOP_WEBSERVICE_KEY in .env (see example.env).');
        }
        publish_shop_print_plan($ctx, $plan, null, $category, $tax);
        echo "Dry run without a shop (SALES_SHOP_URL / SALES_SHOP_WEBSERVICE_KEY not set): nothing sent.\n";

        return 0;
    }
    $ws = ['api' => $url . '/api', 'key' => $key];
    $languages = publish_shop_languages($ws, $ctx);
    if ($update) {
        return publish_shop_update($ws, $ctx, $plan, $languages, $dryRun, $parts);
    }
    $existing = publish_shop_find_existing($ws, $ctx, $plan);
    if ($existing !== null) {
        echo "{$ctx['module']} is already in the sales shop: product #{$existing['id']} (" . ($existing['active'] ? 'active' : 'inactive') . "). Nothing changed.\n";
        echo "New texts or screenshots? vendor/bin/ps-module publish shop --update (try --dry-run first)\n";

        return 0;
    }
    $fields = publish_shop_schema($ws);
    // A short unique reference, and the module's category (Home + All modules + its own).
    $plan['reference'] = publish_shop_reference(basename($ctx['repo']), publish_shop_references($ws));
    [$all, $children] = publish_shop_category_tree($ws, $languages);
    $chosen = $dryRun ? (publish_shop_suggest_category(publish_json($ctx['repo'] . '/docs/docs.json'), $children) ?? 0) : publish_shop_choose_category($ws, $ctx, $all, $children, $languages, false);
    if ($chosen > 0) {
        $category = $chosen;
        $plan['categories'] = array_values(array_unique([2, $all, $chosen]));
    }
    $perLanguage = publish_shop_can_set_image_languages($ws);
    $set = publish_shop_image_set($ctx, $plan, $languages, $perLanguage);
    publish_shop_print_plan($ctx, $plan, $languages, $category, $tax, publish_shop_describe_images($ctx, $set, $perLanguage));
    $sameName = publish_shop_find_by_name($ws, $plan['name']);
    if ($sameName !== []) {
        $list = implode(', ', array_map(static fn (array $p): string => "#{$p['id']} (reference '" . $p['reference'] . "', " . ($p['active'] ? 'active' : 'inactive') . ')', $sameName));
        echo "The shop already has a product with this name: $list.\n"
            . "Is it this module? Set its reference to {$ctx['module']} in the back office: then publish shop knows it and never creates it again.\n";
        if (!$force) {
            echo $dryRun ? "Dry run: nothing created (a real run stops here; --force creates a new product anyway).\n" : "Nothing created, to avoid a duplicate. --force creates a new product anyway.\n";

            return $dryRun ? 0 : 1;
        }
        echo "--force: creating a new product anyway.\n";
    }
    if ($dryRun) {
        echo "Dry run: nothing created.\n";

        return 0;
    }

    $features = publish_shop_feature_pairs($ws, $plan['managed_features'], $languages)['pairs'];
    $hasExtra = publish_shop_has_resource($ws, PUBLISH_SHOP_EXTRA_RESOURCE);
    $xml = publish_shop_product_xml($hasExtra ? publish_shop_plan_without_list($plan) : $plan, $languages, $fields, $features, $category, $tax);
    $created = publish_shop_ws($ws, 'POST', 'products', [], $xml);
    $id = (int) ($created['body']['product']['id'] ?? 0);
    if ($id <= 0) {
        throw new RuntimeException('the shop answered without a product id: ' . substr($created['raw'], 0, 300));
    }
    $check = publish_shop_ws($ws, 'GET', "products/$id", ['display' => '[id,active]']);
    $active = (string) ($check['body']['product']['active'] ?? $check['body']['products'][0]['active'] ?? '');
    if ($active !== '0') {
        throw new RuntimeException("product #$id was created but the shop reports it as active ('$active'): deactivate it by hand NOW (Catalog > Products).");
    }
    echo "Created product #$id \"{$plan['name'][$plan['source']]}\" (inactive).\n";

    $uploaded = 0;
    $done = [];
    foreach ($set as $entry) {
        $image = $entry['file'];
        try {
            publish_shop_ws($ws, 'POST', "images/products/$id", [], null, ['image' => new CURLFile($image, 'image/png', basename($image))]);
            ++$uploaded;
            $done[] = $entry;
            echo '  image ' . $uploaded . '/' . count($set) . ': ' . publish_shop_relative($ctx, $image) . ($uploaded === 1 && str_contains($image, '/docs/marketing/cover') ? ' (cover)' : '')
                . ($entry['languages'] === [] ? '' : ' (' . implode(' ', $entry['languages']) . ')') . "\n";
        } catch (RuntimeException $e) {
            fwrite(STDERR, 'ps-module publish shop: image ' . basename($image) . ' not uploaded: ' . publish_mask($e->getMessage()) . "\n");
        }
    }
    $languageProblems = [];
    if ($perLanguage && $done !== []) {
        $imageIds = publish_shop_image_ids(publish_shop_product_doc($ws, $id));
        sort($imageIds);
        $languageProblems = publish_shop_set_image_languages($ws, $done, $imageIds);
        echo '  languages and captions set for ' . (count($done) - count($languageProblems)) . '/' . count($done) . " image(s)\n";
        foreach ($languageProblems as $problem) {
            fwrite(STDERR, "ps-module publish shop: languages not set: $problem\n");
        }
    }

    if (publish_shop_has_resource($ws, PUBLISH_SHOP_CHANGELOG_RESOURCE)) {
        $report = publish_shop_sync_changelog($ws, $id, $plan['changelog'], $languages, false);
        echo '  changelog: ' . ($report === [] ? 'nothing to add' : implode(', ', $report)) . "\n";
    }
    if ($plan['faq'] !== [] && publish_shop_has_resource($ws, PUBLISH_SHOP_FAQ_RESOURCE)) {
        $report = publish_shop_sync_faq($ws, $id, $plan['faq'], $languages, $plan['source'], false);
        echo '  faq: ' . ($report === [] ? 'nothing to add' : implode(', ', $report)) . "\n";
    }
    if ($hasExtra) {
        $report = publish_shop_sync_extra($ws, $id, publish_shop_extra_features($plan, $languages), publish_shop_extra_documentation($ctx, $languages), false);
        echo '  extra fields: ' . ($report === [] ? 'nothing to fill' : implode(', ', $report)) . "\n";
    }

    $zip = $ctx['repo'] . '/dist/' . $ctx['module'] . '.zip';
    echo "\nLeft to do by hand in the back office (Catalog > Products > #$id):\n";
    echo '  1. Virtual product tab: add the file ../dist/' . $ctx['module'] . '.zip'
        . (is_file($zip) ? ' (' . publish_size((int) filesize($zip)) . ', ' . date('Y-m-d H:i', (int) filemtime($zip)) . ')' : ' (not built yet: vendor/bin/ps-module build)') . "\n";
    echo '  2. Check price, tax rule' . ($tax === 0 ? ' (none set)' : '') . ", category, stock and the texts\n";
    echo "  3. Activate the product\n";
    if ($uploaded < count($set)) {
        echo '  ' . (count($set) - $uploaded) . " image(s) failed (see above): add them by hand\n";
    }
    if ($languageProblems !== []) {
        echo '  ' . count($languageProblems) . " image(s) without their languages (see above): set them in the Images section of the product\n";
    }
    publish_record($ctx, 'shop', "product #$id (inactive), $uploaded image(s); zip by hand");
    echo "Recorded step 'shop' for {$ctx['version']}.\n";

    return 0;
}

/**
 * publish shop --update: brings the existing product up to date, part by part (--only=..., default every part):
 * texts (every shop language; never the friendly URL), images, features, reference (only a product that still has the
 * technical module name as reference gets its short H... reference), category (only a product that is in no category
 * below Home yet), changelog and the theme's extra fields. Everything else stays: price, tax rule, active state,
 * stock, visibility, the virtual product file. Exit 1 when the shop has no product for the module.
 *
 * Order, so the product is never left without pictures or half changed:
 *   1. upload the new images (the old cover stays the cover meanwhile); a failed upload removes the images of this
 *      run again and stops: the product is as it was;
 *   2. PUT the product with the new texts, features, reference and category (cover untouched); when the shop refuses
 *      it, the new images are removed again and the product is as it was;
 *   3. only then delete the old images (a failure there leaves an extra picture, listed as a manual step);
 *   4. PUT again with the first new image as the cover (no old cover is left to clash with in any shop);
 *   5. read the product back: the cover must be the new one and the fields that must not change must be the same;
 *   6. the changelog and the extra fields, through their own webservice resources.
 *
 * @param array{api: string, key: string} $ws
 * @param array<string, mixed> $ctx
 * @param array<string, mixed> $plan
 * @param array<int, array{iso: string, name: string, module: string|null}> $languages
 * @param string[] $parts PUBLISH_SHOP_PARTS to write
 *
 * @throws RuntimeException when the shop refuses a step (after undoing the steps before it)
 */
function publish_shop_update(array $ws, array $ctx, array $plan, array $languages, bool $dryRun, array $parts = PUBLISH_SHOP_PARTS): int
{
    $existing = publish_shop_find_existing($ws, $ctx, $plan);
    if ($existing === null) {
        echo "The sales shop has no product for {$ctx['module']} (reference {$ctx['module']} or the product name): nothing to update.\n"
            . 'Create it first: vendor/bin/ps-module publish shop' . ($dryRun ? ' --dry-run' : '') . "\n";

        return 1;
    }
    $id = $existing['id'];
    $want = static fn (string $part): bool => in_array($part, $parts, true);
    $writesProduct = $want('texts') || $want('images') || $want('features') || $want('reference') || $want('category');
    // Checked before anything is written: without them the run would upload the images and then have to undo it.
    $missing = $writesProduct ? publish_shop_missing_permissions($ws, ['products' => ['get', 'put']] + ($want('images') ? ['images' => ['post', 'delete']] : [])) : [];
    if ($missing !== []) {
        echo 'The webservice key lacks: ' . implode(', ', $missing) . " (Advanced Parameters > Webservice).\n";
        if (!$dryRun) {
            echo "Nothing changed.\n";

            return 1;
        }
    }
    $before = publish_shop_product_doc($ws, $id);
    $oldImages = publish_shop_image_ids($before);
    $hasExtra = ($want('extra') || $want('texts')) && publish_shop_has_resource($ws, PUBLISH_SHOP_EXTRA_RESOURCE);
    $hasChangelog = $want('changelog') && publish_shop_has_resource($ws, PUBLISH_SHOP_CHANGELOG_RESOURCE);
    $hasFaq = $want('faq') && $plan['faq'] !== [] && publish_shop_has_resource($ws, PUBLISH_SHOP_FAQ_RESOURCE);
    // With the theme's extra field "Features" the <ul> list goes there and out of the description.
    $multilang = $want('texts') ? publish_shop_multilang($hasExtra ? publish_shop_plan_without_list($plan) : $plan, $languages) : [];
    unset($multilang['link_rewrite']); // the friendly URL is never changed on an existing product (SEO, hand edits)
    $skip = array_values(array_unique(array_merge(PUBLISH_SHOP_PUT_SKIP, publish_shop_read_only_fields($ws))));
    $perLanguage = $want('images') && publish_shop_can_set_image_languages($ws);
    $set = $want('images') ? publish_shop_image_set($ctx, $plan, $languages, $perLanguage) : [];

    // Reference: a product made by an older publish shop has the technical name; it gets the short one.
    $plain = [];
    $currentReference = publish_shop_field($before, 'reference');
    if ($want('reference') && ($currentReference === '' || $currentReference === $ctx['module'])) {
        $plain['reference'] = publish_shop_reference(basename($ctx['repo']), publish_shop_references($ws, $id));
    }
    // Category: only a product that is in no category below Home yet (George sorts the others by hand).
    $categories = null;
    $categoryNote = 'kept (the product has its categories)';
    if ($want('category')) {
        $current = array_map('intval', publish_shop_association_ids($before, 'categories'));
        if (array_diff($current, [1, 2]) === []) {
            [$all, $children] = publish_shop_category_tree($ws, $languages);
            $chosen = publish_shop_choose_category($ws, $ctx, $all, $children, $languages, $dryRun);
            if ($chosen > 0) {
                $categories = array_values(array_unique([2, $all, $chosen]));
                $plain['id_category_default'] = (string) $chosen;
                $categoryNote = "#$chosen " . ($children[$chosen] ?? '(new)') . ' (+ Home, All modules)';
            } else {
                $categoryNote = 'none fits: set docs.json > sales.category or sales.new_category';
            }
        }
    }

    echo "Update of sales shop product #$id for {$ctx['module']} {$ctx['version']} (" . ($existing['active'] ? 'active' : 'inactive') . ', stays so; parts: ' . implode(', ', $parts) . "):\n";
    foreach (publish_shop_text_changes($before, $multilang) as $field => $changed) {
        printf("  %-17s %s\n", $field, $changed === 0 ? 'unchanged' : "new text in $changed of " . count($languages) . ' language(s)');
    }
    if ($want('images')) {
        printf("  %-17s %s\n", 'images', 'new: ' . publish_shop_describe_images($ctx, $set, $perLanguage));
        printf("  %-17s %s\n", '', $oldImages === [] ? 'the product has no images yet' : 'replace the ' . count($oldImages) . ' current one(s): #' . implode(' #', $oldImages));
    }
    if ($want('features')) {
        printf("  %-17s %s\n", 'features', implode('; ', array_map(static fn (array $f): string => $f['name'] . ': ' . implode(', ', $f['values']), $plan['managed_features'])) . ' (' . implode(', ', PUBLISH_SHOP_DROPPED_FEATURES) . ' taken off)');
    }
    if ($want('reference')) {
        printf("  %-17s %s\n", 'reference', isset($plain['reference']) ? "'$currentReference' -> '{$plain['reference']}'" : "kept ('$currentReference')");
    }
    if ($want('category')) {
        printf("  %-17s %s\n", 'category', $categoryNote);
    }
    if ($want('changelog')) {
        printf("  %-17s %s\n", 'changelog', $hasChangelog ? count($plan['changelog']) . ' version(s) from CHANGELOG.md, in sync' : 'skipped: the shop has no ' . PUBLISH_SHOP_CHANGELOG_RESOURCE . ' (Product Changelog 1.4.0+, key GET/POST/PUT)');
    }
    if ($want('faq')) {
        printf("  %-17s %s\n", 'faq', $plan['faq'] === [] ? 'skipped: no docs/content/' . $plan['source'] . '/faq.json (DOCS-12)' : ($hasFaq ? count($plan['faq']) . ' question(s) from faq.json, in sync' : 'skipped: the shop has no ' . PUBLISH_SHOP_FAQ_RESOURCE . ' (Product FAQ & Rich Snippets, key GET/POST/PUT/DELETE)'));
    }
    if ($want('extra') || $want('texts')) {
        printf("  %-17s %s\n", 'extra fields', $hasExtra ? 'Features list and documentation link' : 'skipped: the shop has no ' . PUBLISH_SHOP_EXTRA_RESOURCE . ' (heaventhemefields 1.7.0+); the list stays in the description');
    }
    printf("  %-17s %s\n", 'kept as they are', 'price, tax rule, active state, stock, virtual product file, visibility, friendly URL');
    if ($plan['fallback'] !== []) {
        printf("  %-17s %s\n", 'no texts', implode(' ', $plan['fallback']) . ' (no docs/content/<iso>/marketing.json: English)');
    }
    if ($dryRun) {
        if ($hasChangelog) {
            $report = publish_shop_sync_changelog($ws, $id, $plan['changelog'], $languages, true);
            printf("  %-17s %s\n", '', $report === [] ? 'changelog already in sync' : implode(', ', $report));
        }
        if ($hasExtra) {
            $report = publish_shop_sync_extra($ws, $id, publish_shop_extra_features($plan, $languages), publish_shop_extra_documentation($ctx, $languages), true);
            printf("  %-17s %s\n", '', $report === [] ? 'extra fields already filled' : implode(', ', $report));
        }
        if ($hasFaq) {
            $report = publish_shop_sync_faq($ws, $id, $plan['faq'], $languages, $plan['source'], true);
            printf("  %-17s %s\n", '', $report === [] ? 'faq already in sync' : 'faq: ' . implode(', ', $report));
        }
        echo "Dry run: nothing changed.\n";

        return 0;
    }

    $features = ['pairs' => [], 'drop' => []];
    if ($want('features')) {
        $features = publish_shop_feature_pairs($ws, $plan['managed_features'], $languages);
    }

    // 1. The new images first: until the old ones are gone the product keeps its pictures and its cover.
    $total = count($set);
    foreach ($set as $n => $entry) {
        $image = $entry['file'];
        try {
            publish_shop_ws($ws, 'POST', "images/products/$id", [], null, ['image' => new CURLFile($image, 'image/png', basename($image))]);
        } catch (RuntimeException $e) {
            $removed = publish_shop_remove_new_images($ws, $id, $oldImages);
            throw new RuntimeException('image ' . basename($image) . ' not uploaded (' . $e->getMessage() . "); the $removed image(s) uploaded before it were removed again. Product #$id is unchanged.");
        }
        echo '  image ' . ($n + 1) . "/$total uploaded: " . publish_shop_relative($ctx, $image) . ($n === 0 ? ' (the cover)' : '')
            . ($entry['languages'] === [] ? '' : ' (' . implode(' ', $entry['languages']) . ')') . "\n";
    }

    // 2. Texts, features, reference and category, in a PUT of the full product as the shop has it now. The cover is
    // left out here: the shop sets a cover while it reads the request, before it validates the texts, so a refused PUT
    // would otherwise leave the product with a cover that the undo below removes.
    $current = publish_shop_product_doc($ws, $id);
    $newImages = array_values(array_diff(publish_shop_image_ids($current), $oldImages));
    sort($newImages);
    if ($want('images') && count($newImages) !== $total) {
        fwrite(STDERR, 'ps-module publish shop: the shop lists ' . count($newImages) . " new image(s) after $total upload(s): check the images of product #$id.\n");
    }
    if ($multilang !== [] || $features['pairs'] !== [] || $features['drop'] !== [] || $plain !== [] || $categories !== null) {
        try {
            publish_shop_ws($ws, 'PUT', "products/$id", [], publish_shop_update_xml($current, $multilang, $features['pairs'], 0, $skip, $features['drop'], $plain, $categories));
        } catch (RuntimeException $e) {
            $removed = $want('images') ? publish_shop_remove_new_images($ws, $id, $oldImages) : 0;
            throw new RuntimeException('the shop refused the product changes (' . $e->getMessage() . ')' . ($want('images') ? "; the $removed new image(s) were removed again, the old images are as they were" : '') . ". Check product #$id: a refusal after saving (an association) keeps the new values.");
        }
        echo '  saved: ' . implode(', ', array_filter([
            $multilang !== [] ? 'texts in ' . count($languages) . ' language(s)' : '',
            $features['pairs'] !== [] ? count($features['pairs']) . ' feature value(s)' : '',
            isset($plain['reference']) ? "reference {$plain['reference']}" : '',
            $categories !== null ? 'categories #' . implode(' #', $categories) : '',
        ])) . "\n";
    }

    $left = [];
    $languageProblems = [];
    if ($want('images')) {
        // 3. Only now the old images: a failure here leaves an extra picture, never a product without one.
        $left = publish_shop_delete_images($ws, $id, $oldImages);
        if ($oldImages !== []) {
            echo '  old image(s) removed: ' . (count($oldImages) - count($left)) . '/' . count($oldImages) . "\n";
        }
        if ($left !== []) {
            fwrite(STDERR, 'ps-module publish shop: old image(s) #' . implode(' #', $left) . " not removed.\n");
        }
        // The languages and captions of the new images (heavenlangimages_images); a failure leaves an image for every
        // language, listed as a manual step.
        if ($perLanguage && $newImages !== []) {
            $languageProblems = publish_shop_set_image_languages($ws, $set, $newImages);
            echo '  languages and captions set for ' . (count($set) - count($languageProblems)) . '/' . count($set) . " image(s)\n";
            foreach ($languageProblems as $problem) {
                fwrite(STDERR, "ps-module publish shop: languages not set: $problem\n");
            }
        }
        // 4. The first new image as the cover (the old cover is gone with the old images, so no shop keeps it), in a
        // second PUT of the full product: the texts are in, so it sends them back as they are now.
        if ($newImages !== []) {
            try {
                publish_shop_ws($ws, 'PUT', "products/$id", [], publish_shop_update_xml(publish_shop_product_doc($ws, $id), [], [], $newImages[0], $skip));
                echo "  cover: image #{$newImages[0]}\n";
            } catch (RuntimeException $e) {
                fwrite(STDERR, 'ps-module publish shop: the cover was not set (' . publish_mask($e->getMessage()) . "): make image #{$newImages[0]} the cover by hand.\n");
            }
        }
    }

    // 5. Read back: the new cover, and nothing changed that must stay (the reference and the categories only as asked).
    $after = publish_shop_product_doc($ws, $id);
    if (publish_shop_field($after, 'active') !== publish_shop_field($before, 'active')) {
        throw new RuntimeException("product #$id changed its active state from '" . publish_shop_field($before, 'active') . "' to '" . publish_shop_field($after, 'active') . "': set it back by hand NOW (Catalog > Products).");
    }
    $changed = array_values(array_filter(publish_shop_kept_changes($before, $after), static fn (string $c): bool => !(isset($plain['reference']) && str_starts_with($c, 'reference '))
        && !($categories !== null && (str_starts_with($c, 'categories ') || str_starts_with($c, 'id_category_default ')))));
    foreach ($changed as $change) {
        fwrite(STDERR, "ps-module publish shop: warning: $change changed, check it in the back office.\n");
    }
    $cover = publish_shop_field($after, 'id_default_image');
    if ($newImages !== [] && $want('images') && $cover !== (string) $newImages[0]) {
        fwrite(STDERR, "ps-module publish shop: warning: the cover is image #$cover instead of #{$newImages[0]}: choose the cover by hand.\n");
    }

    // 6. The changelog and the extra fields, each through its own resource.
    if ($hasChangelog) {
        $report = publish_shop_sync_changelog($ws, $id, $plan['changelog'], $languages, false);
        echo '  changelog: ' . ($report === [] ? 'already in sync' : implode(', ', $report)) . "\n";
    }
    if ($hasExtra) {
        $report = publish_shop_sync_extra($ws, $id, publish_shop_extra_features($plan, $languages), publish_shop_extra_documentation($ctx, $languages), false);
        echo '  extra fields: ' . ($report === [] ? 'already filled' : implode(', ', $report)) . "\n";
    }
    if ($hasFaq) {
        $report = publish_shop_sync_faq($ws, $id, $plan['faq'], $languages, $plan['source'], false);
        echo '  faq: ' . ($report === [] ? 'already in sync' : implode(', ', $report)) . "\n";
    }
    echo "Updated product #$id \"{$plan['name'][$plan['source']]}\" (" . implode(', ', $parts) . ')' . ($changed === [] ? '; price, tax rule, active state and stock are as they were' : '') . ".\n";

    $todo = [];
    if ($want('images') || $want('texts')) {
        $todo[] = 'Check the texts and the images';
    }
    if ($left !== []) {
        $todo[] = 'Remove the old image(s) #' . implode(' #', $left) . ' (see above)';
    }
    if ($languageProblems !== []) {
        $todo[] = count($languageProblems) . ' image(s) without their languages (see above): set them in the Images section of the product';
    }
    if (!$existing['active']) {
        $todo[] = 'Activate the product when it is ready (it stays inactive)';
    }
    if ($todo !== []) {
        echo "\nLeft to do by hand in the back office (Catalog > Products > #$id):\n";
        foreach ($todo as $n => $line) {
            echo '  ' . ($n + 1) . ". $line\n";
        }
    }
    echo "The zip follows through PrestaHaven Sales Sync (update server).\n";
    publish_record($ctx, 'shop', "product #$id updated: " . implode(', ', $parts));
    echo "Recorded step 'shop' for {$ctx['version']}.\n";

    return 0;
}

/**
 * The product of the module in the shop: the one with the technical name as reference (made by an older publish
 * shop), else the one product whose name is the module's name (any language) and whose reference is not another
 * module's technical name. Null when there is none or more than one.
 *
 * @param array{api: string, key: string} $ws
 * @param array<string, mixed> $ctx
 * @param array<string, mixed> $plan
 *
 * @return array{id: int, active: bool}|null
 */
function publish_shop_find_existing(array $ws, array $ctx, array $plan): ?array
{
    $byReference = publish_shop_find_product($ws, $ctx['module']);
    if ($byReference !== null) {
        return $byReference;
    }
    $byName = array_values(array_filter(publish_shop_find_by_name($ws, $plan['name']), static fn (array $p): bool => !preg_match('/^heaven[a-z0-9]+$/', $p['reference'])));
    if (count($byName) > 1) {
        fwrite(STDERR, 'ps-module publish shop: ' . count($byName) . ' products have the name of the module (#' . implode(' #', array_column($byName, 'id')) . "): give the right one the module's reference.\n");

        return null;
    }

    return $byName === [] ? null : ['id' => $byName[0]['id'], 'active' => $byName[0]['active']];
}

/**
 * The references of every product except $exceptId (to keep a new reference unique).
 *
 * @param array{api: string, key: string} $ws
 *
 * @return string[]
 */
function publish_shop_references(array $ws, int $exceptId = 0): array
{
    $rows = (array) (publish_shop_ws($ws, 'GET', 'products', ['display' => '[id,reference]'])['body']['products'] ?? []);

    return array_values(array_filter(array_map(static fn ($r): string => is_array($r) && (int) ($r['id'] ?? 0) !== $exceptId ? (string) ($r['reference'] ?? '') : '', $rows), static fn (string $r): bool => $r !== ''));
}

/**
 * The category for the module: an existing one (docs.json > sales.category, else the suggestion from its Addons
 * category), else a new one from docs.json > sales.new_category (created now, not in a dry run). 0 when none.
 *
 * @param array{api: string, key: string} $ws
 * @param array<string, mixed> $ctx
 * @param array<int, string> $children subcategories of All modules
 * @param array<int, array{iso: string, name: string, module: string|null}> $languages
 */
function publish_shop_choose_category(array $ws, array $ctx, int $all, array $children, array $languages, bool $dryRun): int
{
    if ($all === 0) {
        return 0;
    }
    $docs = publish_json($ctx['repo'] . '/docs/docs.json');
    $chosen = publish_shop_suggest_category($docs, $children);
    if ($chosen !== null) {
        return $chosen;
    }
    $definition = (array) ($docs['sales']['new_category'] ?? []);
    if ($definition === []) {
        return 0;
    }
    if ($dryRun) {
        echo '  (dry run: would create the category "' . ($definition['name']['en'] ?? '?') . "\" under All modules)\n";

        return -1;
    }
    $id = publish_shop_create_category($ws, $all, $definition, $languages);
    echo '  category created: #' . $id . ' "' . ($definition['name']['en'] ?? '') . "\" under All modules\n";

    return $id;
}

/**
 * The plan with the descriptions without their <ul> list (the list then goes to the theme's extra field Features).
 *
 * @param array<string, mixed> $plan
 *
 * @return array<string, mixed>
 */
function publish_shop_plan_without_list(array $plan): array
{
    foreach ($plan['description'] as $iso => $html) {
        $plan['description'][$iso] = publish_shop_split_description((string) $html)[0];
    }

    return $plan;
}

/**
 * The <ul> feature list per shop language id (the module language's, else the source language's).
 *
 * @param array<string, mixed> $plan
 * @param array<int, array{iso: string, name: string, module: string|null}> $languages
 *
 * @return array<int, string>
 */
function publish_shop_extra_features(array $plan, array $languages): array
{
    $lists = array_map(static fn (string $html): string => trim(publish_shop_split_description($html)[1], " \n\r\t"), $plan['description']);

    return array_filter(publish_shop_lang_values($lists, $languages, 0, $plan['source']), static fn (string $v): bool => $v !== '');
}

/**
 * The documentation link per shop language id: the manual in the module language of that shop language, else English.
 *
 * @param array<string, mixed> $ctx
 * @param array<int, array{iso: string, name: string, module: string|null}> $languages
 *
 * @return array<int, string>
 */
function publish_shop_extra_documentation(array $ctx, array $languages): array
{
    $docsSite = publish_env($ctx, 'DOCS_SITE_URL');
    $urls = [];
    foreach ($languages as $id => $language) {
        $url = publish_shop_documentation_url($docsSite, $ctx['module'], $language['module'] ?? 'en');
        if ($url !== '') {
            $urls[$id] = $url;
        }
    }

    return $urls;
}

/**
 * The permissions of the webservice key that are missing, as "resource METHOD", from the shop's resource list (GET
 * /api/ in XML: get="true" put="false" ... per resource). [] when the list cannot be read: the requests then report a
 * missing permission themselves.
 *
 * @param array{api: string, key: string} $ws
 * @param array<string, string[]> $needed resource => methods in lower case
 *
 * @return string[]
 */
function publish_shop_missing_permissions(array $ws, array $needed): array
{
    try {
        $raw = publish_shop_ws($ws, 'GET', '', ['output_format' => 'XML'])['raw'];
    } catch (RuntimeException $e) {
        ps_vlog('webservice resource list not read (' . $e->getMessage() . '): permissions not checked beforehand');

        return [];
    }
    $doc = new DOMDocument();
    $previous = libxml_use_internal_errors(true);
    $loaded = $raw !== '' && $doc->loadXML($raw, LIBXML_NONET);
    libxml_use_internal_errors($previous);
    $api = $loaded && $doc->documentElement !== null ? publish_shop_child($doc->documentElement, 'api') : null;
    if ($api === null) {
        return [];
    }
    $missing = [];
    foreach ($needed as $resource => $methods) {
        $node = publish_shop_child($api, $resource);
        foreach ($methods as $method) {
            if ($node === null || $node->getAttribute($method) !== 'true') {
                $missing[] = "$resource " . strtoupper($method);
            }
        }
    }

    return $missing;
}

/**
 * The full product as the shop's webservice gives it (XML: every field, every language and the associations), the
 * base of a PUT.
 *
 * @param array{api: string, key: string} $ws
 *
 * @throws RuntimeException when the answer is not a product
 */
function publish_shop_product_doc(array $ws, int $id): DOMDocument
{
    $raw = publish_shop_ws($ws, 'GET', "products/$id", ['output_format' => 'XML'])['raw'];
    $doc = new DOMDocument();
    $previous = libxml_use_internal_errors(true);
    $loaded = $raw !== '' && $doc->loadXML($raw, LIBXML_NONET);
    libxml_use_internal_errors($previous);
    if (!$loaded || publish_shop_product_node($doc) === null) {
        throw new RuntimeException("the shop did not return product #$id as XML: " . substr($raw, 0, 300));
    }

    return $doc;
}

/**
 * The <product> element of a webservice document, or null.
 */
function publish_shop_product_node(DOMDocument $doc): ?DOMElement
{
    $root = $doc->documentElement;
    if ($root === null) {
        return null;
    }
    foreach ($root->childNodes as $node) {
        if ($node instanceof DOMElement && $node->tagName === 'product') {
            return $node;
        }
    }

    return null;
}

/**
 * The direct child element of a node with this name, or null.
 */
function publish_shop_child(DOMElement $parent, string $name): ?DOMElement
{
    foreach ($parent->childNodes as $node) {
        if ($node instanceof DOMElement && $node->tagName === $name) {
            return $node;
        }
    }

    return null;
}

/**
 * Whether a node has child elements (a multilingual field or an association list), not only text.
 */
function publish_shop_has_elements(DOMElement $node): bool
{
    foreach ($node->childNodes as $child) {
        if ($child instanceof DOMElement) {
            return true;
        }
    }

    return false;
}

/**
 * The value of a plain product field ('' when the product has no such field).
 */
function publish_shop_field(DOMDocument $doc, string $field): string
{
    $product = publish_shop_product_node($doc);
    $node = $product !== null ? publish_shop_child($product, $field) : null;

    return $node !== null ? trim($node->textContent, " \n\r\t\v\0") : '';
}

/**
 * The ids in one association of the product (categories, images, stock_availables ...), in the shop's order.
 *
 * @return string[]
 */
function publish_shop_association_ids(DOMDocument $doc, string $association): array
{
    $product = publish_shop_product_node($doc);
    $associations = $product !== null ? publish_shop_child($product, 'associations') : null;
    $list = $associations !== null ? publish_shop_child($associations, $association) : null;
    $ids = [];
    foreach ($list !== null ? $list->childNodes : [] as $item) {
        $id = $item instanceof DOMElement ? publish_shop_child($item, 'id') : null;
        if ($id !== null) {
            $ids[] = trim($id->textContent, " \n\r\t\v\0");
        }
    }

    return $ids;
}

/**
 * The ids of the product's images, in the shop's order.
 *
 * @return int[]
 */
function publish_shop_image_ids(DOMDocument $doc): array
{
    return array_values(array_filter(array_map('intval', publish_shop_association_ids($doc, 'images')), static fn (int $id): bool => $id > 0));
}

/**
 * The product fields this shop's webservice marks read-only (its synopsis schema: read_only / readOnly="true"); a PUT
 * that contains one of them is refused. [] when the synopsis cannot be read: PUBLISH_SHOP_PUT_SKIP covers the known ones.
 *
 * @param array{api: string, key: string} $ws
 *
 * @return string[]
 */
function publish_shop_read_only_fields(array $ws): array
{
    try {
        $raw = publish_shop_ws($ws, 'GET', 'products', ['schema' => 'synopsis', 'output_format' => 'XML'])['raw'];
    } catch (RuntimeException $e) {
        ps_vlog('product synopsis not read (' . $e->getMessage() . '): only the known read-only fields are left out');

        return [];
    }
    $doc = new DOMDocument();
    $previous = libxml_use_internal_errors(true);
    $loaded = $raw !== '' && $doc->loadXML($raw, LIBXML_NONET);
    libxml_use_internal_errors($previous);
    $product = $loaded ? publish_shop_product_node($doc) : null;
    $fields = [];
    foreach ($product !== null ? $product->childNodes : [] as $node) {
        if ($node instanceof DOMElement && ($node->getAttribute('read_only') === 'true' || $node->getAttribute('readOnly') === 'true')) {
            $fields[] = $node->tagName;
        }
    }

    return $fields;
}

/**
 * Per text field: in how many shop languages the new text differs from the product's current one.
 *
 * @param array<string, array<int, string>> $multilang field => language id => new text
 *
 * @return array<string, int>
 */
function publish_shop_text_changes(DOMDocument $doc, array $multilang): array
{
    $product = publish_shop_product_node($doc);
    $changes = [];
    foreach ($multilang as $field => $values) {
        $current = [];
        $node = $product !== null ? publish_shop_child($product, $field) : null;
        foreach ($node !== null ? $node->childNodes : [] as $language) {
            if ($language instanceof DOMElement && $language->tagName === 'language') {
                $current[(int) $language->getAttribute('id')] = $language->textContent;
            }
        }
        $changes[$field] = count(array_filter($values, static fn (string $text, int $id): bool => trim($text, " \n\r\t\v\0") !== trim($current[$id] ?? '', " \n\r\t\v\0"), ARRAY_FILTER_USE_BOTH));
    }

    return $changes;
}

/**
 * The PUT body for --update: the product as the shop gave it, with the new texts (only the languages given; other
 * languages keep theirs), the module's features (an existing value of the same feature is replaced, other features
 * stay), the new cover, and without the fields the shop refuses on PUT nor the empty ones (left out, the shop keeps
 * them NULL or empty). The other fields go back as they were.
 *
 * Associations: only product_features is sent (when there are features). PrestaShop calls the setter of every
 * association in a PUT (categories, combinations, tags, accessories, product_bundle ...) and leaves the ones that are
 * not in it alone; sending them back unchanged gains nothing and can fail: PrestaShop 8.1 refuses an empty
 * product_bundle of a product that is not a pack ("Error occurred while setting the product_bundle value"), after
 * it saved the fields. Leaving them out keeps the categories, combinations, images and stock as they are.
 *
 * @param array<string, array<int, string>> $multilang field => language id => text
 * @param array<int, array{feature: int, value: int, label: string}> $features
 * @param string[] $skip fields left out
 * @param int[] $dropFeatures features taken off the product
 * @param array<string, string> $plain plain fields set (reference, id_category_default)
 * @param int[]|null $categories the product's categories (null: as they are)
 *
 * @throws RuntimeException when the document has no product
 */
function publish_shop_update_xml(DOMDocument $current, array $multilang, array $features, int $coverId, array $skip, array $dropFeatures = [], array $plain = [], ?array $categories = null): string
{
    $doc = clone $current;
    $product = publish_shop_product_node($doc);
    if ($product === null) {
        throw new RuntimeException('no product in the document.');
    }
    foreach ($skip as $field) {
        $node = publish_shop_child($product, $field);
        $node?->parentNode?->removeChild($node);
    }
    // An empty plain field is NULL (or '') in the database. Sent back as '', the shop stores 0 in a nullable number
    // (low_stock_threshold NULL became 0 on PrestaShop 8.1); left out, it stores NULL (or '') again.
    foreach (iterator_to_array($product->childNodes) as $node) {
        if ($node instanceof DOMElement && !in_array($node->tagName, ['id', 'id_default_image'], true) && trim($node->textContent, " \n\r\t\v\0") === '' && !publish_shop_has_elements($node)) {
            $product->removeChild($node);
        }
    }
    foreach ($plain as $field => $value) {
        $node = publish_shop_child($product, $field) ?? $product->appendChild($doc->createElement($field));
        while ($node->firstChild !== null) {
            $node->removeChild($node->firstChild);
        }
        $node->appendChild($doc->createTextNode($value));
    }
    foreach ($multilang as $field => $values) {
        $node = publish_shop_child($product, $field);
        if ($node === null) {
            ps_vlog("product field '$field' is not in this shop's webservice: left out");
            continue;
        }
        foreach ($values as $languageId => $text) {
            $language = null;
            foreach ($node->childNodes as $child) {
                if ($child instanceof DOMElement && $child->tagName === 'language' && (int) $child->getAttribute('id') === $languageId) {
                    $language = $child;
                }
            }
            if ($language === null) {
                $language = $node->appendChild($doc->createElement('language'));
                if ($language instanceof DOMElement) {
                    $language->setAttribute('id', (string) $languageId);
                }
            }
            while ($language->firstChild !== null) {
                $language->removeChild($language->firstChild);
            }
            $language->appendChild($doc->createTextNode($text));
        }
    }
    // id_default_image is not a column: sent, the shop makes that image the cover; left out, the cover stays.
    $cover = publish_shop_child($product, 'id_default_image');
    if ($cover !== null && $coverId > 0) {
        while ($cover->firstChild !== null) {
            $cover->removeChild($cover->firstChild);
        }
        $cover->appendChild($doc->createTextNode((string) $coverId));
    } elseif ($cover !== null) {
        $product->removeChild($cover);
    }
    // Only the associations this run changes are sent; the shop leaves the others alone when they are not in the PUT.
    $touchFeatures = $features !== [] || $dropFeatures !== [];
    $associations = publish_shop_child($product, 'associations');
    foreach ($associations !== null ? iterator_to_array($associations->childNodes) : [] as $list) {
        if (!($list instanceof DOMElement) || !(($list->tagName === 'product_features' && $touchFeatures) || ($list->tagName === 'categories' && $categories !== null))) {
            $associations->removeChild($list);
        }
    }
    if ($associations !== null && !$touchFeatures && $categories === null) {
        $product->removeChild($associations);
    }
    if ($categories !== null) {
        $associations = publish_shop_child($product, 'associations') ?? $product->appendChild($doc->createElement('associations'));
        if ($associations instanceof DOMElement) {
            $old = publish_shop_child($associations, 'categories');
            $old?->parentNode?->removeChild($old);
            $list = $associations->appendChild($doc->createElement('categories'));
            foreach ($categories as $categoryId) {
                $list->appendChild($doc->createElement('category'))->appendChild($doc->createElement('id'))->appendChild($doc->createTextNode((string) $categoryId));
            }
        }
    }
    if ($touchFeatures) {
        $associations = publish_shop_child($product, 'associations') ?? $product->appendChild($doc->createElement('associations'));
        $list = $associations instanceof DOMElement ? (publish_shop_child($associations, 'product_features') ?? $associations->appendChild($doc->createElement('product_features'))) : null;
        if ($list instanceof DOMElement) {
            $ours = array_merge(array_map(static fn (array $f): string => (string) $f['feature'], $features), array_map('strval', $dropFeatures));
            foreach (iterator_to_array($list->childNodes) as $item) {
                $featureId = $item instanceof DOMElement ? publish_shop_child($item, 'id') : null;
                if ($featureId !== null && in_array(trim($featureId->textContent, " \n\r\t\v\0"), $ours, true)) {
                    $list->removeChild($item);
                }
            }
            foreach ($features as $feature) {
                $item = $list->appendChild($doc->createElement('product_feature'));
                $item->appendChild($doc->createElement('id'))->appendChild($doc->createTextNode((string) $feature['feature']));
                $item->appendChild($doc->createElement('id_feature_value'))->appendChild($doc->createTextNode((string) $feature['value']));
            }
        }
    }

    return (string) $doc->saveXML();
}

/**
 * Removes the images the product got since $oldImages (the uploads of this run), to undo a failed update.
 * Best effort: returns how many were removed.
 *
 * @param array{api: string, key: string} $ws
 * @param int[] $oldImages
 */
function publish_shop_remove_new_images(array $ws, int $id, array $oldImages): int
{
    try {
        $new = array_diff(publish_shop_image_ids(publish_shop_product_doc($ws, $id)), $oldImages);
    } catch (RuntimeException $e) {
        fwrite(STDERR, "ps-module publish shop: the images of product #$id could not be read to undo the upload: " . publish_mask($e->getMessage()) . "\n");

        return 0;
    }
    $left = publish_shop_delete_images($ws, $id, array_values($new));
    if ($left !== []) {
        fwrite(STDERR, 'ps-module publish shop: new image(s) #' . implode(' #', $left) . " of product #$id not removed again: remove them by hand.\n");
    }

    return count($new) - count($left);
}

/**
 * Deletes images of the product; returns the ids that are still there afterwards ([] when all are gone).
 *
 * The answer of a DELETE is not trusted on its own: PrestaShop 8.1 deletes the image and then answers HTTP 500 with an
 * empty body (it tries to output the deleted image). So every DELETE is tried, and the product is read again to see
 * which images are really gone.
 *
 * @param array{api: string, key: string} $ws
 * @param int[] $imageIds
 *
 * @return int[]
 */
function publish_shop_delete_images(array $ws, int $id, array $imageIds): array
{
    if ($imageIds === []) {
        return [];
    }
    foreach ($imageIds as $imageId) {
        try {
            publish_shop_ws($ws, 'DELETE', "images/products/$id/$imageId");
        } catch (RuntimeException $e) {
            ps_vlog("DELETE of image #$imageId answered an error (" . $e->getMessage() . '): checked by reading the product');
        }
    }
    try {
        $current = publish_shop_image_ids(publish_shop_product_doc($ws, $id));
    } catch (RuntimeException $e) {
        fwrite(STDERR, "ps-module publish shop: the images of product #$id could not be read after deleting: " . publish_mask($e->getMessage()) . "\n");

        return $imageIds;
    }

    return array_values(array_intersect($imageIds, $current));
}

/**
 * The fields that --update must leave alone (PUBLISH_SHOP_KEEP, the categories and the stock) and that differ between
 * two reads of the product, as "field 'before' -> 'after'".
 *
 * @return string[]
 */
function publish_shop_kept_changes(DOMDocument $before, DOMDocument $after): array
{
    $changes = [];
    foreach (PUBLISH_SHOP_KEEP as $field) {
        $old = publish_shop_field($before, $field);
        $new = publish_shop_field($after, $field);
        // Prices come back as text with 6 decimals; compare them as numbers.
        if ($old !== $new && !(is_numeric($old) && is_numeric($new) && abs((float) $old - (float) $new) < 0.000001)) {
            $changes[] = "$field '$old' -> '$new'";
        }
    }
    foreach (['categories', 'stock_availables'] as $association) {
        $old = publish_shop_association_ids($before, $association);
        $new = publish_shop_association_ids($after, $association);
        sort($old);
        sort($new);
        if ($old !== $new) {
            $changes[] = "$association '" . implode(',', $old) . "' -> '" . implode(',', $new) . "'";
        }
    }

    return $changes;
}

/**
 * Everything the product gets, from the module repository: texts per module language, price, images, features.
 *
 * @param array<string, mixed> $ctx
 *
 * @return array{module: string, source: string, name: array<string, string>, short: array<string, string>, description: array<string, string>, price: float, images: string[], features: array<int, array{name: array<string, string>, value: array<string, string>}>, fallback: string[]}
 *
 * @throws RuntimeException when the docs (cover, framed screenshots, marketing texts) are missing
 */
function publish_shop_plan(array $ctx): array
{
    $repo = $ctx['repo'];
    $source = $ctx['languages'][0] ?? 'en';
    $docs = publish_json("$repo/docs/docs.json");
    $spec = $ctx['spec'];
    $displayName = (string) ($spec['display_name'] ?? $ctx['module']);
    $summary = (string) ($spec['description'] ?? '');
    $plan = ['module' => $ctx['module'], 'source' => $source, 'name' => [], 'short' => [], 'description' => [], 'fallback' => []];
    foreach ($ctx['languages'] as $iso) {
        $marketing = publish_json("$repo/docs/content/$iso/marketing.json");
        if ($marketing === []) {
            if ($iso === $source) {
                throw new RuntimeException("docs/content/$iso/marketing.json is missing: run vendor/bin/ps-module docs status.");
            }
            $plan['fallback'][] = $iso;
            continue;
        }
        $catalogue = $iso === $source ? [] : publish_json("$repo/i18n/$iso.json");
        $plan['name'][$iso] = publish_shop_translate($catalogue, $displayName);
        $plan['short'][$iso] = publish_shop_translate($catalogue, $summary);
        $plan['description'][$iso] = publish_shop_html((string) ($marketing['description'] ?? ''), array_map('strval', (array) ($marketing['features'] ?? [])));
    }

    $images = [];
    if (($docs['cover']['enabled'] ?? true) !== false) {
        $cover = is_file("$repo/docs/marketing/cover-1000.png") ? "$repo/docs/marketing/cover-1000.png" : "$repo/docs/marketing/cover.png";
        if (!is_file($cover)) {
            throw new RuntimeException('docs/marketing/cover-1000.png is missing: run vendor/bin/ps-module docs build.');
        }
        $images[] = $cover;
    }
    foreach ((array) ($docs['screenshots'] ?? []) as $shot) {
        $file = "$repo/docs/framed/en/" . (string) ($shot['id'] ?? '') . '.png';
        if (is_file($file)) {
            $images[] = $file;
        }
    }
    if (count($images) < 2) {
        throw new RuntimeException('no framed screenshots in docs/framed/en/: run vendor/bin/ps-module docs build.');
    }
    $plan['images'] = $images;
    $plan['price'] = round((float) ($docs['marketing']['price'] ?? 0), 6);
    $demo = publish_env($ctx, 'DEMO_SITE_URL');
    $plan['managed_features'] = publish_shop_managed_features($ctx, $demo === '' ? '' : rtrim($demo, '/') . '/' . trim(publish_env($ctx, 'DEMO_SITE_INTRO_PATH') ?: 'start', '/') . '/');
    $plan['changelog'] = publish_shop_changelog((string) @file_get_contents("$repo/CHANGELOG.md"));
    $plan['faq'] = publish_shop_faq_plan($ctx);

    return $plan;
}

/**
 * Whether the shop can give every image its own languages: it has the webservice resource heavenlangimages_images of
 * the module Language-Specific Product Images (heavenlangimages, 1.0.0+) and the key may GET and PUT it. False when the
 * resource list cannot be read.
 *
 * @param array{api: string, key: string} $ws
 */
function publish_shop_can_set_image_languages(array $ws): bool
{
    try {
        $raw = publish_shop_ws($ws, 'GET', '', ['output_format' => 'XML'])['raw'];
    } catch (RuntimeException $e) {
        ps_vlog('webservice resource list not read (' . $e->getMessage() . '): images for all languages');

        return false;
    }
    $doc = new DOMDocument();
    $previous = libxml_use_internal_errors(true);
    $loaded = $raw !== '' && $doc->loadXML($raw, LIBXML_NONET);
    libxml_use_internal_errors($previous);
    $api = $loaded && $doc->documentElement !== null ? publish_shop_child($doc->documentElement, 'api') : null;
    $node = $api === null ? null : publish_shop_child($api, PUBLISH_SHOP_IMAGE_LANGUAGES);

    return $node !== null && $node->getAttribute('get') === 'true' && $node->getAttribute('put') === 'true';
}

/**
 * The images to upload, in upload order, each with the shop languages that show it ([] = every language) and its
 * caption per shop language (iso => text).
 *
 * Without $perLanguage: the plan's images (the cover and the English frames) for every language, without captions.
 * With $perLanguage (the shop has heavenlangimages_images): the cover for every language with the product name as
 * caption, then per screenshot of docs.json one frame per module language the shop has (docs/framed/<iso>/<id>.png,
 * caption = the frame title of that language); shop languages without a frame of their own share the English frame.
 * A screenshot that every shop language sees in English is one image for every language.
 *
 * @param array<string, mixed> $ctx
 * @param array<string, mixed> $plan
 * @param array<int, array{iso: string, name: string, module: string|null}> $languages
 *
 * @return list<array{file: string, languages: string[], legends: array<string, string>}>
 */
function publish_shop_image_set(array $ctx, array $plan, array $languages, bool $perLanguage): array
{
    if (!$perLanguage) {
        return array_map(static fn (string $file): array => ['file' => $file, 'languages' => [], 'legends' => []], $plan['images']);
    }
    $repo = $ctx['repo'];
    $source = (string) $plan['source'];
    $set = [];
    $first = (string) ($plan['images'][0] ?? '');
    if (str_contains($first, '/docs/marketing/cover')) {
        $legends = [];
        foreach ($languages as $language) {
            $legends[$language['iso']] = publish_shop_legend((string) ($plan['name'][$language['module'] ?? $source] ?? $plan['name'][$source] ?? ''));
        }
        $set[] = ['file' => $first, 'languages' => [], 'legends' => array_filter($legends, static fn (string $l): bool => $l !== '')];
    }
    $captions = [$source => publish_json("$repo/docs/content/$source/screenshots.json")];
    foreach ((array) (publish_json("$repo/docs/docs.json")['screenshots'] ?? []) as $shot) {
        $id = (string) ($shot['id'] ?? '');
        $english = "$repo/docs/framed/$source/$id.png";
        if ($id === '' || !is_file($english)) {
            continue;
        }
        $groups = [];
        foreach ($languages as $language) {
            $module = $language['module'];
            $own = $module !== null && $module !== $source && is_file("$repo/docs/framed/$module/$id.png");
            $file = $own ? "$repo/docs/framed/$module/$id.png" : $english;
            $captionLanguage = $own ? $module : $source;
            $captions[$captionLanguage] ??= publish_json("$repo/docs/content/$captionLanguage/screenshots.json");
            $title = (string) ($captions[$captionLanguage][$id]['title'] ?? $captions[$source][$id]['title'] ?? '');
            $groups[$file]['languages'][] = $language['iso'];
            $groups[$file]['legends'][$language['iso']] = publish_shop_legend($title);
        }
        foreach ($groups as $file => $group) {
            $set[] = [
                'file' => (string) $file,
                'languages' => count($groups) === 1 ? [] : $group['languages'],
                'legends' => array_filter($group['legends'], static fn (string $l): bool => $l !== ''),
            ];
        }
    }

    return $set;
}

/**
 * A caption PrestaShop accepts for an image (ps_image_lang.legend): one line, without < > = { }, at most 128 characters.
 */
function publish_shop_legend(string $text): string
{
    $clean = trim((string) preg_replace('/[\x00-\x1F\x7F<>={}]+/u', ' ', $text), " \n\r\t\v\0");

    return publish_shop_cut((string) preg_replace('/\s{2,}/u', ' ', $clean), 128);
}

/**
 * Gives every uploaded image its languages and captions through heavenlangimages_images (PUT per image). Returns the
 * problems ([] when all went well); a problem never undoes the upload: the image then shows in every language.
 *
 * @param array{api: string, key: string} $ws
 * @param list<array{file: string, languages: string[], legends: array<string, string>}> $set
 * @param int[] $imageIds the ids of the uploaded images, in upload order
 *
 * @return string[]
 */
function publish_shop_set_image_languages(array $ws, array $set, array $imageIds): array
{
    if (count($imageIds) !== count($set)) {
        return ['the shop lists ' . count($imageIds) . ' new image(s) for ' . count($set) . ' upload(s): the languages of the images were not set'];
    }
    $problems = [];
    foreach ($set as $n => $entry) {
        try {
            publish_shop_ws($ws, 'PUT', PUBLISH_SHOP_IMAGE_LANGUAGES . '/' . $imageIds[$n], [], publish_shop_image_languages_xml($entry['languages'], $entry['legends']));
        } catch (RuntimeException $e) {
            $problems[] = 'image #' . $imageIds[$n] . ' (' . basename(dirname($entry['file'])) . '/' . basename($entry['file']) . '): ' . publish_mask($e->getMessage());
        }
    }

    return $problems;
}

/**
 * The PUT body of heavenlangimages_images: the languages of the image by iso code (none = every language) and its
 * captions per language.
 *
 * @param string[] $isos
 * @param array<string, string> $legends iso => caption
 */
function publish_shop_image_languages_xml(array $isos, array $legends): string
{
    $doc = new DOMDocument('1.0', 'UTF-8');
    $image = $doc->appendChild($doc->createElement('prestashop'))->appendChild($doc->createElement('heavenlangimages_image'));
    $list = $image->appendChild($doc->createElement('languages'));
    foreach ($isos as $iso) {
        $list->appendChild($doc->createElement('language'))->appendChild($doc->createElement('iso_code'))->appendChild($doc->createTextNode($iso));
    }
    if ($legends !== []) {
        $captions = $image->appendChild($doc->createElement('legends'));
        foreach ($legends as $iso => $text) {
            $legend = $captions->appendChild($doc->createElement('legend'));
            $legend->appendChild($doc->createElement('iso_code'))->appendChild($doc->createTextNode((string) $iso));
            $legend->appendChild($doc->createElement('value'))->appendChild($doc->createCDATASection($text));
        }
    }

    return (string) $doc->saveXML();
}

/**
 * The image line of the plan: how many images, and whether they get languages of their own.
 *
 * @param array<string, mixed> $ctx
 * @param list<array{file: string, languages: string[], legends: array<string, string>}> $set
 */
function publish_shop_describe_images(array $ctx, array $set, bool $perLanguage): string
{
    if (!$perLanguage) {
        return implode(', ', array_map(static fn (array $e): string => publish_shop_relative($ctx, $e['file']), $set))
            . ' (first = cover; every language: the shop has no ' . PUBLISH_SHOP_IMAGE_LANGUAGES . ' resource with GET and PUT for this key)';
    }
    $own = count(array_filter($set, static fn (array $e): bool => $e['languages'] !== []));

    return count($set) . ' (first = cover; ' . $own . ' frame(s) for some languages only, languages and captions set through ' . PUBLISH_SHOP_IMAGE_LANGUAGES . ')';
}

/**
 * The translation of an English text in a module catalogue (i18n/<iso>.json: domain -> English -> translation or
 * {text, machine}); the English text itself when the catalogue does not have it.
 *
 * @param array<string, mixed> $catalogue
 */
function publish_shop_translate(array $catalogue, string $english): string
{
    foreach ((array) ($catalogue['strings'] ?? []) as $strings) {
        $found = is_array($strings) ? ($strings[$english] ?? null) : null;
        $text = is_array($found) ? (string) ($found['text'] ?? '') : (string) $found;
        if ($text !== '') {
            return $text;
        }
    }

    return $english;
}

/**
 * The product description as HTML: the marketing text in paragraphs (**bold** kept), then the features as a list.
 *
 * @param string[] $features
 */
function publish_shop_html(string $text, array $features): string
{
    $inline = static fn (string $s): string => (string) preg_replace('/\*\*(.+?)\*\*/u', '<strong>$1</strong>', htmlspecialchars($s, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    $html = '';
    foreach (preg_split('/\R\s*\R/u', trim($text, " \n\r\t\v\0")) ?: [] as $paragraph) {
        if (trim($paragraph, " \n\r\t\v\0") !== '') {
            $html .= '<p>' . str_replace("\n", '<br>', $inline(trim($paragraph, " \n\r\t\v\0"))) . "</p>\n";
        }
    }
    $features = array_filter(array_map('trim', $features), static fn (string $f): bool => $f !== '');
    if ($features !== []) {
        $html .= "<ul>\n" . implode('', array_map(static fn (string $f): string => '<li>' . $inline($f) . "</li>\n", $features)) . "</ul>\n";
    }

    return $html;
}

/**
 * A friendly URL part: Latin scripts transliterated to ASCII; '' for other scripts (the caller uses English then).
 */
function publish_shop_slug(string $text): string
{
    if (preg_match('/[^\p{Latin}\P{L}]/u', $text) === 1) {
        return '';
    }
    $ascii = function_exists('transliterator_transliterate') ? (string) transliterator_transliterate('Any-Latin; Latin-ASCII; Lower()', $text) : strtolower($text);

    return trim(substr(trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($ascii)), '-'), 0, 128), '-');
}

/**
 * Cuts a text to at most $max characters, at a word boundary when possible.
 */
function publish_shop_cut(string $text, int $max): string
{
    if (mb_strlen($text) <= $max) {
        return $text;
    }
    $cut = mb_substr($text, 0, $max);
    $space = mb_strrpos($cut, ' ');

    return rtrim($space !== false && $space > $max / 2 ? mb_substr($cut, 0, $space) : $cut, ' ,.;:-');
}

/**
 * The languages installed in the shop, each with the module language whose texts it gets (null: none, English then).
 * Matched on PrestaShop's iso code (si, vn ...), else on the first part of the language code (pt-br -> pt).
 *
 * @param array{api: string, key: string} $ws
 * @param array<string, mixed> $ctx
 *
 * @return array<int, array{iso: string, name: string, module: string|null}>
 */
function publish_shop_languages(array $ws, array $ctx): array
{
    $rows = publish_shop_ws($ws, 'GET', 'languages', ['display' => '[id,iso_code,language_code,name]'])['body']['languages'] ?? [];
    $languages = [];
    foreach ((array) $rows as $row) {
        $iso = strtolower((string) ($row['iso_code'] ?? ''));
        $languages[(int) $row['id']] = ['iso' => $iso, 'name' => (string) ($row['name'] ?? $iso), 'module' => publish_shop_module_language($ctx, $iso, (string) ($row['language_code'] ?? ''))];
    }
    if ($languages === []) {
        throw new RuntimeException('the shop lists no languages (does the webservice key have GET on languages?).');
    }

    return $languages;
}

/**
 * The module language whose texts a shop language gets: by PrestaShop's iso code (si, vn ...), else by the first part
 * of its language code (pt-br -> pt, en-gb -> en); null when the module has no texts in it.
 *
 * @param array<string, mixed> $ctx
 */
function publish_shop_module_language(array $ctx, string $psIso, string $languageCode): ?string
{
    $psIso = strtolower($psIso);
    $prefix = strtolower(explode('-', $languageCode)[0]);
    $module = null;
    foreach ($ctx['catalog'] as $key => $info) {
        if ((string) ($info['ps_iso'] ?? $key) === $psIso) {
            $module = (string) $key;
        }
    }
    $module ??= isset($ctx['catalog'][$prefix]) ? $prefix : null;

    return $module !== null && in_array($module, $ctx['languages'], true) ? $module : null;
}

/**
 * The product with the module's reference in the shop, or null.
 *
 * @param array{api: string, key: string} $ws
 *
 * @return array{id: int, active: bool}|null
 */
function publish_shop_find_product(array $ws, string $module): ?array
{
    $rows = publish_shop_ws($ws, 'GET', 'products', ['display' => '[id,active,reference]', 'filter[reference]' => "[$module]"])['body']['products'] ?? [];
    foreach ((array) $rows as $row) {
        if ((string) ($row['reference'] ?? '') === $module) {
            return ['id' => (int) $row['id'], 'active' => (string) ($row['active'] ?? '0') === '1'];
        }
    }

    return null;
}

/**
 * Products whose name equals one of the module's names (any language, case ignored): a product made by hand before,
 * without the module's reference. Creating another one would be a duplicate.
 *
 * @param array{api: string, key: string} $ws
 * @param array<string, string> $names module language => product name
 *
 * @return array<int, array{id: int, reference: string, active: bool}>
 */
function publish_shop_find_by_name(array $ws, array $names): array
{
    $rows = (array) (publish_shop_ws($ws, 'GET', 'products', ['display' => '[id,name,reference,active]'])['body']['products'] ?? []);
    $found = [];
    foreach ($rows as $row) {
        if (is_array($row) && publish_shop_match([$row], 'name', $names) !== null) {
            $found[] = ['id' => (int) $row['id'], 'reference' => (string) ($row['reference'] ?? ''), 'active' => (string) ($row['active'] ?? '0') === '1'];
        }
    }

    return $found;
}

/**
 * The field and association names of a product in this shop's webservice (its blank schema), so only fields the
 * PrestaShop version knows are sent.
 *
 * @param array{api: string, key: string} $ws
 *
 * @return array{fields: string[], associations: string[]}
 */
function publish_shop_schema(array $ws): array
{
    // XML: the JSON form of a blank schema leaves the empty fields out.
    $raw = publish_shop_ws($ws, 'GET', 'products', ['schema' => 'blank', 'output_format' => 'XML'])['raw'];
    $previous = libxml_use_internal_errors(true);
    $xml = simplexml_load_string($raw);
    libxml_use_internal_errors($previous);
    $product = $xml !== false ? $xml->product : null;
    if ($product === null || $product->count() === 0) {
        throw new RuntimeException('the shop did not return the product schema.');
    }
    $fields = [];
    foreach ($product->children() as $name => $node) {
        $fields[] = (string) $name;
    }
    $associations = [];
    foreach ($product->associations->children() as $name => $node) {
        $associations[] = (string) $name;
    }
    // Without these the product could end up active (PrestaShop's default) or not be found again: refuse.
    $missing = array_diff(['active', 'reference', 'price', 'name'], $fields);
    if ($missing !== []) {
        throw new RuntimeException('the product schema of the shop lacks ' . implode(', ', $missing) . ': nothing created.');
    }

    return ['fields' => $fields, 'associations' => $associations];
}

/**
 * Finds or creates every feature and its value in the shop; returns the pairs for the product.
 *
 * @param array{api: string, key: string} $ws
 * @param array<int, array{name: array<string, string>, value: array<string, string>}> $features
 * @param array<int, array{iso: string, name: string, module: string|null}> $languages
 *
 * @return array<int, array{feature: int, value: int, label: string}>
 */
function publish_shop_features(array $ws, array $features, array $languages): array
{
    $existing = (array) (publish_shop_ws($ws, 'GET', 'product_features', ['display' => 'full'])['body']['product_features'] ?? []);
    $pairs = [];
    foreach ($features as $feature) {
        $label = ($feature['name']['en'] ?? '?') . ': ' . ($feature['value']['en'] ?? '?');
        $featureId = publish_shop_match($existing, 'name', $feature['name']);
        if ($featureId === null) {
            $xml = publish_shop_xml('product_feature', [], ['name' => publish_shop_lang_values($feature['name'], $languages, 128)]);
            $featureId = (int) (publish_shop_ws($ws, 'POST', 'product_features', [], $xml)['body']['product_feature']['id'] ?? 0);
            echo "  feature created: {$feature['name']['en']} (#$featureId)\n";
            // The next value of the same feature finds it (a feature with several values: versions, languages).
            $existing[] = ['id' => $featureId, 'name' => [['id' => 0, 'value' => $feature['name']['en'] ?? '']]];
        }
        $values = (array) (publish_shop_ws($ws, 'GET', 'product_feature_values', ['display' => 'full', 'filter[id_feature]' => "[$featureId]"])['body']['product_feature_values'] ?? []);
        $values = array_filter($values, static fn ($v): bool => is_array($v) && (string) ($v['custom'] ?? '0') === '0');
        $valueId = publish_shop_match($values, 'value', $feature['value']);
        if ($valueId === null) {
            $xml = publish_shop_xml('product_feature_value', ['id_feature' => (string) $featureId, 'custom' => '0'], ['value' => publish_shop_lang_values($feature['value'], $languages, 255)]);
            $valueId = (int) (publish_shop_ws($ws, 'POST', 'product_feature_values', [], $xml)['body']['product_feature_value']['id'] ?? 0);
            echo "  feature value created: $label (#$valueId)\n";
        }
        if ($featureId > 0 && $valueId > 0) {
            $pairs[] = ['feature' => $featureId, 'value' => $valueId, 'label' => $label];
        }
    }

    return $pairs;
}

/**
 * The id of the first row whose multilingual field has one of the given texts in any language (case ignored).
 *
 * @param array<int|string, mixed> $rows
 * @param array<string, string> $texts
 */
function publish_shop_match(array $rows, string $field, array $texts): ?int
{
    $wanted = array_map(static fn (string $t): string => mb_strtolower(trim($t, " \n\r\t\v\0")), array_values($texts));
    foreach ($rows as $row) {
        $values = is_array($row) ? ($row[$field] ?? '') : '';
        $values = is_array($values) ? array_map(static fn ($v): string => is_array($v) ? (string) ($v['value'] ?? '') : (string) $v, $values) : [(string) $values];
        foreach ($values as $value) {
            if ($value !== '' && in_array(mb_strtolower(trim($value, " \n\r\t\v\0")), $wanted, true)) {
                return (int) $row['id'];
            }
        }
    }

    return null;
}

/**
 * A text per shop language id: the module language's text, else the source language's.
 *
 * @param array<string, string> $texts module language => text
 * @param array<int, array{iso: string, name: string, module: string|null}> $languages
 *
 * @return array<int, string>
 */
function publish_shop_lang_values(array $texts, array $languages, int $max = 0, string $source = 'en'): array
{
    $values = [];
    foreach ($languages as $id => $language) {
        $text = $texts[$language['module'] ?? $source] ?? $texts[$source] ?? '';
        $values[$id] = $max > 0 ? publish_shop_cut($text, $max) : $text;
    }

    return $values;
}

/**
 * The XML of the new product: only fields this shop knows, inactive, virtual, every language filled in.
 *
 * @param array<string, mixed> $plan
 * @param array<int, array{iso: string, name: string, module: string|null}> $languages
 * @param array{fields: string[], associations: string[]} $schema
 * @param array<int, array{feature: int, value: int, label: string}> $features
 */
function publish_shop_product_xml(array $plan, array $languages, array $schema, array $features, int $category, int $tax): string
{
    $fields = [
        'reference' => (string) ($plan['reference'] ?? $plan['module'] ?? ''),
        'active' => '0',
        'state' => '1',
        'type' => 'virtual',
        'is_virtual' => '1',
        'product_type' => 'virtual',
        'price' => sprintf('%.6f', $plan['price']),
        'id_category_default' => (string) $category,
        'available_for_order' => '1',
        'show_price' => '1',
        'visibility' => 'both',
        'condition' => 'new',
        'minimal_quantity' => '1',
    ];
    if ($tax > 0) {
        $fields['id_tax_rules_group'] = (string) $tax;
    }
    $multilang = publish_shop_multilang($plan, $languages);
    foreach (array_keys($fields + $multilang) as $field) {
        if (!in_array($field, $schema['fields'], true)) {
            ps_vlog("product field '$field' is not in this shop's webservice: left out");
            unset($fields[$field], $multilang[$field]);
        }
    }
    $associations = [];
    if (in_array('categories', $schema['associations'], true)) {
        $associations['categories'] = array_map(static fn (int $c): array => ['category', ['id' => (string) $c]], (array) ($plan['categories'] ?? [$category]));
    }
    if ($features !== [] && in_array('product_features', $schema['associations'], true)) {
        $associations['product_features'] = array_map(static fn (array $f): array => ['product_feature', ['id' => (string) $f['feature'], 'id_feature_value' => (string) $f['value']]], $features);
    }

    return publish_shop_xml('product', $fields, $multilang, $associations);
}

/**
 * The texts of the product per shop language id: name, short description, description, friendly URL and meta texts.
 * Creating and updating use the same texts.
 *
 * @param array<string, mixed> $plan
 * @param array<int, array{iso: string, name: string, module: string|null}> $languages
 *
 * @return array<string, array<int, string>> field => language id => text
 */
function publish_shop_multilang(array $plan, array $languages): array
{
    $source = $plan['source'];
    $slugs = [];
    foreach ($plan['name'] as $iso => $name) {
        $slugs[$iso] = publish_shop_slug($name) ?: publish_shop_slug($plan['name'][$source]);
    }

    return [
        'name' => publish_shop_lang_values($plan['name'], $languages, 128, $source),
        'description_short' => publish_shop_lang_values(array_map(static fn (string $s): string => '<p>' . htmlspecialchars($s, ENT_QUOTES | ENT_HTML5, 'UTF-8') . '</p>', $plan['short']), $languages, 0, $source),
        'description' => publish_shop_lang_values($plan['description'], $languages, 0, $source),
        'link_rewrite' => publish_shop_lang_values($slugs, $languages, 128, $source),
        'meta_title' => publish_shop_lang_values($plan['name'], $languages, 128, $source),
        'meta_description' => publish_shop_lang_values($plan['short'], $languages, 255, $source),
    ];
}

/**
 * Webservice XML for one object: plain fields, multilingual fields (language id => text) and associations
 * (name => list of [node name, fields]).
 *
 * @param array<string, string> $fields
 * @param array<string, array<int, string>> $multilang
 * @param array<string, array<int, array{0: string, 1: array<string, string>}>> $associations
 */
function publish_shop_xml(string $node, array $fields, array $multilang, array $associations = []): string
{
    $doc = new DOMDocument('1.0', 'UTF-8');
    $root = $doc->appendChild($doc->createElement('prestashop'));
    $object = $root->appendChild($doc->createElement($node));
    foreach ($fields as $name => $value) {
        $object->appendChild($doc->createElement($name))->appendChild($doc->createTextNode($value));
    }
    foreach ($multilang as $name => $values) {
        $field = $object->appendChild($doc->createElement($name));
        foreach ($values as $id => $value) {
            $language = $field->appendChild($doc->createElement('language'));
            if ($language instanceof DOMElement) {
                $language->setAttribute('id', (string) $id);
            }
            $language->appendChild($doc->createTextNode($value));
        }
    }
    if ($associations !== []) {
        $list = $object->appendChild($doc->createElement('associations'));
        foreach ($associations as $name => $items) {
            $group = $list->appendChild($doc->createElement($name));
            foreach ($items as [$itemName, $itemFields]) {
                $item = $group->appendChild($doc->createElement($itemName));
                foreach ($itemFields as $fieldName => $value) {
                    $item->appendChild($doc->createElement($fieldName))->appendChild($doc->createTextNode($value));
                }
            }
        }
    }

    return (string) $doc->saveXML();
}

/**
 * Prints what the product will get: name, price, category, tax rule, features, images and the language mapping.
 *
 * @param array<string, mixed> $ctx
 * @param array<string, mixed> $plan
 * @param array<int, array{iso: string, name: string, module: string|null}>|null $languages null: shop not asked
 * @param string|null $images the image line (publish_shop_describe_images()); null: the plan's images
 */
function publish_shop_print_plan(array $ctx, array $plan, ?array $languages, int $category, int $tax, ?string $images = null): void
{
    $source = $plan['source'];
    echo "Sales shop product for {$ctx['module']} {$ctx['version']}:\n";
    printf("  %-13s %s\n", 'Reference', (string) ($plan['reference'] ?? 'H + the initials of ' . basename($ctx['repo']) . ' (unique in the shop)'));
    printf("  %-13s %s\n", 'Name', $plan['name'][$source]);
    printf("  %-13s %.2f excl. tax, tax rule %s\n", 'Price', $plan['price'], $tax > 0 ? "#$tax" : 'none (set it by hand)');
    printf("  %-13s #%d\n", 'Category', $category);
    printf("  %-13s %s\n", 'Features', implode('; ', array_map(static fn (array $f): string => $f['name'] . ': ' . implode(', ', $f['values']), $plan['managed_features'])));
    printf("  %-13s %s\n", 'Changelog', count($plan['changelog']) . ' version(s) from CHANGELOG.md (English, every language)');
    printf("  %-13s %s\n", 'Images', $images ?? implode(', ', array_map(static fn (string $f): string => publish_shop_relative($ctx, $f), $plan['images'])) . ' (first = cover)');
    printf("  %-13s %s\n", 'Status', 'INACTIVE (you activate it), virtual product; the zip is added by hand');
    if ($plan['fallback'] !== []) {
        printf("  %-13s %s\n", 'No texts', implode(' ', $plan['fallback']) . ' (no docs/content/<iso>/marketing.json: English)');
    }
    if ($languages === null) {
        printf("  %-13s %s\n", 'Languages', implode(' ', array_keys($plan['name'])) . ' (module); the shop decides which are used');

        return;
    }
    $parts = [];
    foreach ($languages as $language) {
        $parts[] = $language['iso'] . ($language['module'] === null ? '=English' : ($language['module'] !== $language['iso'] ? '=' . $language['module'] : ''));
    }
    printf("  %-13s %s\n", 'Languages', implode(' ', $parts) . ' (' . count($languages) . ' in the shop)');
}

/**
 * A path relative to the repository, for messages.
 *
 * @param array<string, mixed> $ctx
 */
function publish_shop_relative(array $ctx, string $file): string
{
    return str_starts_with($file, $ctx['repo'] . '/') ? substr($file, strlen($ctx['repo']) + 1) : $file;
}

/**
 * One webservice request (JSON answers; XML or a file upload as body). The key goes as HTTP Basic login, or as the
 * ws_key parameter when the server drops that header. Throws with the shop's own error messages.
 *
 * @param array{api: string, key: string} $ws
 * @param array<string, string> $query
 * @param array<string, CURLFile>|null $upload multipart fields
 *
 * @return array{status: int, body: array<string, mixed>, raw: string}
 *
 * @throws RuntimeException on a network error or an HTTP error
 */
function publish_shop_ws(array $ws, string $method, string $path, array $query = [], ?string $xml = null, ?array $upload = null): array
{
    static $keyInQuery = false;
    if (!function_exists('curl_init')) {
        throw new RuntimeException('the PHP curl extension is needed for publish shop.');
    }
    $query += ['output_format' => 'JSON'];
    for ($attempt = 0; $attempt < 2; ++$attempt) {
        $params = $keyInQuery ? $query + ['ws_key' => $ws['key']] : $query;
        $url = $ws['api'] . '/' . $path . '?' . http_build_query($params);
        $ch = curl_init($url);
        $options = [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => 120, CURLOPT_CUSTOMREQUEST => $method, CURLOPT_USERAGENT => 'ps-module publish shop'];
        if (!$keyInQuery) {
            $options[CURLOPT_USERPWD] = $ws['key'] . ':';
        }
        if ($xml !== null) {
            $options[CURLOPT_POSTFIELDS] = $xml;
            $options[CURLOPT_HTTPHEADER] = ['Content-Type: text/xml; charset=utf-8'];
        } elseif ($upload !== null) {
            $options[CURLOPT_POSTFIELDS] = $upload;
        }
        curl_setopt_array($ch, $options);
        $start = microtime(true);
        $raw = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        $location = (string) curl_getinfo($ch, CURLINFO_REDIRECT_URL);
        unset($ch);
        ps_vlog(sprintf('%s %s: HTTP %d, %s after %.1fs', $method, $ws['api'] . '/' . $path, $status, is_string($raw) ? publish_size(strlen($raw)) : 'no answer', microtime(true) - $start));
        if (!is_string($raw)) {
            throw new RuntimeException("$method /api/$path: no answer from the shop ($error).");
        }
        if ($status === 401 && !$keyInQuery) {
            // Some servers (PHP as CGI/FPM without the rewrite rule) drop the Authorization header: try ws_key.
            ps_vlog('HTTP 401 with Basic login: trying the ws_key parameter');
            $keyInQuery = true;
            continue;
        }
        break;
    }
    $body = json_decode((string) $raw, true);
    $body = is_array($body) ? $body : [];
    if ($status >= 300 && $status < 400) {
        throw new RuntimeException("$method /api/$path: the shop redirects (HTTP $status) to " . strtok($location, '?') . ': use that address in SALES_SHOP_URL.');
    }
    if ($status === 401) {
        throw new RuntimeException("$method /api/$path: the shop refuses the key (HTTP 401): check SALES_SHOP_WEBSERVICE_KEY and that the webservice is on (Advanced Parameters > Webservice).");
    }
    if ($status >= 400 || $status === 0) {
        $messages = array_map(static fn ($e): string => is_array($e) ? (string) ($e['message'] ?? '') : (string) $e, (array) ($body['errors'] ?? []));
        $hint = $status === 403 || $status === 405 ? ' (does the webservice key have this permission?)' : '';
        throw new RuntimeException("$method /api/$path: HTTP $status$hint " . ($messages !== [] ? implode('; ', $messages) : substr(strip_tags($raw), 0, 300)));
    }

    return ['status' => $status, 'body' => $body, 'raw' => $raw];
}
