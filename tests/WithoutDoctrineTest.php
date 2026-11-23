<?php

namespace Tests\Base\Forge;

use Base\Admin\AdminBundle;
use Base\Database\Repository\Repositories;
use Base\Forge\Entity\Software;
use Base\Forge\Enum\SoftwareKind;
use Base\Forge\Feature;
use Base\Forge\ForgeBundle;
use Base\Testing\PackageKernel;
use Base\Testing\WithoutPackages;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Tests\Base\Forge\Fixtures\WithoutOptionalPackages;

/**
 * CoreKernelTest's twin on omnibridge/eloquent: the forge on its core alone where neither Doctrine nor the optional
 * packages are installed (Base\Testing\WithoutPackages), on Base\Testing\PackageKernel. The entities of the features
 * that are off are left out (base.entity_folders' exclude, prepended by ForgeExtension), those standing on a missing package never loaded,
 * omnibridge:schema:create makes the core's tables, a game is written and read back through the repositories, and
 * its page is served.
 */
final class WithoutDoctrineTest extends TestCase
{
    /**
     * @runInSeparateProcess
     *
     * @preserveGlobalState disabled
     */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testTheCoreRunsWithoutDoctrine(): void
    {
        if (!class_exists(PackageKernel::class) || !class_exists('Omnibridge\\Eloquent\\Omnibase\\EloquentPersistence') || !\extension_loaded('pdo_sqlite')) {
            self::markTestSkipped('Needs omnisense/omnibase 7.2, omnibridge/eloquent and pdo_sqlite.');
        }
        WithoutPackages::install([...WithoutPackages::DOCTRINE, ...array_values(array_diff(WithoutOptionalPackages::NAMESPACES, ['App\\']))]);
        self::assertFalse(class_exists(\Doctrine\ORM\EntityManager::class));
        self::assertSame([], Feature::enabled(), 'no optional package can load here');

        $storage = sys_get_temp_dir().'/forge-without-doctrine-storage';
        $kernel = new PackageKernel([AdminBundle::class, ForgeBundle::class], [
            'forge' => ['storage_dir' => $storage, 'accel_prefix' => '', 'publish_token' => 'core-token'],
            'twig' => ['default_path' => __DIR__.'/Fixtures/core/templates'], // CoreKernel's layout
        ], static function (RoutingConfigurator $routes): void {
            $routes->import('.', 'forge');
        }, name: 'forge-without-doctrine');
        $kernel->clean();
        $kernel->createSchema();
        $container = $kernel->getContainer();
        self::assertSame('eloquent', $container->getParameter('base.persistence'));

        $pdo = $container->get('omnibridge.eloquent.connection')->getPdo();
        $tables = $pdo->query("SELECT name FROM sqlite_master WHERE type = 'table'")->fetchAll(\PDO::FETCH_COLUMN);
        foreach (['forge_release', 'forge_license', 'forge_license_seat'] as $table) {
            self::assertContains($table, $tables, $table.' is a core table');
        }
        foreach (['forge_quote', 'forge_time_entry', 'forge_hub_token'] as $table) {
            self::assertNotContains($table, $tables, $table.' belongs to a feature that is off');
        }
        // A licence offer is a marketplace product: loaded, it would stop the description.
        foreach (['Product\\LicenseOffer', 'Product\\HourPack'] as $entity) {
            self::assertFalse(class_exists('Base\\Forge\\Entity\\'.$entity, false), $entity.' was never loaded');
        }

        $unitOfWork = $container->get(\Base\Contract\UnitOfWork::class);
        $game = new Software(null, 'Demo Game', 'demo-game');
        $game->setKind(SoftwareKind::GAME);
        $game->publish();
        $unitOfWork->persist($game);
        $unitOfWork->flush();
        $unitOfWork->clear();
        $read = $container->get(Repositories::class)->of(Software::class)->findOneBy(['slug' => 'demo-game']);
        self::assertInstanceOf(Software::class, $read);
        self::assertSame('Demo Game', $read->getName());

        ob_start();
        try {
            $page = $kernel->handle(Request::create('/telechargements/demo-game'));
        } finally {
            ob_end_clean();
        }
        self::assertSame(200, $page->getStatusCode(), substr((string) $page->getContent(), 0, 2000));
        self::assertStringContainsString('Demo Game', (string) $page->getContent());

        self::assertSame([], array_values(array_filter(get_declared_classes(), static fn (string $class): bool => str_starts_with($class, 'Doctrine\\ORM\\') || str_starts_with($class, 'Symfony\\Bridge\\Doctrine\\'))));
        $kernel->shutdown();
        $kernel->clean();
        (new \Symfony\Component\Filesystem\Filesystem())->remove($storage);
    }

