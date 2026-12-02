<?php
/**
 * NOTICE OF LICENSE
 *
 * This source file is subject to the MIT License
 * that is bundled with this package in the file LICENSE.md.
 * It is also available through the world-wide-web at this URL:
 * https://opensource.org/licenses/MIT
 *
 * @author    prestahaven.com
 * @copyright Since 2026 George van Engers
 * @license   https://opensource.org/licenses/MIT MIT License
 */

/*
 * The FAQ of a module (DOCS-12, George, 2026-12-02): docs/content/<iso>/faq.json, written in the content stage like
 * the manual, translated into every language of i18n.json and published with the product on the sales shop (the FAQ
 * module there is filled from it). Loaded by docs.php:
 *
 *   {
 *     "_meta": {"module": "heavenfoo", "version": "1.2.0", "language": "en", "translated_from": {"<id>": "<hash>"}},
 *     "items": [
 *       {"id": "multistore", "question": "Does it work with multistore?", "answer": "Yes. ...\n\n- per shop\n- per group"}
 *     ]
 *   }
 *
 * id: a stable slug, the same in every language (the key of the sync on the sales shop). answer: plain text,
 * paragraphs separated by a blank line, **bold**, and lines that start with "- " become a list (docs_faq_html()).
 * Rules: DOCS_FAQ_ITEMS questions; question and answer lengths in DOCS_FAQ_QUESTION / DOCS_FAQ_ANSWER; no TODO, no URL,
 * e-mail address or phone number (REL-07), no personal names and no mention of AI (site texts, George 2026-12-02).
 */

declare(strict_types=1);

/** At least and at most this many questions per module. */
const DOCS_FAQ_ITEMS = [5, 15];

/** Length of a question (characters). */
const DOCS_FAQ_QUESTION = [10, 200];

/** Length of an answer (characters). */
const DOCS_FAQ_ANSWER = [20, 1500];

/** Words that may not appear on the site (George, 2026-12-02: never mention AI). */
const DOCS_FAQ_FORBIDDEN = '/\b(AI|A\.I\.|artificial intelligence|ChatGPT|GPT|Claude|LLM|Anthropic|OpenAI)\b/u';

/**
 * Path of the FAQ of a language.
 *
 * @param array<string, mixed> $ctx
 */
function docs_faq_file(array $ctx, string $iso): string
{
    return $ctx['docs'] . "/content/$iso/faq.json";
}

/**
 * Loads faq.json of a language; null when missing, ['_error' => ...] when invalid JSON.
 *
 * @param array<string, mixed> $ctx
 *
 * @return array<string, mixed>|null
 */
function docs_load_faq(array $ctx, string $iso): ?array
{
    $file = docs_faq_file($ctx, $iso);
    if (!is_file($file)) {
        return null;
    }
    $data = json_decode((string) file_get_contents($file), true);

    return is_array($data) ? $data : ['_error' => json_last_error_msg()];
}

/**
 * The questions of a FAQ by id (entries without an id are left out).
 *
 * @param array<string, mixed> $data
 *
 * @return array<string, array{question: string, answer: string}>
 */
function docs_faq_items(array $data): array
{
    $items = [];
    foreach ((array) ($data['items'] ?? []) as $item) {
        if (is_array($item) && is_string($item['id'] ?? null) && $item['id'] !== '') {
            $items[$item['id']] = ['question' => (string) ($item['question'] ?? ''), 'answer' => (string) ($item['answer'] ?? '')];
        }
    }

    return $items;
}

/**
 * Hashes of the questions and answers (per id), to see whether a translation is still up to date.
 *
 * @param array<string, mixed> $data
 *
 * @return array<string, string>
 */
function docs_faq_hashes(array $data): array
{
    $hashes = [];
    foreach (docs_faq_items($data) as $id => $item) {
        $hashes[$id] = docs_hash((string) json_encode([$item['question'], $item['answer']], JSON_UNESCAPED_UNICODE));
    }
    ksort($hashes);

    return $hashes;
}

/**
 * A new FAQ for the source language: TODO questions to replace.
 *
 * @param array<string, mixed> $ctx
 *
 * @return array<string, mixed>
 */
