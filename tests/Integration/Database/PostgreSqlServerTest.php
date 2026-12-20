<?php

declare(strict_types=1);

namespace App\Tests\Integration\Database;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception as DbalException;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Requires a running PostgreSQL server. Skipped when none is available, unless
 * SENTBOOK_TEST_REQUIRE_DB=1 is set (as in CI), in which case it fails instead.
 */
#[Group('database')]
final class PostgreSqlServerTest extends KernelTestCase
{
    public function testServerIsPostgreSql17(): void
    {
        $versionNumber = $this->connection()->fetchOne('SHOW server_version_num');
        self::assertIsNumeric($versionNumber);

        // PostgreSQL 17 is the only supported server (D3); a new major version requires an ADR.
        self::assertSame(17, intdiv((int) $versionNumber, 10000));
    }

    public function testConnectionUsesUtf8(): void
    {
        self::assertSame('UTF8', $this->connection()->fetchOne('SHOW client_encoding'));
    }

    private function connection(): Connection
    {
        $required = '1' === getenv('SENTBOOK_TEST_REQUIRE_DB');

        if (!\extension_loaded('pdo_pgsql')) {
            $required
                ? self::fail('The pdo_pgsql extension is required.')
                : self::markTestSkipped('The pdo_pgsql extension is not loaded.');
        }

        self::bootKernel();
        $connection = self::getContainer()->get(Connection::class);

        try {
            $connection->executeQuery('SELECT 1');
        } catch (DbalException $exception) {
            $required
                ? self::fail('Database is not reachable: ' . $exception::class)
                : self::markTestSkipped('Database is not reachable.');
        }

        return $connection;
    }
}