    /**
     * The hours follow the time entries on omnibridge/eloquent (TimeEntryLedgerSubscriber, a neutral OnFlush
     * listener): logged, the client is debited in the same flush; changed, the line follows; made non-billable, the
     * line goes.
     *
     * @runInSeparateProcess
     *
     * @preserveGlobalState disabled
     */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testTheHoursFollowTheTimeEntriesWithoutDoctrine(): void
    {
        if (!class_exists(PackageKernel::class) || !class_exists('Omnibridge\\Eloquent\\Omnibase\\EloquentPersistence') || !\extension_loaded('pdo_sqlite')
            || !class_exists(\Base\Marketplace\MarketplaceBundle::class) || !class_exists(\Omnistate\Bridge\Symfony\OmnistateBundle::class)) {
            self::markTestSkipped('Needs omnisense/omnibase 7.2, omnibridge/eloquent, pdo_sqlite and omnipack/marketplace.');
        }
        ini_set('memory_limit', '1G'); // the marketplace's container, warmed in this process
        WithoutPackages::install([...WithoutPackages::DOCTRINE, 'Git\\', 'Omnihub\\', 'Omnitrade\\', 'Omnibus\\']);
        self::assertSame([Feature::MARKETPLACE], Feature::enabled());

        $storage = sys_get_temp_dir().'/forge-marketplace-without-doctrine-storage';
        $kernel = new PackageKernel([AdminBundle::class, \Omnistate\Bridge\Symfony\OmnistateBundle::class, \Base\Marketplace\MarketplaceBundle::class, ForgeBundle::class, Fixtures\SellerTargetBundle::class], [
            'framework' => ['http_client' => true],
            'forge' => ['storage_dir' => $storage, 'accel_prefix' => '', 'publish_token' => 'core-token'],
        ], name: 'forge-marketplace-without-doctrine');
        $kernel->clean();
        ob_start(); // omnibase's cache warmers say what they warm
        try {
            $kernel->createSchema();
        } finally {
            ob_end_clean();
        }
        $container = $kernel->getContainer();
        $unitOfWork = $container->get(\Base\Contract\UnitOfWork::class);
        $credits = $container->get(Repositories::class)->of(\Base\Forge\Entity\HourCredit::class);

        $client = (new \Base\Entity\User())->setEmail('client@example.org');
        $client->setIsVerified(true);
        $client->setPlainPassword('a password');
        $entry = new \Base\Forge\Entity\TimeEntry(90, 'Fix checkout');
        $project = new \Base\Forge\Entity\Project($client, 'Shop', 'shop');
        $project->addTimeEntry($entry);
        $unitOfWork->persist($client);
        $unitOfWork->persist($project);
        $unitOfWork->flush();
        self::assertSame([-90], array_map(static fn ($credit) => $credit->getMinutes(), $credits->findBy(['timeEntry' => $entry])), 'debited in the same flush');

        $entry->setMinutes(45);
        $unitOfWork->flush();
        self::assertSame([-45], array_map(static fn ($credit) => $credit->getMinutes(), $credits->findBy(['timeEntry' => $entry])), 'the line follows the entry');

        $entry->setBillable(false);
        $unitOfWork->flush();
        self::assertSame([], $credits->findBy(['timeEntry' => $entry]), 'non-billable: the line goes');

        $kernel->shutdown();
        $kernel->clean();
        (new \Symfony\Component\Filesystem\Filesystem())->remove($storage);
    }
}
