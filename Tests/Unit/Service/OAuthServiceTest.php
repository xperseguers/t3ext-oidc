<?php

declare(strict_types=1);

namespace Causal\Oidc\Tests\Unit\Service;

use Causal\Oidc\Service\OAuthService;
use Causal\Oidc\Tests\Unit\AbstractUnitTestBase;
use DateTimeImmutable;
use League\OAuth2\Client\Grant\RefreshToken;
use League\OAuth2\Client\Provider\AbstractProvider;
use League\OAuth2\Client\Provider\Exception\IdentityProviderException;
use League\OAuth2\Client\Token\AccessToken;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Http\Message\RequestInterface;
use ReflectionProperty;

#[CoversClass(OAuthService::class)]
final class OAuthServiceTest extends AbstractUnitTestBase
{
    protected bool $resetSingletonInstances = true;

    protected OAuthService $subject;

    protected function setUp(): void
    {
        parent::setUp();
        $this->subject = $this->createOAuthService();
    }

    #[Test]
    public function getFreshAccessTokenReturnsExistingAccessTokenIfNotExpired(): void
    {
        $accessToken = $this->createAccessTokenWithExpire(new DateTimeImmutable()->modify('+30 seconds'));

        $result = $this->subject->getFreshAccessToken((string)json_encode($accessToken));

        self::assertSame(
            json_encode($accessToken),
            json_encode($result)
        );
    }

    #[Test]
    public function getFreshAccessTokenReturnsFreshAccessTokenIfExpired(): void
    {
        $accessToken = $this->createAccessTokenWithExpire(new DateTimeImmutable()->modify('-30 seconds'));
        $newAccessToken = $this->createAccessTokenWithExpire(new DateTimeImmutable()->modify('+1 minutes'));

        $provider = $this->createMock(AbstractProvider::class);
        $provider->expects(self::once())
            ->method('getAccessToken')
            ->with(
                self::isInstanceOf(RefreshToken::class),
                [
                    'refresh_token' => 'refresh_token_value',
                ]
            )
            ->willReturn($newAccessToken);

        $this->setProperty($this->subject, 'provider', $provider);

        $result = $this->subject->getFreshAccessToken((string)json_encode($accessToken));

        self::assertSame(
            $newAccessToken,
            $result,
        );
    }

    #[Test]
    public function getFreshAccessTokenReturnsNullIfAccessTokenIsInvalid(): void
    {
        $result = $this->subject->getFreshAccessToken('');

        self::assertNull($result);
    }

    #[Test]
    public function getFreshAccessTokenReturnsNullIfRefreshThrowsIdentityProviderException(): void
    {
        $accessToken = $this->createAccessTokenWithExpire(new DateTimeImmutable()->modify('-30 seconds'));

        $provider = self::createStub(AbstractProvider::class);
        $provider->method('getAccessToken')->willThrowException(new IdentityProviderException('message', 10, 'response'));

        $this->setProperty($this->subject, 'provider', $provider);

        $result = $this->subject->getFreshAccessToken((string)json_encode($accessToken));

        self::assertNull($result);
    }

    #[Test]
    #[DataProvider('revokeTokenIdentifiesTheClientDataProvider')]
    public function revokeTokenIdentifiesTheClient(string $clientSecret, array $headers, string $body): void
    {
        $settings = $this->setupOidcConfiguration();
        $settings->clientSecret = $clientSecret;
        $subject = new OAuthService(self::createStub(EventDispatcherInterface::class), $settings);

        $provider = $this->createMock(AbstractProvider::class);
        $provider->expects(self::once())
            ->method('getRequest')
            ->with(
                AbstractProvider::METHOD_POST,
                $settings->endpointRevoke,
                self::equalTo(['headers' => $headers, 'body' => $body])
            )
            ->willReturn(self::createStub(RequestInterface::class));
        $this->setProperty($subject, 'provider', $provider);

        self::assertTrue($subject->revokeToken($this->createAccessTokenWithExpire(new DateTimeImmutable())));
    }

    public static function revokeTokenIdentifiesTheClientDataProvider(): array
    {
        $contentType = ['Content-Type' => 'application/x-www-form-urlencoded'];

        return [
            'confidential client' => [
                'clientSecret' => 'secret',
                'headers' => $contentType + ['Authorization' => 'Basic ' . base64_encode('t3ext-oidc:secret')],
                'body' => 'token=access_token_value',
            ],
            'public client' => [
                'clientSecret' => '',
                'headers' => $contentType,
                'body' => 'token=access_token_value&client_id=t3ext-oidc',
            ],
        ];
    }

    private function createAccessTokenWithExpire(DateTimeImmutable $expires): AccessToken
    {
        return new AccessToken([
            'access_token' => 'access_token_value',
            'refresh_token' => 'refresh_token_value',
            'expires' => (int)$expires->format('U'),
        ]);
    }

    private function setProperty(object $subject, string $property, mixed $value): void
    {
        $reflection = new ReflectionProperty($subject, $property);
        $reflection->setValue($subject, $value);
    }
}
