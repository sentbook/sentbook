<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class KernelBootTest extends KernelTestCase
{
    public function testKernelBootsInTestEnvironment(): void
    {
        $kernel = self::bootKernel();

        self::assertSame('test', $kernel->getEnvironment());
    }

    public function testDatabasePlatformIsPostgreSql(): void
    {
        self::bootKernel();

        $connection = self::getContainer()->get(Connection::class);

        // Resolved from serverVersion in DATABASE_URL; no connection is opened.
        self::assertInstanceOf(PostgreSQLPlatform::class, $connection->getDatabasePlatform());
    }
}
