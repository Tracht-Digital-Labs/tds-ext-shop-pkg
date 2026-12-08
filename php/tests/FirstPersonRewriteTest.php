<?php
declare(strict_types=1);

namespace Phinx\Migration {
    // Reading the package seed's constants needs Phinx's base class to exist;
    // see ShopSeedServicePackagesTest.
    if (!\class_exists(AbstractMigration::class)) {
        abstract class AbstractMigration
        {
        }
    }
}

namespace Tds\Ext\Shop\Tests {
    use PHPUnit\Framework\TestCase;
    use Tds\Ext\Shop\ShopModule;
    use Tds\Ext\Shop\Support\CatalogueSeed;
    use Tds\Ext\Shop\Support\FirstPersonRewrite;

    /**
     * No German shop sentence opens with "Ich" once the 2026-12-08 rewrite has
     * run over everything the seeds write. Checked without a database.
     */
    final class FirstPersonRewriteTest extends TestCase
    {
        /** A sentence, list item or answer that opens with "Ich". */
        private const OPENS_WITH_ICH = '/(?:^|[.!?:]\s+|\n\s*(?:-\s+)?)Ich\b/u';

        /** @return array<string,string> where => German text, as the seeds write it */
        private static function germanTexts(): array
        {
            $texts = [];
            $add = static function (string $where, array $t) use (&$texts): void {
                foreach (['teaser', 'meta', 'summary', 'body'] as $field) {
                    if (isset($t[$field])) {
                        $texts["{$where} {$field}"] = $t[$field];
                    }
                }
                foreach ($t['faq'] ?? [] as $i => $qa) {
                    $texts["{$where} faq {$i}"] = $qa['q'] . "\n" . $qa['a'];
                }
                foreach ($t['facts'] ?? [] as $i => $fact) {
                    $texts["{$where} fact {$i}"] = $fact['label'] . "\n" . $fact['value'];
                }
            };

            foreach (array_merge(glob(CatalogueSeed::dir() . '/own-*.php') ?: [], glob(CatalogueSeed::dir() . '/affiliate*.php') ?: []) as $path) {
                foreach (CatalogueSeed::load(basename($path)) as $p) {
                    $add(basename($path) . ' ' . $p['de']['slug'], $p['de']);
                }
            }
            foreach (CatalogueSeed::load('service-packages-answers.php')['de'] as $slug => $a) {
                $add("answers {$slug}", $a);
            }
            require_once (new ShopModule())->migrations()[0] . '/20260915000001_shop_seed_service_packages.php';
            foreach (\ShopSeedServicePackages::PACKAGES as $p) {
                $add("package {$p['de']['slug']}", $p['de']);
            }
            foreach (CatalogueSeed::load('categories.php') as $c) {
                $add("category {$c['slug']}", ['summary' => $c['intro_de'], 'faq' => $c['faq_de']]);
            }
            return $texts;
        }

        public function test_every_pair_replaces_an_ich_sentence_with_one_that_does_not_open_with_ich(): void
        {
            foreach (FirstPersonRewrite::pairs() as $old => $new) {
                self::assertStringStartsWith('Ich ', $old);
                self::assertDoesNotMatchRegularExpression(self::OPENS_WITH_ICH, $new, $new);
                // The FAQ columns are JSON, rewritten as text.
                self::assertStringNotContainsString('"', $new, $new);
                self::assertStringNotContainsString('\\', $new, $new);
            }
        }

        public function test_every_pair_matches_a_seeded_sentence(): void
        {
            $corpus = implode("\n", self::germanTexts());
            foreach (array_keys(FirstPersonRewrite::pairs()) as $old) {
                self::assertStringContainsString($old, $corpus, "Not seeded anywhere: {$old}");
            }
        }

        public function test_no_seeded_german_sentence_opens_with_ich_after_the_rewrite(): void
        {
            foreach (self::germanTexts() as $where => $text) {
                self::assertDoesNotMatchRegularExpression(self::OPENS_WITH_ICH, FirstPersonRewrite::rewrite($text), $where);
            }
        }

        public function test_rewritten_summaries_stay_within_the_answer_length(): void
        {
            foreach (self::germanTexts() as $where => $text) {
                if (str_ends_with($where, ' summary') && !str_starts_with($where, 'category ')) {
                    $length = mb_strlen(FirstPersonRewrite::rewrite($text));
                    self::assertLessThanOrEqual(400, $length, "{$where}: {$length} characters");
                }
            }
        }
    }
}
