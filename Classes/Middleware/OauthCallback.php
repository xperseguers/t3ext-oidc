<?php

declare(strict_types=1);

namespace Causal\Oidc\Middleware;

use Causal\Oidc\OidcConfiguration;
use Causal\Oidc\Service\AuthenticationContextService;
use Causal\Oidc\Service\OpenIdConnectService;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\LoggerAwareInterface;
use Psr\Log\LoggerAwareTrait;
use TYPO3\CMS\Core\Http\RedirectResponse;
use TYPO3\CMS\Core\Http\Response;
use TYPO3\CMS\Core\Utility\GeneralUtility;

class OauthCallback implements MiddlewareInterface, LoggerAwareInterface
{
    use LoggerAwareTrait;

    public function __construct(
        protected OpenIdConnectService $openIdConnectService,
        protected AuthenticationContextService $authenticationContextService,
        protected OidcConfiguration $settings
    ) {}

    /**
     * see https://github.com/thephpleague/oauth2-client
     */
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        if ($this->settings->getProviders() === []) {
            // the extension is not configured (yet)
            return $handler->handle($request);
        }

        $callBackUrl = $this->settings->determineRedirectUri($request);
        if ($request->getMethod() !== 'GET' || (string)$request->getUri()->withQuery('') !== $callBackUrl) {
            return $handler->handle($request);
        }

        $queryParams = $request->getQueryParams();

        $code = $queryParams['code'] ?? '';
        $state = $queryParams['state'] ?? '';
        $error = $queryParams['error'] ?? '';

        if (!$state && !$code && !$error) {
            return $handler->handle($request);
        }

        if (!$state) {
            $this->logger->debug('Missing state');
            return new Response()->withStatus(400, 'Missing state');
        }

        // A code was supplied, we start the OIDC handling
        $authContext = $this->authenticationContextService->resolveAuthenticationContext($request);
        if (!$authContext) {
            $this->logger->debug('Missing OIDC authentication context', ['request' => $request]);
            return new Response()->withStatus(400, 'Missing OIDC authentication context');
        }
        $this->logger->debug('Authentication context is available', ['data' => $authContext]);

        if ($error) {
            switch ($error) {
                case 'temporarily_unavailable':
                case 'access_denied':
                    $this->logger->debug('Redirecting to login URL due to denied login', ['url' => $authContext->loginUrl]);
                    return new RedirectResponse(GeneralUtility::locationHeaderUrl($authContext->loginUrl, $request), 303);
                default:
                    $this->logger->alert('Failed authentication at IdP', [
                        'error' => $error,
                        'error_description' => $queryParams['error_description'] ?? '',
                        'error_uri' => $queryParams['error_uri'] ?? '',
                    ]);
                    return new Response()->withStatus(400, 'Communication error with IdP');
            }
        }

        $this->logger->debug('Initiating the silent authentication');

        if ($state !== $authContext->state) {
            if (!$this->settings->disableCSRFProtection) {
                $this->logger->error('Invalid returning state detected', [
                    'expected' => $authContext->state,
                    'actual' => $state,
                ]);
                return new Response()->withStatus(400, 'Invalid state');
            }
            $this->logger->info('State mismatch. Bypassing CSRF attack mitigation protection according to the extension configuration', [
                'expected' => $authContext->state,
                'actual' => $state,
            ]);
        }

        $loginUrl = $this->openIdConnectService->getFinalLoginUrl($authContext, $code);

        $this->logger->info('Redirecting to login URL', ['url' => (string)$loginUrl]);

        $response = new RedirectResponse(GeneralUtility::locationHeaderUrl((string)$loginUrl, $request), 303);

        // if this authentication uses code-verifier do not remove the cookie
        // it's needed in the next request within AuthenticationService
        if ($authContext->codeVerifier) {
            return $response;
        }

        $cookie = $this->authenticationContextService->getCookieDeletionForAuthenticationContext($authContext);

        return $response->withAddedHeader('Set-Cookie', (string)$cookie);
    }
}
