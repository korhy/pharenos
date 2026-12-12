<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\AdminActionLog;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Helpers shared by the admin functional tests. Use after createClient() / bootKernel().
 */
trait AdminTestTrait
{
    private static function entityManager(): EntityManagerInterface
    {
        /** @var EntityManagerInterface $em */
        $em = static::getContainer()->get(EntityManagerInterface::class);

        return $em;
    }

    /**
     * @return list<AdminActionLog>
     */
    private static function adminLogs(): array
    {
        $em = self::entityManager();
        $em->clear();

        return $em->getRepository(AdminActionLog::class)->findBy([], ['id' => 'ASC']);
    }

    /**
     * @param class-string $class
     *
     * @phpstan-impure
     */
    private static function countRows(string $class): int
    {
        return self::entityManager()->getRepository($class)->count([]);
    }

    /**
     * @param class-string $class
     */
    private static function reload(string $class, ?int $id): object
    {
        $em = self::entityManager();
        $em->clear();
        $object = $em->find($class, $id);
        self::assertNotNull($object);

        return $object;
    }

    /**
     * Opens the form page (to get a valid CSRF token), then posts the data to $postUrl.
     *
     * @param array<string, mixed> $data
     */
    private static function submitForm(KernelBrowser $client, string $formName, string $postUrl, array $data, ?string $token = null, ?string $formUrl = null): Crawler
    {
        $crawler = $client->request('GET', $formUrl ?? $postUrl);
        self::assertTrue($client->getResponse()->isSuccessful(), 'The form page must open before it can be submitted.');
        $csrf = $token ?? $crawler->filter(\sprintf('input[name="%s[_token]"]', $formName))->attr('value');

        return $client->request('POST', $postUrl, [$formName => $data + ['_token' => $csrf]]);
    }

    /**
     * @return list<string>
     */
    private static function rowTexts(Crawler $crawler): array
    {
        return $crawler->filter('tbody tr')->each(
            static fn (Crawler $row): string => trim((string) preg_replace('/[\s\x{00A0}\x{202F}]+/u', ' ', $row->text())),
        );
    }
}
