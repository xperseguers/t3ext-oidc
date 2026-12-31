<?php

declare(strict_types=1);

namespace Causal\Oidc\Tests\Unit\Middleware;

use Causal\Oidc\Middleware\OauthCallback;
use Causal\Oidc\OidcConfiguration;
use Causal\Oidc\Service\AuthenticationContextService;
use Causal\Oidc\Service\OpenIdConnectService;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\NullLogger;
use TYPO3\CMS\Core\Configuration\Loader\YamlFileLoader;
use TYPO3\CMS\Core\Http\Response;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

class OauthCallbackTest extends UnitTestCase
{
    #[Test]
    public function requestIsPassedThroughWithoutConfigurationFile(): void
    {
        // there is no oidc.yaml in the test instance
        GeneralUtility::addInstance(YamlFileLoader::class, new YamlFileLoader(new NullLogger()));
        $middleware = new OauthCallback(
            self::createStub(OpenIdConnectService::class),
            self::createStub(AuthenticationContextService::class),
            new OidcConfiguration()
        );
        $response = new Response();
        $handler = self::createStub(RequestHandlerInterface::class);
        $handler->method('handle')->willReturn($response);

        self::assertSame(
            $response,
            $middleware->process(new ServerRequest('https://example.com/?code=1&state=2'), $handler)
        );
    }
}
