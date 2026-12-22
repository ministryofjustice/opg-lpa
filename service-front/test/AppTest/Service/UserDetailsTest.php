<?php

declare(strict_types=1);

namespace AppTest\Service;

use App\Authentication\AuthenticationService;
use App\Service\ApiClient\Client as ApiClient;
use App\Service\ApiClient\Exception\ApiException;
use App\Service\Mail\MailParameters;
use App\Service\Mail\Transport\MailTransportInterface;
use App\Service\UserDetails;
use App\Model\Service\Authentication\Identity\User as Identity;
use MakeShared\DataModel\User\User;
use Mezzio\Helper\UrlHelper;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamInterface;
use Psr\Log\LoggerInterface;

final class UserDetailsTest extends TestCase
{
    private AuthenticationService&Stub $authService;
    private ApiClient&Stub $apiClient;
    private MailTransportInterface&Stub $mailTransport;
    private UrlHelper&Stub $urlHelper;
    private LoggerInterface&Stub $logger;
    private UserDetails $service;

    protected function setUp(): void
    {
        $this->buildFixtures();
    }

    /** @param list<string> $mocks properties that need expectations in the calling test */
    private function buildFixtures(array $mocks = []): void
    {
        $this->authService = in_array('authService', $mocks, true)
            ? $this->createMock(AuthenticationService::class)
            : $this->createStub(AuthenticationService::class);
        $this->apiClient = in_array('apiClient', $mocks, true)
            ? $this->createMock(ApiClient::class)
            : $this->createStub(ApiClient::class);
        $this->mailTransport = in_array('mailTransport', $mocks, true)
            ? $this->createMock(MailTransportInterface::class)
            : $this->createStub(MailTransportInterface::class);
        $this->urlHelper = in_array('urlHelper', $mocks, true)
            ? $this->createMock(UrlHelper::class)
            : $this->createStub(UrlHelper::class);
        $this->logger = in_array('logger', $mocks, true)
            ? $this->createMock(LoggerInterface::class)
            : $this->createStub(LoggerInterface::class);
        $identity       = $this->createStub(Identity::class);

        $identity->method('id')->willReturn('user-123');
        $identity->method('token')->willReturn('valid-token');

        $this->authService->method('getIdentity')->willReturn($identity);

        $this->service = new UserDetails($this->authService, [], $this->mailTransport, $this->logger);
        $this->service->setApiClient($this->apiClient);
        $this->service->setUrlHelper($this->urlHelper);
    }

    // -------------------------------------------------------------------------
    // getUserDetails
    // -------------------------------------------------------------------------

    public function testGetUserDetailsReturnsUserOnSuccess(): void
    {
        $this->buildFixtures(['apiClient']);
        $this->apiClient->expects($this->once())
            ->method('httpGet')
            ->with('/v2/user/user-123')
            ->willReturn(['id' => 'user-123', 'email' => ['address' => 'a@b.com']]);

        $result = $this->service->getUserDetails();

        $this->assertInstanceOf(User::class, $result);
    }

    public function testGetUserDetailsReturnsFalseOnApiException(): void
    {
        $this->apiClient->method('httpGet')
            ->willThrowException($this->makeApiException(500));

        $result = $this->service->getUserDetails();

        $this->assertFalse($result);
    }

    // -------------------------------------------------------------------------
    // registerAccount
    // -------------------------------------------------------------------------

    public function testRegisterAccountReturnsApiErrorOnOtherException(): void
    {
        $this->apiClient->method('httpPost')
            ->willThrowException($this->makeApiException(500, 'server-error'));

        $result = $this->service->registerAccount('new@example.com', 'Pass@word1');

        $this->assertSame('api-error', $result);
    }

    // -------------------------------------------------------------------------
    // delete
    // -------------------------------------------------------------------------

    public function testDeleteReturnsTrueOnSuccess(): void
    {
        $this->buildFixtures(['apiClient']);
        $this->apiClient->expects($this->once())
            ->method('httpDelete')
            ->with('/v2/users/user-123')
            ->willReturn(null);

        $this->assertTrue($this->service->delete());
    }

