<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class HttpSmokeTest extends WebTestCase
{
    public function testUnknownRouteReturnsNotFound(): void
    {
        $client = self::createClient();
        $client->catchExceptions(true);

        $client->request('GET', '/this-route-does-not-exist');

        self::assertResponseStatusCodeSame(404);
    }
}
