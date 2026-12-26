<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Guards against secrets and unsafe defaults in committed configuration files.
 */
final class CommittedConfigurationTest extends TestCase
{
    private const string ROOT = __DIR__ . '/../..';

    public function testDefaultEnvFileHasNoApplicationSecret(): void
    {
        self::assertMatchesRegularExpression('/^APP_SECRET=$/m', $this->read('.env'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function committedEnvFiles(): iterable
    {
        yield '.env' => ['.env'];
        yield '.env.dev' => ['.env.dev'];
    }

    #[DataProvider('committedEnvFiles')]
    public function testCommittedEnvFilesDoNotContainSecretLikeValues(string $file): void
    {
        $contents = $this->read($file);

        self::assertDoesNotMatchRegularExpression('/^APP_SECRET=\S+/m', $contents);
        self::assertDoesNotMatchRegularExpression('/SG\.[A-Za-z0-9_-]{10,}/', $contents, 'Looks like a SendGrid API key.');
    }

    public function testDefaultDatabaseIsPostgreSql17(): void
    {
        self::assertMatchesRegularExpression(
            '/^DATABASE_URL="postgresql:\/\/[^"]*serverVersion=17[&"]/m',
            $this->read('.env'),
        );
    }

    public function testDevelopmentDatabasePortIsBoundToLoopback(): void
    {
        self::assertStringContainsString('"127.0.0.1:${SENTBOOK_DEV_DB_PORT:-5432}:5432"', $this->read('compose.yaml'));
    }

    public function testDefaultHttpClientServiceIsDisabled(): void
    {
        $config = Yaml::parse($this->read('config/packages/framework.yaml'));

        self::assertIsArray($config);
        self::assertIsArray($config['framework'] ?? null);
        self::assertFalse(
            $config['framework']['http_client'] ?? null,
            'Outbound HTTP clients must come only from the factory of spec 3.4.',
        );
    }

    public function testCurlExtensionIsRequired(): void
    {
        $composer = json_decode($this->read('composer.json'), true, 512, \JSON_THROW_ON_ERROR);

        self::assertIsArray($composer);
        self::assertIsArray($composer['require'] ?? null);
        self::assertArrayHasKey('ext-curl', $composer['require']);
    }

    private function read(string $file): string
    {
        $contents = file_get_contents(self::ROOT . '/' . $file);
        self::assertIsString($contents, "Cannot read {$file}.");

        return $contents;
    }
}
