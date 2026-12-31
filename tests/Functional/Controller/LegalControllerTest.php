<?php

declare(strict_types=1);

namespace App\Tests\Functional\Controller;

use App\Factory\UserFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;

/**
 * Legal pages, footer and demonstration banner (spec 005).
 */
final class LegalControllerTest extends WebTestCase
{
    use Factories;

    private const array LEGAL_URLS = ['/legal-notice', '/terms', '/privacy', '/accessibility', '/sitemap'];

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function legalPageProvider(): iterable
    {
        yield 'legal notice' => ['/legal-notice', 'Mentions légales'];
        yield 'terms' => ['/terms', 'Conditions d’utilisation'];
        yield 'privacy' => ['/privacy', 'Politique de confidentialité'];
        yield 'accessibility' => ['/accessibility', 'Accessibilité'];
        yield 'sitemap' => ['/sitemap', 'Plan du site'];
    }

    #[DataProvider('legalPageProvider')]
    #[TestDox('F1: $url is public and complete')]
    public function testALegalPageIsPublic(string $url, string $title): void
    {
        $crawler = $this->client->request('GET', $url);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('h1', $title);
        self::assertStringNotContainsString('compléter', $crawler->filter('main')->text());
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function anyPageProvider(): iterable
    {
        yield 'home' => ['/', false];
        yield 'login' => ['/login', false];
        yield 'administration' => ['/admin/categories', true];
    }

    #[DataProvider('anyPageProvider')]
    #[TestDox('F2: $url has the footer and the demonstration banner')]
    public function testEveryPageHasTheFooterAndTheBanner(string $url, bool $asAdmin): void
    {
        if ($asAdmin) {
            $this->client->loginUser(UserFactory::new()->admin()->create());
        }

        $crawler = $this->client->request('GET', $url);

        self::assertResponseIsSuccessful();
        self::assertSame(self::LEGAL_URLS, $crawler->filter('footer a')->extract(['href']));
        self::assertSelectorTextContains('[data-demo-banner]', 'démonstration');
        self::assertSelectorExists('[data-demo-banner] a[href="/legal-notice"]');
    }

    #[TestDox('F3: the legal notice names the publisher, the host and a contact address')]
    public function testTheLegalNoticeIdentifiesThePublisherAndTheHost(): void
    {
        $this->client->request('GET', '/legal-notice');

        self::assertSelectorTextContains('main', 'Clément Boudinel');
        self::assertSelectorTextContains('main', 'OVH SAS');
        self::assertSelectorExists('main a[href="mailto:contact@clementboudinel.fr"]');
    }

    #[TestDox('F4: a visitor sees the public pages only')]
    public function testTheSitemapOfAVisitor(): void
    {
        $links = $this->sitemapLinks();

        self::assertContains('/register', $links);
        self::assertContains('/login', $links);
        self::assertNotContains('/requests', $links);
        self::assertNotContains('/collector/profile', $links);
    }

    #[TestDox('F5: an account sees its pages, never the administration')]
    public function testTheSitemapOfAnAccount(): void
    {
        $this->client->loginUser(UserFactory::new()->admin()->create());

        $links = $this->sitemapLinks();

        self::assertContains('/requests', $links);
        self::assertContains('/requests/new', $links);
        self::assertContains('/collector/profile', $links);
        self::assertNotContains('/login', $links);
        self::assertNotContains('/register', $links);
        self::assertNotContains('/admin', $links);
    }

    #[TestDox('F6: every link of the sitemap works for the person who sees it')]
    public function testTheSitemapLinksWork(): void
    {
        foreach ([null, UserFactory::createOne()] as $user) {
            if (null !== $user) {
                $this->client->loginUser($user);
            }
            foreach ($this->sitemapLinks() as $link) {
                $this->client->request('GET', $link);
                self::assertLessThan(400, $this->client->getResponse()->getStatusCode(), $link);
                self::assertFalse($this->client->getResponse()->isRedirect('/login'), $link);
            }
        }
    }

    #[TestDox('F7: the sign-up form links to the terms and the privacy policy in a new tab')]
    public function testTheSignUpLinksToTheTexts(): void
    {
        $this->client->request('GET', '/register');

        self::assertSelectorExists('form a[href="/terms"][target="_blank"]');
        self::assertSelectorExists('form a[href="/privacy"][target="_blank"]');
    }

    /**
     * @return list<string>
     */
    private function sitemapLinks(): array
    {
        return array_values($this->client->request('GET', '/sitemap')->filter('main a')->extract(['href']));
    }
}