    public function testDeleteReturnsFalseOnApiException(): void
    {
        $this->apiClient->method('httpDelete')
            ->willThrowException($this->makeApiException(500));

        $this->assertFalse($this->service->delete());
    }

    public function testDeleteReturnsNoOtherAdminWhenApiRefusesForThatReason(): void
    {
        $this->apiClient->method('httpDelete')
            ->willThrowException($this->makeApiException(409, 'no-other-admin'));

        $this->assertSame('no-other-admin', $this->service->delete());
    }

    // -------------------------------------------------------------------------
    // activateAccount
    // -------------------------------------------------------------------------

    public function testActivateAccountReturnsTrueOnSuccess(): void
    {
        $this->buildFixtures(['apiClient']);
        $this->apiClient->expects($this->once())
            ->method('httpPost')
            ->with('/v2/users', ['activationToken' => 'tok'])
            ->willReturn(null);

        $this->assertTrue($this->service->activateAccount('tok'));
    }

    public function testRequestPasswordResetEmailTellsAOneLoginAccountWhereToSignIn(): void
    {
        $this->buildFixtures(['mailTransport', 'urlHelper']);
        $this->apiClient->method('httpPost')->willThrowException($this->makeApiException(403));
        $this->urlHelper->expects($this->once())
            ->method('generate')
            ->with('application.login', [])
            ->willReturn('/login');

        $this->mailTransport->expects($this->once())
            ->method('send')
            ->with($this->callback(static function (MailParameters $mailParameters): bool {
                return $mailParameters->getToAddresses() === ['linked@example.com']
                    && $mailParameters->getTemplateRef() === UserDetails::EMAIL_ACCOUNT_HAS_NO_PASSWORD
                    && array_keys($mailParameters->getData()) === ['signInUrl']
                    && str_ends_with($mailParameters->getData()['signInUrl'], '/login');
            }));

        $this->assertTrue($this->service->requestPasswordResetEmail('linked@example.com'));
    }

    public function testActivateAccountReturnsFalseOnApiException(): void
    {
        $this->apiClient->method('httpPost')
            ->willThrowException($this->makeApiException(400));

        $this->assertFalse($this->service->activateAccount('bad-token'));
    }

    public function testActivateAccountLogsAnExpiredLinkAtInfo(): void
    {
        $this->buildFixtures(['logger']);
        $this->apiClient->method('httpPost')->willThrowException($this->makeApiException(400));

        $this->logger->expects($this->never())->method('error');
        $this->logger->expects($this->once())
            ->method('info')
            ->with('Failed to activate account', $this->anything());

        $this->assertFalse($this->service->activateAccount('expired-token'));
    }

    public function testActivateAccountLogsAServerFailureAtWarning(): void
    {
        $this->buildFixtures(['logger']);
        $this->apiClient->method('httpPost')->willThrowException($this->makeApiException(503));

        $this->logger->expects($this->never())->method('error');
        $this->logger->expects($this->once())
            ->method('warning')
            ->with('Failed to activate account', $this->anything());

        $this->assertFalse($this->service->activateAccount('tok'));
    }

    public function testSetNewPasswordLogsARejectedTokenAtInfo(): void
    {
        $this->buildFixtures(['logger']);
        $this->apiClient->method('httpPost')
            ->willThrowException($this->makeApiException(400, 'Invalid passwordToken'));

        // setNewPassword already logs an info on entry, so capture rather than count.
        $logged = [];
        $this->logger->method('info')->willReturnCallback(
            function (string $message, array $context = []) use (&$logged): void {
                $logged[$message] = $context;
            }
        );

        $this->logger->expects($this->never())->method('error');

        $this->assertSame('invalid-token', $this->service->setNewPassword('bad', 'NewPass@1'));

        $this->assertArrayHasKey('Password reset token rejected', $logged);
        $this->assertSame(
            'auth.password_reset.token_rejected',
            $logged['Password reset token rejected']['event'],
        );
    }

    public function testSetNewPasswordLogsAServerFailureAtWarning(): void
    {
        $this->buildFixtures(['logger']);
        $this->apiClient->method('httpPost')->willThrowException($this->makeApiException(503));

        $this->logger->expects($this->never())->method('error');
        $this->logger->expects($this->once())
            ->method('warning')
            ->with('Failed to set new password', $this->anything());

        $this->assertSame('api-error', $this->service->setNewPassword('tok', 'NewPass@1'));
    }

