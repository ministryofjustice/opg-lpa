<?php

declare(strict_types=1);

namespace AppTest\Service\OneLogin;

use App\Service\ApiClient\Client as ApiClient;
use App\Service\OneLogin\OneLoginService;
use MakeShared\OneLogin\UserType;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class OneLoginServiceTest extends TestCase
{
    private ApiClient $apiClient;
    private OneLoginService $service;

    protected function setUp(): void
    {
        $this->apiClient = $this->createStub(ApiClient::class);
        $this->service   = new OneLoginService($this->apiClient);
    }

    private function mockApiClient(): MockObject&ApiClient
    {
        $mock = $this->createMock(ApiClient::class);
        $this->apiClient = $mock;
        $this->service = new OneLoginService($mock);

        return $mock;
    }

    // ─── start() ──────────────────────────────────────────────────────────

    public function testBackChannelLogoutPostsTokenAnonymouslyAndReturnsAccepted(): void
    {
        $this->mockApiClient()
            ->expects($this->once())
            ->method('httpPost')
            ->with(
                '/v2/auth/onelogin/backchannel-logout',
                ['logoutToken' => 'a.logout.token'],
                [],
                true,
            )
            ->willReturn(['accepted' => true, 'sub' => 'urn:fdc:gov.uk:2022:abc', 'signedOutAt' => 1791283600]);

        $this->assertSame(
            ['sub' => 'urn:fdc:gov.uk:2022:abc', 'signedOutAt' => 1791283600],
            $this->service->backChannelLogout('a.logout.token'),
        );
    }

    public function testBackChannelLogoutReturnsNullWhenTokenRejected(): void
    {
        $this->apiClient->method('httpPost')
            ->willReturn(['accepted' => false, 'reason' => 'invalid_signature']);

        $this->assertNull($this->service->backChannelLogout('forged'));
    }

    public function testBackChannelLogoutThrowsWhenTheApiResponseIsNotAnArray(): void
    {
        $this->apiClient->method('httpPost')->willReturn(null);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Invalid response from API');

        $this->service->backChannelLogout('a.logout.token');
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function incompleteAcceptedLogoutProvider(): array
    {
        return [
            'no sub'           => [['accepted' => true, 'signedOutAt' => 1791283600]],
            'no sign-out time' => [['accepted' => true, 'sub' => 'urn:fdc:gov.uk:2022:abc']],
        ];
    }

    #[DataProvider('incompleteAcceptedLogoutProvider')]
    public function testBackChannelLogoutThrowsWhenAnAcceptedLogoutIsIncomplete(array $response): void
    {
        $this->apiClient->method('httpPost')->willReturn($response);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('sub and signedOutAt');

        $this->service->backChannelLogout('a.logout.token');
    }

    // ─── jwks() ───────────────────────────────────────────────────────────

    public function testJwksFetchesOurPublicKeysAnonymously(): void
    {
        $keys = [['kty' => 'RSA', 'kid' => 'kid-1', 'use' => 'sig', 'alg' => 'RS256', 'n' => 'n', 'e' => 'AQAB']];

        $this->mockApiClient()
            ->expects($this->once())
            ->method('httpGet')
            ->with('/v2/auth/onelogin/jwks', [], true, true)
            ->willReturn(['keys' => $keys]);

        $this->assertSame(['keys' => $keys], $this->service->jwks());
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function invalidJwksResponseProvider(): array
    {
        return [
            'null'       => [null],
            'no keys'    => [[]],
            'empty keys' => [['keys' => []]],
            'keys text'  => [['keys' => 'nope']],
        ];
    }

    #[DataProvider('invalidJwksResponseProvider')]
    public function testJwksThrowsForAnInvalidResponse(mixed $response): void
    {
        $this->apiClient->method('httpGet')->willReturn($response);

        $this->expectException(RuntimeException::class);

        $this->service->jwks();
    }

    public function testStartForwardsCorrectPathQueryAndAnonymousFlag(): void
    {
        $redirectUri    = 'https://localhost:7002/auth/redirect';
        $expectedResult = [
            'state'        => 'abc123',
            'nonce'        => 'def456',
            'codeVerifier' => 'ghi789',
            'url'          => 'https://auth.example.com/authorize?x=y',
        ];

        $this->mockApiClient()
            ->expects($this->once())
            ->method('httpGet')
            ->with(
                '/v2/auth/onelogin/start',
                ['redirect_url' => $redirectUri],
                anonymous: true,
            )
            ->willReturn($expectedResult);

        $result = $this->service->start($redirectUri);

        $this->assertSame($expectedResult['state'], $result['state']);
        $this->assertSame($expectedResult['nonce'], $result['nonce']);
        $this->assertSame($expectedResult['codeVerifier'], $result['codeVerifier']);
        $this->assertSame($expectedResult['url'], $result['url']);
    }

    public function testStartThrowsWhenCodeVerifierIsMissing(): void
    {
        $this->apiClient->method('httpGet')->willReturn(['state' => 'x', 'nonce' => 'y', 'url' => 'https://x']);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('codeVerifier');

        $this->service->start('https://localhost:7002/auth/redirect');
    }

    public function testStartThrowsWhenStateIsMissing(): void
    {
        $this->apiClient->method('httpGet')->willReturn(['nonce' => 'x', 'url' => 'https://x']);

        $this->expectException(RuntimeException::class);

        $this->service->start('https://localhost:7002/auth/redirect');
    }

    public function testStartSelectsMockEndpointPerCallbackWithoutChangingAuthorizationParameters(): void
    {
        $endpoints = [
            'https://localhost:7002/auth/redirect' => 'http://localhost:4549/authorize',
            'https://front-ssl/auth/redirect' => 'http://mock-onelogin:8080/authorize',
        ];
        $apiClient = $this->createMock(ApiClient::class);
        $this->service = new OneLoginService($apiClient, $endpoints);
        $apiClient->expects($this->exactly(2))->method('httpGet')->willReturnCallback(
            static function (string $path, array $query): array {
                return [
                    'state' => 'abc123',
                    'nonce' => 'def456',
                    'codeVerifier' => 'verifier789',
                    'url' => 'http://localhost:4549/authorize?state=abc123&nonce=def456&redirect_uri='
                        . rawurlencode($query['redirect_url']),
                ];
            },
        );

        foreach ($endpoints as $callback => $endpoint) {
            $result = $this->service->start($callback);
            $this->assertSame([
                'state' => 'abc123',
                'nonce' => 'def456',
                'codeVerifier' => 'verifier789',
                'url' => $endpoint . '?state=abc123&nonce=def456&redirect_uri=' . rawurlencode($callback),
            ], $result);
        }
    }

    public function testStartRejectsUnconfiguredCallbackWhenMockEndpointsAreEnabled(): void
    {
        $this->service = new OneLoginService($this->apiClient, [
            'https://localhost:7002/auth/redirect' => 'http://localhost:4549/authorize',
        ]);
        $this->apiClient->method('httpGet')->willReturn([
            'state' => 'abc123',
            'nonce' => 'def456',
            'codeVerifier' => 'verifier789',
            'url' => 'http://localhost:4549/authorize',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('No mock One Login authorization endpoint configured for callback URI');
        $this->service->start('https://unconfigured.example/auth/redirect');
    }

    public function testStartThrowsWhenNonceIsMissing(): void
    {
        $this->apiClient->method('httpGet')->willReturn(['state' => 'x', 'url' => 'https://x']);

        $this->expectException(RuntimeException::class);

        $this->service->start('https://localhost:7002/auth/redirect');
    }

    public function testStartThrowsWhenUrlIsMissing(): void
    {
        $this->apiClient->method('httpGet')->willReturn(['state' => 'x', 'nonce' => 'y']);

        $this->expectException(RuntimeException::class);

        $this->service->start('https://localhost:7002/auth/redirect');
    }

    public function testStartThrowsWhenStateIsBlank(): void
    {
        $this->apiClient->method('httpGet')->willReturn(['state' => '', 'nonce' => 'y', 'url' => 'https://x']);

        $this->expectException(RuntimeException::class);

        $this->service->start('https://localhost:7002/auth/redirect');
    }

    public function testStartThrowsWhenResponseIsNull(): void
    {
        $this->apiClient->method('httpGet')->willReturn(null);

        $this->expectException(RuntimeException::class);

        $this->service->start('https://localhost:7002/auth/redirect');
    }

    // ─── callback() ───────────────────────────────────────────────────────

    public function testCallbackPostsCorrectPayloadWithAnonymousFlag(): void
    {
        $linkedResponse = [
            'linked'     => true,
            'sub'        => 'urn:fdc:gov.uk:2022:abc',
            'email'      => 'user@example.com',
            'idToken'    => 'header.payload.sig',
            'signedInAt' => 1791280000,
            'identity'   => [
                'userId'         => 'uid-1',
                'token'          => 'tok-abc',
                'tokenExpiresAt' => '2030-01-01T00:00:00+00:00',
                'lastLogin'      => '2025-01-01T00:00:00+00:00',
                'sharedSpaceId'  => 'shared-space-9',
            ],
        ];

        $this->mockApiClient()
            ->expects($this->once())
            ->method('httpPost')
            ->with(
                '/v2/auth/onelogin/callback',
                [
                    'code'          => 'auth-code-123',
                    'state'         => 'state-abc',
                    'nonce'         => 'nonce-xyz',
                    'code_verifier' => 'verifier-123',
                    'redirect_uri'  => 'https://service.example.com/auth/redirect',
                ],
                [],
                true,
            )
            ->willReturn($linkedResponse);

        $result = $this->service->callback(
            'auth-code-123',
            'state-abc',
            'nonce-xyz',
            'verifier-123',
            'https://service.example.com/auth/redirect',
        );

        $this->assertTrue($result['linked']);
        $this->assertSame('urn:fdc:gov.uk:2022:abc', $result['sub']);
        $this->assertSame('user@example.com', $result['email']);
        $this->assertSame('header.payload.sig', $result['idToken']);
        $this->assertSame($linkedResponse['identity'], $result['identity'] ?? null);
    }

    public function testCallbackReturnsUnlinkedShape(): void
    {
        $unlinkedResponse = [
            'linked'     => false,
            'sub'        => 'urn:fdc:gov.uk:2022:new',
            'email'      => 'new@example.com',
            'idToken'    => 'header.payload.sig',
            'signedInAt' => 1791280000,
        ];

        $this->apiClient->method('httpPost')->willReturn($unlinkedResponse);

        $result = $this->service->callback('c', 's', 'n', 'v', 'https://x/auth/redirect');

        $this->assertFalse($result['linked']);
        $this->assertSame('urn:fdc:gov.uk:2022:new', $result['sub']);
        $this->assertSame('new@example.com', $result['email']);
        $this->assertSame('header.payload.sig', $result['idToken']);
        $this->assertArrayNotHasKey('identity', $result);
    }

    public function testCallbackThrowsWhenLinkedIsMissing(): void
    {
        $this->apiClient->method('httpPost')->willReturn(['sub' => 'x', 'email' => 'x@x.com', 'idToken' => 'h.p.s']);

        $this->expectException(RuntimeException::class);

        $this->service->callback('c', 's', 'n', 'v', 'https://x/auth/redirect');
    }

    public function testCallbackThrowsWhenSubIsMissing(): void
    {
        $this->apiClient->method('httpPost')->willReturn(['linked' => false, 'email' => 'x@x.com', 'idToken' => 'h.p.s']);

        $this->expectException(RuntimeException::class);

        $this->service->callback('c', 's', 'n', 'v', 'https://x/auth/redirect');
    }

    public function testCallbackThrowsWhenEmailIsMissing(): void
    {
        $this->apiClient->method('httpPost')->willReturn(['linked' => false, 'sub' => 'x', 'idToken' => 'h.p.s']);

        $this->expectException(RuntimeException::class);

        $this->service->callback('c', 's', 'n', 'v', 'https://x/auth/redirect');
    }

    public function testCallbackThrowsWhenLinkedButIdentityMissing(): void
    {
        $this->apiClient->method('httpPost')->willReturn([
            'linked'     => true,
            'sub'        => 'urn:x',
            'email'      => 'x@x.com',
            'idToken'    => 'h.p.s',
            'signedInAt' => 1791280000,
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('identity fields missing');

        $this->service->callback('c', 's', 'n', 'v', 'https://x/auth/redirect');
    }

    public function testCallbackThrowsWhenSignInTimeIsMissing(): void
    {
        $this->apiClient->method('httpPost')->willReturn([
            'linked'  => false,
            'sub'     => 'urn:x',
            'email'   => 'x@x.com',
            'idToken' => 'h.p.s',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('signedInAt');

        $this->service->callback('c', 's', 'n', 'v', 'https://x/auth/redirect');
    }

    public function testCallbackThrowsWhenIdTokenIsMissing(): void
    {
        $this->apiClient->method('httpPost')->willReturn(['linked' => false, 'sub' => 'x', 'email' => 'x@x.com']);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('idToken');

        $this->service->callback('c', 's', 'n', 'v', 'https://x/auth/redirect');
    }

    public function testCallbackThrowsWhenResponseIsNull(): void
    {
        $this->apiClient->method('httpPost')->willReturn(null);

        $this->expectException(RuntimeException::class);

        $this->service->callback('c', 's', 'n', 'v', 'https://x/auth/redirect');
    }

    public function testLinkExistingAccountPostsPayloadAndReturnsIdentityOnSuccess(): void
    {
        $identity = [
            'userId'         => 'uid-1',
            'token'          => 'tok-abc',
            'tokenExpiresAt' => '2030-01-01T00:00:00+00:00',
            'lastLogin'      => '2025-01-01T00:00:00+00:00',
            'sharedSpaceId'  => 'shared-space-9',
        ];

        $this->mockApiClient()
            ->expects($this->once())
            ->method('httpPost')
            ->with(
                '/v2/auth/onelogin/link',
                [
                    'username'      => 'user@example.com',
                    'password'      => 'sup3r-secret', //pragma: allowlist secret
                    'oneLoginSub'   => 'urn:fdc:gov.uk:2022:new',
                    'oneLoginEmail' => 'joe.bloggs@gmail.com',
                    'userType'      => 'professional',
                ],
                [],
                true,
            )
            ->willReturn(['linked' => true, 'identity' => $identity]);

        $result = $this->service->linkExistingAccount('user@example.com', 'sup3r-secret', 'urn:fdc:gov.uk:2022:new', 'joe.bloggs@gmail.com', UserType::Professional);

        $this->assertTrue($result['linked']);
        $this->assertSame($identity, $result['identity'] ?? null);
    }

    public function testLinkExistingAccountReturnsReasonWhenNotLinked(): void
    {
        $this->apiClient->method('httpPost')->willReturn(['linked' => false, 'reason' => 'already-linked']);

        $result = $this->service->linkExistingAccount('user@example.com', 'pw', 'urn:x', 'joe.bloggs@gmail.com', UserType::Lay);

        $this->assertFalse($result['linked']);
        $this->assertSame('already-linked', $result['reason'] ?? null);
        $this->assertArrayNotHasKey('identity', $result);
    }

    public function testLinkExistingAccountPropagatesClientException(): void
    {
        $this->apiClient->method('httpPost')->willThrowException(new RuntimeException('api down'));

        $this->expectException(RuntimeException::class);

        $this->service->linkExistingAccount('user@example.com', 'pw', 'urn:x', 'joe.bloggs@gmail.com', UserType::Lay);
    }

    public function testCreateAndLinkAccountPostsSubAndReturnsIdentity(): void
    {
        $identity = [
            'userId'         => 'uid-new',
            'token'          => 'tok-new',
            'tokenExpiresAt' => '2030-01-01T00:00:00+00:00',
            'lastLogin'      => '2025-01-01T00:00:00+00:00',
            'sharedSpaceId'  => null,
        ];

        $this->mockApiClient()
            ->expects($this->once())
            ->method('httpPost')
            ->with(
                '/v2/auth/onelogin/create',
                [
                    'oneLoginSub'   => 'urn:fdc:gov.uk:2022:new',
                    'oneLoginEmail' => 'brand.new.user@gmail.com',
                    'userType'      => 'lay',
                    'profile'       => ['name' => ['title' => 'Mr', 'first' => 'Joe', 'last' => 'Bloggs']],
                ],
                [],
                true,
            )
            ->willReturn($identity);

        $result = $this->service->createAndLinkAccount(
            'urn:fdc:gov.uk:2022:new',
            'brand.new.user@gmail.com',
            UserType::Lay,
            ['name' => ['title' => 'Mr', 'first' => 'Joe', 'last' => 'Bloggs']],
        );

        $this->assertSame($identity, $result);
    }

    public function testCreateAndLinkAccountPropagatesClientException(): void
    {
        $this->apiClient->method('httpPost')->willThrowException(new RuntimeException('api down'));

        $this->expectException(RuntimeException::class);

        $this->service->createAndLinkAccount('urn:x', 'someone@example.com', UserType::Lay, []);
    }

    // ─── logoutUrl() ──────────────────────────────────────────────────────

    public function testLogoutUrlPostsIdTokenAnonymouslyAndReturnsUrl(): void
    {
        $this->mockApiClient()
            ->expects($this->once())
            ->method('httpPost')
            ->with(
                '/v2/auth/onelogin/logout',
                ['idToken' => 'header.payload.sig', 'postLogoutRedirectUri' => 'https://example.com/done'],
                [],
                true,
            )
            ->willReturn(['url' => 'https://oidc.example.com/logout?id_token_hint=header.payload.sig']);

        $this->assertSame(
            'https://oidc.example.com/logout?id_token_hint=header.payload.sig',
            $this->service->logoutUrl('header.payload.sig', 'https://example.com/done'),
        );
    }

    public function testLogoutUrlRewritesHostToMatchMockEndpointPerCallback(): void
    {
        $endpoints = [
            'https://localhost:7002/auth/redirect' => 'http://localhost:4549/authorize',
            'https://front-ssl/auth/redirect' => 'http://mock-onelogin:8080/authorize',
        ];
        $this->service = new OneLoginService($this->apiClient, $endpoints);
        $this->apiClient->method('httpPost')->willReturn([
            'url' => 'http://real-onelogin.example/logout?id_token_hint=h.p.s&post_logout_redirect_uri=x',
        ]);

        $this->assertSame(
            'http://localhost:4549/logout?id_token_hint=h.p.s&post_logout_redirect_uri=x',
            $this->service->logoutUrl('h.p.s', 'https://example.com/done', 'https://localhost:7002/auth/redirect'),
        );
        $this->assertSame(
            'http://mock-onelogin:8080/logout?id_token_hint=h.p.s&post_logout_redirect_uri=x',
            $this->service->logoutUrl('h.p.s', 'https://example.com/done', 'https://front-ssl/auth/redirect'),
        );
    }

    public function testLogoutUrlRejectsUnconfiguredCallbackWhenMockEndpointsAreEnabled(): void
    {
        $this->service = new OneLoginService($this->apiClient, [
            'https://localhost:7002/auth/redirect' => 'http://localhost:4549/authorize',
        ]);
        $this->apiClient->method('httpPost')->willReturn([
            'url' => 'http://real-onelogin.example/logout',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('No mock One Login authorization endpoint configured for callback URI');
        $this->service->logoutUrl('h.p.s', 'https://example.com/done', 'https://unconfigured.example/auth/redirect');
    }

    public function testLogoutUrlRejectsMissingMockRedirectUriWhenMockEndpointsAreEnabled(): void
    {
        $this->service = new OneLoginService($this->apiClient, [
            'https://localhost:7002/auth/redirect' => 'http://localhost:4549/authorize',
        ]);
        $this->apiClient->method('httpPost')->willReturn([
            'url' => 'http://real-onelogin.example/logout',
        ]);

        $this->expectException(RuntimeException::class);
        $this->service->logoutUrl('h.p.s', 'https://example.com/done');
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function invalidLogoutResponseProvider(): array
    {
        return [
            'null response'  => [null],
            'missing url'    => [[]],
            'empty url'      => [['url' => '']],
            'non-string url' => [['url' => ['https://oidc.example.com/logout']]],
        ];
    }

    /**
     * @param mixed $response
     */
    #[DataProvider('invalidLogoutResponseProvider')]
    public function testLogoutUrlThrowsForInvalidResponse($response): void
    {
        $this->apiClient->method('httpPost')->willReturn($response);

        $this->expectException(RuntimeException::class);

        $this->service->logoutUrl('header.payload.sig', 'https://example.com/done');
    }
}