function docs_faq_skeleton(array $ctx): array
{
    return [
        '_meta' => ['module' => $ctx['module'], 'version' => $ctx['version'], 'language' => $ctx['source']],
        '_help' => 'The FAQ of the module (DOCS-12): ' . DOCS_FAQ_ITEMS[0] . '-' . DOCS_FAQ_ITEMS[1] . ' questions a merchant asks before buying or while setting it up (compatibility, multistore, themes, page caches, performance, uninstall, what happens to the data). id: a stable slug, the same in every language. answer: plain text; a blank line starts a paragraph, **bold**, lines starting with "- " become a list. No URLs, e-mail addresses, phone numbers, personal names or mentions of AI.',
        'items' => [
            ['id' => 'requirements', 'question' => 'TODO: Which PrestaShop versions does the module support?', 'answer' => 'TODO: answer'],
            ['id' => 'multistore', 'question' => 'TODO: Does it work in a multistore installation?', 'answer' => 'TODO: answer'],
            ['id' => 'theme', 'question' => 'TODO: Does it work with my theme?', 'answer' => 'TODO: answer'],
            ['id' => 'uninstall', 'question' => 'TODO: What happens when I uninstall it?', 'answer' => 'TODO: answer'],
            ['id' => 'setup', 'question' => 'TODO: How do I set it up?', 'answer' => 'TODO: answer'],
        ],
    ];
}

/**
 * Validates faq.json of one language: count, ids, lengths, TODOs, contact details, forbidden words, translation state.
 *
 * @param array<string, mixed> $ctx
 * @param array<string, mixed>|null $source
 * @param callable(string, string, string, string): void $add
 */
function docs_validate_faq(array $ctx, string $iso, ?array $source, callable $add): void
{
    $file = docs_rel($ctx, docs_faq_file($ctx, $iso));
    $data = docs_load_faq($ctx, $iso);
    if ($data === null) {
        $add('error', $iso, $file, 'missing: the FAQ of the module (DOCS-12)' . ($iso === $ctx['source'] ? ' (create it with: ps-module docs init)' : " (translate docs/content/{$ctx['source']}/faq.json; ps-module docs init creates a copy to translate)"));

        return;
    }
    if (isset($data['_error'])) {
        $add('error', $iso, $file, 'invalid JSON: ' . $data['_error']);

        return;
    }
    docs_validate_meta($ctx, $iso, $file, (array) ($data['_meta'] ?? []), $add);
    $raw = (array) ($data['items'] ?? []);
    $items = docs_faq_items($data);
    if (count($items) !== count($raw)) {
        $add('error', $iso, $file, 'every item needs an id (a slug, the same in every language)');
    }
    $ids = array_column(array_filter($raw, 'is_array'), 'id');
    if (count(array_unique($ids)) !== count($ids)) {
        $add('error', $iso, $file, 'an id is used twice');
    }
    if (count($items) < DOCS_FAQ_ITEMS[0] || count($items) > DOCS_FAQ_ITEMS[1]) {
        $add('error', $iso, $file, count($items) . ' question(s) (allowed ' . DOCS_FAQ_ITEMS[0] . '-' . DOCS_FAQ_ITEMS[1] . ')');
    }
    foreach ($items as $id => $item) {
        if (preg_match('/^[a-z0-9][a-z0-9-]{0,62}$/', $id) !== 1) {
            $add('error', $iso, $file, "id '$id' is not a slug (a-z, 0-9 and -, at most 63 characters)");
        }
        foreach (['question' => DOCS_FAQ_QUESTION, 'answer' => DOCS_FAQ_ANSWER] as $key => [$min, $max]) {
            $value = trim($item[$key], " \n\r\t");
            $length = mb_strlen($value);
            if (preg_match(DOCS_TODO, $value)) {
                $add('error', $iso, $file, "$id.$key still has a TODO");
            } elseif ($length < $min || $length > $max) {
                $add('error', $iso, $file, "$id.$key has $length characters (allowed $min-$max)");
            }
        }
        $contacts = docs_contact_details($item['question'] . "\n" . $item['answer']);
        if ($contacts !== []) {
            $add('error', $iso, $file, "$id: external URL, e-mail address or phone number (REL-07): " . implode(', ', $contacts));
        }
        if (preg_match(DOCS_FAQ_FORBIDDEN, $item['question'] . "\n" . $item['answer'], $m) === 1) {
            $add('error', $iso, $file, "$id: '{$m[0]}': site texts never mention AI (George, 2026-12-02)");
        }
    }
    if ($iso === $ctx['source'] || $source === null || isset($source['_error'])) {
        return;
    }
    $missing = array_diff(array_keys(docs_faq_items($source)), array_keys($items));
    if ($missing !== []) {
        $add('error', $iso, $file, 'missing questions of ' . $ctx['source'] . ': ' . implode(', ', $missing));
    }
    $state = docs_translation_state_faq($ctx, $iso, $data, $source);
    if ($state !== '') {
        $add('error', $iso, $file, $state);
    }
}