    public function testActivateAccountReportsAnAlreadyActivatedAccount(): void
    {
        $this->buildFixtures(['logger']);
        $this->apiClient->method('httpPost')
            ->willThrowException($this->makeApiException(400, 'account-already-activated'));

        $this->logger->expects($this->never())->method('error');
        $this->logger->expects($this->once())
            ->method('info')
            ->with(
                'Account already activated',
                $this->callback(
                    function (array $context): bool {
                        $this->assertSame('auth.account.already_activated', $context['event']);
                        return true;
                    }
                )
            );

        $this->assertSame('already-activated', $this->service->activateAccount('used-token'));
    }

    // -------------------------------------------------------------------------
    // setNewPassword
    // -------------------------------------------------------------------------

    public function testSetNewPasswordReturnsTrueOnSuccess(): void
    {
        $this->buildFixtures(['apiClient']);
        $this->apiClient->expects($this->once())
            ->method('httpPost')
            ->with('/v2/users/password', [
                'passwordToken' => 'reset-tok',
                'newPassword'   => 'NewPass@1',
            ])
            ->willReturn(null);

        $this->assertTrue($this->service->setNewPassword('reset-tok', 'NewPass@1'));
    }

    public function testSetNewPasswordReturnsInvalidTokenOnBadToken(): void
    {
        $this->apiClient->method('httpPost')
            ->willThrowException($this->makeApiException(400, 'Invalid passwordToken'));

        $this->assertSame('invalid-token', $this->service->setNewPassword('bad', 'NewPass@1'));
    }

