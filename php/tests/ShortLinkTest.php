<?php
declare(strict_types=1);

namespace Tds\Ext\Shop\Tests;

use PDO;
use PHPUnit\Framework\TestCase;
use Tds\Ext\Shop\Domain\ShortLinkRepository;

/** Which links are accepted, and what a click does. */
final class ShortLinkTest extends TestCase
{
    public function testAcceptsAPartnerLink(): void
    {
        self::assertNull(ShortLinkRepository::problem('hosting-2', 'Hosting', 'https://partner.example/?tag=9&x=1'));
    }

    /** Digits alone are an offer's id in `/go/{id}`. */
    public function testRefusesSlugsThatAreNotReadableOrCollideWithOffers(): void
    {
        foreach (['', 'a', '12', '-a', 'a-', 'A-b', 'ä-b', 'a b', str_repeat('a', 65)] as $slug) {
            self::assertStringContainsString('Kürzel', (string) ShortLinkRepository::problem($slug, 'L', 'https://partner.example'), $slug);
        }
    }

    public function testRefusesTargetsThatAreNoWebAddress(): void
    {
        foreach (['', '/pfad', 'javascript:alert(1)', 'ftp://partner.example', 'https://', 'https://intern', 'https://bank.example@boese.example', "https://partner.example/\nx", 'https://partner.example/a b'] as $url) {
            self::assertStringContainsString('Ziel', (string) ShortLinkRepository::problem('ab', 'L', $url), $url);
        }
    }

    /** The programme requires that readers can tell a link leads to Amazon. */
    public function testRefusesAmazon(): void
    {
        foreach (['https://www.amazon.de/dp/B0', 'https://amazon.co.uk/x', 'https://amzn.to/x', 'https://amzn.eu/d/x', 'https://a.co/d/x'] as $url) {
            self::assertStringContainsString('Amazon', (string) ShortLinkRepository::problem('ab', 'L', $url), $url);
        }
        foreach (['https://amazonas-reisen.example/', 'https://partner.example/amazon.de'] as $url) {
            self::assertNull(ShortLinkRepository::problem('ab', 'L', $url), $url);
        }
    }

    /** Set TDS_TEST_DB_DSN (+ _USER/_PASS) to an empty database to run; skipped otherwise. */
    public function testAClickIsCountedAndAnInactiveLinkLeadsNowhere(): void
    {
        $dsn = getenv('TDS_TEST_DB_DSN') ?: '';
        if ($dsn === '') {
            self::markTestSkipped('Set TDS_TEST_DB_DSN to run the short link test.');
        }
        $pdo = new PDO($dsn, getenv('TDS_TEST_DB_USER') ?: null, getenv('TDS_TEST_DB_PASS') ?: null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec('CREATE TEMPORARY TABLE shop_short_link (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, slug VARCHAR(64) UNIQUE, label VARCHAR(200), target_url VARCHAR(2000), active TINYINT(1) DEFAULT 1)');
        $pdo->exec('CREATE TEMPORARY TABLE shop_short_link_click (link_id INT UNSIGNED, day DATE, clicks INT UNSIGNED DEFAULT 0, PRIMARY KEY (link_id, day))');
        $links = new ShortLinkRepository($pdo);
        $links->create('hosting', 'Hosting', 'https://partner.example');

        self::assertSame('https://partner.example', $links->follow('hosting'));
        $links->follow('hosting');
        $row = $links->all()[0];
        self::assertSame(2, (int) $row['clicks']);

        $links->update((int) $row['id'], 'Hosting', 'https://neu.example', false);
        self::assertNull($links->follow('hosting'));
        self::assertNull($links->follow('unbekannt'));
        self::assertSame(2, (int) $links->all()[0]['clicks']);
    }
}
