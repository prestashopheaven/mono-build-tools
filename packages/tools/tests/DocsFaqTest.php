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

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../src/docs.php';

/**
 * src/docs-faq.php: the FAQ of a module (DOCS-12): validation, translation state, mark-translated, the skeleton and
 * the HTML of an answer.
 */
final class DocsFaqTest extends TestCase
{
    private string $docs = '';

    /**
     * An empty docs folder per test.
     */
    protected function setUp(): void
    {
        $this->docs = str_replace('\\', '/', sys_get_temp_dir()) . '/docs-faq-' . bin2hex(random_bytes(4)) . '/docs';
        mkdir("$this->docs/content/en", 0777, true);
        mkdir("$this->docs/content/nl", 0777, true);
    }

    /**
     * Removes the docs folder.
     */
    protected function tearDown(): void
    {
        $root = dirname($this->docs);
        $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($items as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($root);
    }

    /**
     * @return array<string, mixed>
     */
    private function ctx(): array
    {
        return ['docs' => $this->docs, 'repo' => dirname($this->docs), 'module' => 'heavenfoo', 'version' => '1.2.0', 'source' => 'en', 'languages' => ['en', 'nl'], 'catalog' => ['en' => ['name' => 'English'], 'nl' => ['name' => 'Dutch']]];
    }

    /**
     * A valid FAQ with $count questions in a language.
     *
     * @param array<string, mixed> $meta
     *
     * @return array<string, mixed>
     */
    private static function faq(string $iso, int $count = 5, string $prefix = 'Question', array $meta = []): array
    {
        $items = [];
        for ($i = 1; $i <= $count; ++$i) {
            $items[] = ['id' => "q-$i", 'question' => "$prefix number $i about the module?", 'answer' => "The answer to question $i, long enough to pass."];
        }

        return ['_meta' => $meta + ['module' => 'heavenfoo', 'version' => '1.2.0', 'language' => $iso], 'items' => $items];
    }

    /**
     * The problems docs_validate_faq() reports for a language.
     *
     * @return string[]
     */
    private function problems(string $iso): array
    {
        $found = [];
        docs_validate_faq($this->ctx(), $iso, docs_load_faq($this->ctx(), 'en'), static function (string $level, string $lang, string $file, string $message) use (&$found): void {
            $found[] = "$level: $message";
        });

        return $found;
    }

    public function testAValidSourceHasNoProblems(): void
    {
        docs_write_json("$this->docs/content/en/faq.json", self::faq('en'));

        self::assertSame([], $this->problems('en'));
    }

    public function testAMissingFaqIsAnError(): void
    {
        self::assertStringContainsString('missing: the FAQ of the module (DOCS-12) (create it with: ps-module docs init)', $this->problems('en')[0]);
        file_put_contents("$this->docs/content/en/faq.json", '{');
        self::assertStringContainsString('invalid JSON', $this->problems('en')[0]);
    }

    public function testTheRulesOfTheItems(): void
    {
        $faq = self::faq('en', 4);
        $faq['items'][] = ['id' => 'Bad Id', 'question' => 'Short?', 'answer' => 'TODO: answer'];
        $faq['items'][] = ['id' => 'q-1', 'question' => 'Can I mail info@example.com about it?', 'answer' => 'Yes, the AI does it for you, see https://example.com.'];
        $faq['items'][] = ['question' => 'No id at all, what happens then?', 'answer' => 'It is reported as a problem.'];
        docs_write_json("$this->docs/content/en/faq.json", $faq);

        $problems = implode("\n", $this->problems('en'));
        self::assertStringContainsString('every item needs an id', $problems);
        self::assertStringContainsString('an id is used twice', $problems);
        self::assertStringContainsString("id 'Bad Id' is not a slug", $problems);
        self::assertStringContainsString('Bad Id.question has 6 characters', $problems);
        self::assertStringContainsString('Bad Id.answer still has a TODO', $problems);
        self::assertStringContainsString('q-1: external URL, e-mail address or phone number', $problems);
        self::assertStringContainsString("q-1: 'AI': site texts never mention AI", $problems);
    }

    public function testTooFewQuestions(): void
    {
        docs_write_json("$this->docs/content/en/faq.json", self::faq('en', 3));

        self::assertStringContainsString('3 question(s) (allowed 5-15)', implode("\n", $this->problems('en')));
    }

    public function testATranslationIsRecordedAndFollowsTheSource(): void
    {
        docs_write_json("$this->docs/content/en/faq.json", self::faq('en'));
        docs_write_json("$this->docs/content/nl/faq.json", self::faq('nl'));
        self::assertStringContainsString('not translated (the questions are identical to en)', implode("\n", $this->problems('nl')));
        self::assertFalse(docs_mark_faq_translated($this->ctx(), 'nl')[0]);

        docs_write_json("$this->docs/content/nl/faq.json", self::faq('nl', 5, 'Vraag'));
        self::assertStringContainsString('translation not recorded', implode("\n", $this->problems('nl')));
        self::assertTrue(docs_mark_faq_translated($this->ctx(), 'nl')[0]);
        self::assertSame([], $this->problems('nl'));

        $changed = self::faq('en');
        $changed['items'][2]['answer'] = 'A new answer for the third question of the module.';
        docs_write_json("$this->docs/content/en/faq.json", $changed);
        self::assertStringContainsString('out of date: the en text changed for q-3', implode("\n", $this->problems('nl')));

        $more = self::faq('en', 6);
        docs_write_json("$this->docs/content/en/faq.json", $more);
        self::assertStringContainsString('missing questions of en: q-6', implode("\n", $this->problems('nl')));
        self::assertFalse(docs_mark_faq_translated($this->ctx(), 'nl')[0]);
        self::assertStringContainsString('missing or invalid', docs_mark_faq_translated($this->ctx(), 'de')[1]);
    }

    public function testTheSkeletonFailsUntilItIsWritten(): void
    {
        $skeleton = docs_faq_skeleton($this->ctx());
        docs_write_json("$this->docs/content/en/faq.json", $skeleton);

        self::assertCount(5, docs_faq_items($skeleton));
        self::assertStringContainsString('still has a TODO', implode("\n", $this->problems('en')));
    }

    public function testTheAnswerAsHtml(): void
    {
        self::assertSame('<p>One <strong>bold</strong> line.<br>Next line.</p><p>New &lt;p&gt; paragraph.</p>', docs_faq_html("One **bold** line.\nNext line.\n\nNew <p> paragraph."));
        self::assertSame('<ul><li>per shop</li><li>per group</li></ul>', docs_faq_html("- per shop\n- per group"));
        self::assertSame('<p>Choose:</p><ul><li>a</li><li>b</li></ul><p>Done.</p>', docs_faq_html("Choose:\n- a\n- b\nDone."));
        self::assertSame('', docs_faq_html(''));
    }
}