/**
 * Translation state of the FAQ compared with the source: '' when up to date, otherwise what to do.
 *
 * @param array<string, mixed> $ctx
 * @param array<string, mixed> $data
 * @param array<string, mixed> $source
 */
function docs_translation_state_faq(array $ctx, string $iso, array $data, array $source): string
{
    $mark = "then: ps-module docs mark-translated $iso faq";
    $questions = static fn (array $d): array => array_column(docs_faq_items($d), 'question');
    if ($questions($data) === $questions($source) && $questions($source) !== []) {
        return "not translated (the questions are identical to {$ctx['source']}): translate them, $mark";
    }
    $recorded = (array) ($data['_meta']['translated_from'] ?? []);
    if ($recorded === []) {
        return "translation not recorded: check it against {$ctx['source']}, $mark";
    }
    $changed = [];
    foreach (docs_faq_hashes($source) as $id => $hash) {
        if (($recorded[$id] ?? '') !== $hash) {
            $changed[] = $id;
        }
    }

    return $changed === [] ? '' : "out of date: the {$ctx['source']} text changed for " . implode(', ', $changed) . ". Update the translation, $mark";
}

/**
 * Records a translated FAQ as translated from the current source. Returns the message for the console and whether it
 * was recorded.
 *
 * @param array<string, mixed> $ctx
 *
 * @return array{0: bool, 1: string}
 */
function docs_mark_faq_translated(array $ctx, string $iso): array
{
    $source = docs_load_faq($ctx, $ctx['source']);
    $data = docs_load_faq($ctx, $iso);
    if ($source === null || $data === null || isset($data['_error']) || isset($source['_error'])) {
        return [false, "  $iso faq.json: missing or invalid"];
    }
    $missing = array_diff(array_keys(docs_faq_items($source)), array_keys(docs_faq_items($data)));
    $state = docs_translation_state_faq($ctx, $iso, $data, $source);
    if (str_starts_with($state, 'not translated') || $missing !== [] || preg_match(DOCS_TODO, (string) json_encode($data['items'] ?? [], JSON_UNESCAPED_UNICODE))) {
        return [false, "  $iso faq.json: NOT recorded: it still has TODOs, misses questions (" . implode(', ', $missing) . ") or has the {$ctx['source']} questions"];
    }
    $data['_meta']['translated_from'] = docs_faq_hashes($source);
    docs_write_json(docs_faq_file($ctx, $iso), $data);

    return [true, "  $iso faq.json: recorded as translated from the current {$ctx['source']} text"];
}

/**
 * An answer as simple HTML for the shop: paragraphs (<p>, a single line break becomes <br>), **bold** (<strong>) and
 * lists ("- " lines become <ul><li>). Everything else is escaped.
 */
function docs_faq_html(string $answer): string
{
    $html = '';
    if (trim($answer, " \n\r\t") === '') {
        return '';
    }
    foreach (preg_split('/\R\s*\R/u', trim($answer, " \n\r\t")) ?: [] as $block) {
        $lines = preg_split('/\R/u', trim($block, " \n\r\t")) ?: [];
        $inline = static fn (string $s): string => (string) preg_replace('/\*\*(.+?)\*\*/u', '<strong>$1</strong>', htmlspecialchars($s, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $list = array_filter($lines, static fn (string $l): bool => preg_match('/^\s*-\s+/', $l) === 1);
        if ($lines !== [] && count($list) === count($lines)) {
            $html .= '<ul>' . implode('', array_map(static fn (string $l): string => '<li>' . $inline((string) preg_replace('/^\s*-\s+/', '', $l)) . '</li>', $lines)) . '</ul>';
            continue;
        }
        $paragraph = [];
        $items = [];
        foreach ($lines as $line) {
            if (preg_match('/^\s*-\s+/', $line) === 1) {
                $items[] = '<li>' . $inline((string) preg_replace('/^\s*-\s+/', '', $line)) . '</li>';
                continue;
            }
            if ($items !== []) {
                $html .= ($paragraph !== [] ? '<p>' . implode('<br>', $paragraph) . '</p>' : '') . '<ul>' . implode('', $items) . '</ul>';
                $paragraph = [];
                $items = [];
            }
            $paragraph[] = $inline(trim($line, " \t"));
        }
        $html .= ($paragraph !== [] ? '<p>' . implode('<br>', $paragraph) . '</p>' : '') . ($items !== [] ? '<ul>' . implode('', $items) . '</ul>' : '');
    }

    return $html;
}