    public function testSetNewPasswordReturnsApiErrorOnUnrecognisedApiFailure(): void
    {
        $this->apiClient->method('httpPost')
            ->willThrowException($this->makeApiException(400, 'Malformed JSON response from server'));

        $this->assertSame('api-error', $this->service->setNewPassword('tok', 'NewPass@1'));
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    private function makeApiException(int $statusCode, string $message = 'error'): ApiException
    {
        $stream = $this->createStub(StreamInterface::class);
        $stream->method('__toString')->willReturn('{"detail":"' . $message . '"}');

        $response = $this->createStub(ResponseInterface::class);
        $response->method('getStatusCode')->willReturn($statusCode);
        $response->method('getBody')->willReturn($stream);

        return new ApiException($response, $message);
    }

    public function testGetAuthenticationServiceReturnsInjectedInstance(): void
    {
        $this->assertSame($this->authService, $this->service->getAuthenticationService());
    }

    public function testGetConfigReturnsInjectedConfig(): void
    {
        $service = new UserDetails($this->authService, ['feature' => true], $this->mailTransport, $this->logger);

        $this->assertSame(['feature' => true], $service->getConfig());
    }

    public function testGetMailTransportReturnsInjectedInstance(): void
    {
        $this->assertSame($this->mailTransport, $this->service->getMailTransport());
    }

    public function testUpdateAllDetailsReturnsApiResponseAfterNormalisingAddressAndDob(): void
    {
        $this->buildFixtures(['apiClient']);
        $user = json_decode(
            (string) file_get_contents(dirname(__DIR__, 4) . '/shared/module/MakeShared/tests/fixtures/user.json'),
            true
        );

        $this->apiClient->expects($this->once())
            ->method('httpGet')
            ->with('/v2/user/user-123')
            ->willReturn($user);

        $this->apiClient->expects($this->once())
            ->method('httpPut')
            ->with(
                '/v2/user/user-123',
                $this->callback(static function (array $payload): bool {
                    self::assertSame('Alex', $payload['name']['first']);
                    self::assertNull($payload['address']);
                    self::assertNull($payload['dob']);
                    self::assertSame('opgcasper+1498828259628334011473@gmail.com', $payload['email']['address']);
                    return true;
                })
            )
            ->willReturn(['updated' => true]);

        $result = $this->service->updateAllDetails([
            'name-title' => 'Mr',
            'name-first' => 'Alex',
            'name-last' => 'Smith',
            'address' => null,
        ]);

        $this->assertSame(['updated' => true], $result);
    }

    public function testUpdateAllDetailsThrowsRuntimeExceptionWhenValidationFails(): void
    {
        $this->buildFixtures(['apiClient']);
        $user = json_decode(
            (string) file_get_contents(dirname(__DIR__, 4) . '/shared/module/MakeShared/tests/fixtures/user.json'),
            true
        );

        $this->apiClient->method('httpGet')->willReturn($user);
        $this->apiClient->expects($this->never())->method('httpPut');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Unable to save details');

        $this->service->updateAllDetails([
            'email-address' => 'not-an-email-address',
        ]);
    }

    public function testUpdateAllDetailsRethrowsApiExceptionWhenUpdateFails(): void
    {
        $user = json_decode(
            (string) file_get_contents(dirname(__DIR__, 4) . '/shared/module/MakeShared/tests/fixtures/user.json'),
            true
        );
        $exception = $this->makeApiException(500, 'update failed');

        $this->apiClient->method('httpGet')->willReturn($user);
        $this->apiClient->method('httpPut')->willThrowException($exception);

        $this->expectExceptionObject($exception);

        $this->service->updateAllDetails([
            'name-title' => 'Mr',
            'name-first' => 'Alex',
            'name-last' => 'Smith',
        ]);
    }

    public function testGetTokenInfoReturnsSuccessPayloadWhenAuthenticationSucceeds(): void
    {
        $this->buildFixtures(['apiClient']);
        $this->apiClient->expects($this->once())
            ->method('httpPost')
            ->with('/v2/authenticate', ['authToken' => 'token-123'])
            ->willReturn(['expiresIn' => 1800]);

        $this->assertSame([
            'success' => true,
            'failureCode' => null,
            'expiresIn' => 1800,
        ], $this->service->getTokenInfo('token-123'));
    }

    public function testGetTokenInfoReturnsFailurePayloadForUnauthorisedToken(): void
    {
        $this->apiClient->method('httpPost')
            ->willThrowException($this->makeApiException(401, 'expired'));

        $this->assertSame([
            'success' => false,
            'failureCode' => 401,
            'expiresIn' => null,
        ], $this->service->getTokenInfo('expired-token'));
    }

    public function testGetTokenInfoReturnsFailurePayloadForServerError(): void
    {
        $this->apiClient->method('httpPost')
            ->willThrowException($this->makeApiException(503, 'server error'));

        $this->assertSame([
            'success' => false,
            'failureCode' => 503,
            'expiresIn' => null,
        ], $this->service->getTokenInfo('broken-token'));
    }

    public function testRequestPasswordResetEmailSendsActivationEmailWhenActivationTokenReturned(): void
    {
        $this->buildFixtures(['apiClient', 'mailTransport', 'urlHelper']);
        $originalHttps = $_SERVER['HTTPS'] ?? null;
        $originalHost = $_SERVER['HTTP_HOST'] ?? null;
        $_SERVER['HTTPS'] = 'on';
        $_SERVER['HTTP_HOST'] = 'front.example';

        try {
            $this->apiClient->expects($this->once())
                ->method('httpPost')
                ->with('/v2/users/password-reset', ['username' => 'person@example.com'])
                ->willReturn(['activation_token' => 'activate-token']);

            $this->urlHelper->expects($this->once())
                ->method('generate')
                ->with('register/confirm', ['token' => 'activate-token'])
                ->willReturn('/register/confirm/activate-token');

            $this->mailTransport->expects($this->once())
                ->method('send')
                ->willReturnCallback(static function (MailParameters $mailParameters): void {
                    self::assertSame(['person@example.com'], $mailParameters->getToAddresses());
                    self::assertSame(UserDetails::EMAIL_ACCOUNT_ACTIVATE, $mailParameters->getTemplateRef());
                    self::assertSame([
                        'activateAccountUrl' => 'https://front.example/register/confirm/activate-token',
                    ], $mailParameters->getData());
                });

            $this->assertSame(
                'account-not-activated',
                $this->service->requestPasswordResetEmail('person@example.com')
            );
        } finally {
            if ($originalHttps === null) {
                unset($_SERVER['HTTPS']);
            } else {
                $_SERVER['HTTPS'] = $originalHttps;
            }

            if ($originalHost === null) {
                unset($_SERVER['HTTP_HOST']);
            } else {
                $_SERVER['HTTP_HOST'] = $originalHost;
            }
        }
    }

    public function testRequestPasswordResetEmailSendsResetEmailWhenTokenReturned(): void
    {
        $this->buildFixtures(['mailTransport', 'urlHelper']);
        $originalHttps = $_SERVER['HTTPS'] ?? null;
        $originalHost = $_SERVER['HTTP_HOST'] ?? null;
        $_SERVER['HTTPS'] = 'on';
        $_SERVER['HTTP_HOST'] = 'front.example';

        try {
            $this->apiClient->method('httpPost')
                ->willReturn(['token' => 'reset-token']);

            $this->urlHelper->expects($this->once())
                ->method('generate')
                ->with('forgot-password/callback', ['token' => 'reset-token'])
                ->willReturn('/forgot-password/callback/reset-token');

            $this->mailTransport->expects($this->once())
                ->method('send')
                ->willReturnCallback(static function (MailParameters $mailParameters): void {
                    self::assertSame(['person@example.com'], $mailParameters->getToAddresses());
                    self::assertSame(UserDetails::EMAIL_PASSWORD_RESET, $mailParameters->getTemplateRef());
                    self::assertSame([
                        'forgotPasswordUrl' => 'https://front.example/forgot-password/callback/reset-token', // pragma: allowlist secret
                    ], $mailParameters->getData());
                });

            $this->assertTrue($this->service->requestPasswordResetEmail('person@example.com'));
        } finally {
            if ($originalHttps === null) {
                unset($_SERVER['HTTPS']);
            } else {
                $_SERVER['HTTPS'] = $originalHttps;
            }

            if ($originalHost === null) {
                unset($_SERVER['HTTP_HOST']);
            } else {
                $_SERVER['HTTP_HOST'] = $originalHost;
            }
        }
    }

    public function testRequestPasswordResetEmailReturnsFailedSendingEmailWhenResetMailFails(): void
    {
        $this->apiClient->method('httpPost')
            ->willReturn(['token' => 'reset-token']);

        $this->urlHelper->method('generate')
            ->willReturn('/forgot-password/callback/reset-token');

        $this->mailTransport->method('send')
            ->willThrowException(new \RuntimeException('Mail failed'));

        $this->assertSame('failed-sending-email', $this->service->requestPasswordResetEmail('person@example.com'));
    }

    public function testRequestPasswordResetEmailReturnsTrueWhenNoAccountMailIsSent(): void
    {
        $this->buildFixtures(['mailTransport', 'urlHelper']);
        $originalHttps = $_SERVER['HTTPS'] ?? null;
        $originalHost = $_SERVER['HTTP_HOST'] ?? null;
        $_SERVER['HTTPS'] = 'on';
        $_SERVER['HTTP_HOST'] = 'front.example';

        try {
            $this->apiClient->method('httpPost')
                ->willThrowException($this->makeApiException(404, 'not found'));

            $this->urlHelper->expects($this->once())
                ->method('generate')
                ->with('register', [])
                ->willReturn('/register');

            $this->mailTransport->expects($this->once())
                ->method('send')
                ->willReturnCallback(static function (MailParameters $mailParameters): void {
                    self::assertSame(['person@example.com'], $mailParameters->getToAddresses());
                    self::assertSame(UserDetails::EMAIL_PASSWORD_RESET_NO_ACCOUNT, $mailParameters->getTemplateRef());
                    self::assertSame([
                        'signUpUrl' => 'https://front.example/register',
                    ], $mailParameters->getData());
                });

            $this->assertTrue($this->service->requestPasswordResetEmail('person@example.com'));
        } finally {
            if ($originalHttps === null) {
                unset($_SERVER['HTTPS']);
            } else {
                $_SERVER['HTTPS'] = $originalHttps;
            }

            if ($originalHost === null) {
                unset($_SERVER['HTTP_HOST']);
            } else {
                $_SERVER['HTTP_HOST'] = $originalHost;
            }
        }
    }

    public function testRequestPasswordResetEmailReturnsFailedSendingEmailWhenNoAccountMailFails(): void
    {
        $this->apiClient->method('httpPost')
            ->willThrowException($this->makeApiException(404, 'not found'));

        $this->urlHelper->method('generate')
            ->willReturn('/register');

        $this->mailTransport->method('send')
            ->willThrowException(new \RuntimeException('Mail failed'));

        $this->assertSame('failed-sending-email', $this->service->requestPasswordResetEmail('person@example.com'));
    }

    public function testRequestPasswordResetEmailReturnsUnknownErrorForUnexpectedPayload(): void
    {
        $this->apiClient->method('httpPost')->willReturn(['unexpected' => true]);

        $this->assertSame('unknown-error', $this->service->requestPasswordResetEmail('person@example.com'));
    }

    public function testRequestPasswordResetEmailReturnsFalseForNonNotFoundApiException(): void
    {
        $this->apiClient->method('httpPost')
            ->willThrowException($this->makeApiException(500, 'server error'));

        $this->assertFalse($this->service->requestPasswordResetEmail('person@example.com'));
    }

    public function testResendActivateEmailReturnsFalseOnApiException(): void
    {
        $this->apiClient->method('httpPost')
            ->willThrowException($this->makeApiException(500, 'server error'));

        $this->assertFalse($this->service->resendActivateEmail('person@example.com'));
    }

    public function testSetNewPasswordReturnsApiErrorWhenApiReturnsUnexpectedPayload(): void
    {
        $this->apiClient->method('httpPost')->willReturn(['unexpected' => true]);

        $this->assertSame('api-error', $this->service->setNewPassword('token', 'NewPass@1'));
    }

    public function testRegisterAccountReturnsUnknownErrorWhenNoActivationTokenIsReturned(): void
    {
        $this->apiClient->method('httpPost')->willReturn(['unexpected' => true]);

        $this->assertSame('unknown-error', $this->service->registerAccount('new@example.com', 'Pass@word1'));
    }

    // -------------------------------------------------------------------------
    // Password-account emails stopped when One Login went live
    // -------------------------------------------------------------------------

    public function testRegisterAccountDoesNotSendActivationEmail(): void
    {
        $this->buildFixtures(['mailTransport']);
        $this->apiClient->method('httpPost')->willReturn(['activation_token' => 'act-token-123']);

        $this->mailTransport->expects($this->never())->method('send');

        $this->assertTrue($this->service->registerAccount('new@example.com', 'Pass@word1'));
    }

    public function testRegisterAccountDoesNotSendDuplicationWarning(): void
    {
        $this->buildFixtures(['mailTransport']);
        $this->apiClient->method('httpPost')
            ->willThrowException($this->makeApiException(409, 'username-already-exists'));

        $this->mailTransport->expects($this->never())->method('send');

        $this->assertSame(
            'address-already-registered',
            $this->service->registerAccount('existing@example.com', 'Pass@word1')
        );
    }

    public function testResendActivateEmailDoesNotSend(): void
    {
        $this->buildFixtures(['mailTransport']);
        $this->apiClient->method('httpPost')->willReturn(['activation_token' => 'activate-token']);

        $this->mailTransport->expects($this->never())->method('send');

        $this->assertTrue($this->service->resendActivateEmail('person@example.com'));
    }

    public function testRequestPasswordResetEmailStillSendsActivationEmail(): void
    {
        $this->buildFixtures(['mailTransport']);
        // The One Login link-account journey relies on this email for unactivated accounts
        $this->apiClient->method('httpPost')->willReturn(['activation_token' => 'activate-token']);

        $this->mailTransport->expects($this->once())
            ->method('send')
            ->willReturnCallback(function (MailParameters $mailParameters): void {
                $this->assertSame(UserDetails::EMAIL_ACCOUNT_ACTIVATE, $mailParameters->getTemplateRef());
            });

        $this->assertSame('account-not-activated', $this->service->requestPasswordResetEmail('person@example.com'));
    }
}
