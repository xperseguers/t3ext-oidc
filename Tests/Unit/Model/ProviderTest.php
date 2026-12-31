<?php

declare(strict_types=1);

namespace Causal\Oidc\Tests\Unit\Model;

use Causal\Oidc\Exception\ProviderConfigurationException;
use Causal\Oidc\Factory\GenericOAuthProviderFactory;
use Causal\Oidc\Factory\OAuthProviderFactoryInterface;
use Causal\Oidc\Model\Provider;
use Causal\Oidc\OidcConfiguration;
use League\OAuth2\Client\Provider\AbstractProvider;
use League\OAuth2\Client\Provider\GenericProvider;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class ProviderTest extends UnitTestCase
{
    private const array CONFIGURATION = [
        'enableFrontendAuthentication' => 1,
        'clientKey' => 'my-client',
        'clientSecret' => '',
        'endpointAuthorize' => 'https://idp.example.com/authorize',
        'endpointToken' => 'https://idp.example.com/token',
        'mapping' => ['fe_users' => ['name' => '<name>']],
    ];

    #[Test]
    #[DataProvider('clientSecretIsOptionalDataProvider')]
    public function clientSecretIsOptional(array $configuration): void
    {
        $provider = new Provider('test', array_merge(self::CONFIGURATION, $configuration));

        self::assertSame('', $provider->getClientSecret());
    }

    public static function clientSecretIsOptionalDataProvider(): array
    {
        $factory = new class implements OAuthProviderFactoryInterface {
            public function create(OidcConfiguration $settings): AbstractProvider
            {
                return new GenericProvider();
            }
        };

        return [
            'public client with PKCE' => [['enableCodeVerifier' => 1]],
            'custom provider factory' => [['oauthProviderFactory' => $factory::class]],
        ];
    }

    #[Test]
    #[DataProvider('missingSettingIsNamedDataProvider')]
    public function missingSettingIsNamed(array $configuration, string $setting): void
    {
        $this->expectException(ProviderConfigurationException::class);
        $this->expectExceptionMessage('is missing `' . $setting . '`');

        new Provider('test', array_merge(self::CONFIGURATION, $configuration));
    }

    public static function missingSettingIsNamedDataProvider(): array
    {
        return [
            'secret without PKCE' => [[], 'clientSecret'],
            'secret with the default factory' => [['oauthProviderFactory' => '\\' . GenericOAuthProviderFactory::class], 'clientSecret'],
            'client key of a public client' => [['enableCodeVerifier' => 1, 'clientKey' => ''], 'clientKey'],
            'token endpoint of a public client' => [['enableCodeVerifier' => 1, 'endpointToken' => ''], 'endpointToken'],
        ];
    }
}
