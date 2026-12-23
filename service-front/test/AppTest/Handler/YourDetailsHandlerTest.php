<?php

declare(strict_types=1);

namespace AppTest\Handler;

use App\Form\User\AboutYou;
use App\Handler\YourDetailsHandler;
use App\Middleware\CsrfValidationMiddleware;
use App\Service\OneLogin\OneLoginService;
use App\Service\OneLogin\OneLoginSessionManager;
use App\Service\OneLogin\SignedOutSubjects;
use Laminas\Diactoros\Response\HtmlResponse;
use Laminas\Diactoros\Response\RedirectResponse;
use Laminas\Diactoros\ServerRequest;
use Laminas\Diactoros\Uri;
use Laminas\Form\FormElementManager;
use LogicException;
use MakeShared\OneLogin\UserType;
use Mezzio\Session\SessionInterface;
use Mezzio\Session\SessionMiddleware;
use Mezzio\Template\TemplateRendererInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use RuntimeException;

use function array_keys;
use function time;

final class YourDetailsHandlerTest extends TestCase
{
    private const array PENDING_LINK = [
        'sub'     => 'urn:fdc:gov.uk:2022:newuser',
        'email'   => 'newuser@example.com',
        'idToken' => 'pending.id.token',
    ];

    private const array NEW_USER = ['userType' => 'professional', 'hasExistingAccount' => false];

    private const array DETAILS = [
        'name-title'       => 'Mr',
        'name-first'       => 'Joe',
        'name-last'        => 'Bloggs',
        'dob-date'         => ['day' => '14', 'month' => '04', 'year' => '1980'],
        'address-address1' => '1 High Street',
        'address-address2' => 'Town',
        'address-address3' => '',
        'address-postcode' => 'AB1 2CD',
    ];

    private const array IDENTITY = [
        'userId'         => 'uid-new',
        'token'          => 'tok-new',
        'tokenExpiresAt' => '2030-01-01T00:00:00+00:00',
        'lastLogin'      => '2025-01-01T00:00:00+00:00',
        'sharedSpaceId'  => null,
    ];

    private TemplateRendererInterface&Stub $renderer;
    private OneLoginService&Stub $oneLoginService;
    private LoggerInterface&Stub $logger;
    private SessionInterface&Stub $session;
    private AboutYou $form;

    protected function setUp(): void
    {
        $this->renderer        = $this->createStub(TemplateRendererInterface::class);
        $this->oneLoginService = $this->createStub(OneLoginService::class);
        $this->logger          = $this->createStub(LoggerInterface::class);
        $this->session         = $this->createStub(SessionInterface::class);

        $this->form = new AboutYou();
        $this->form->init();
    }

    private function createHandler(
        ?TemplateRendererInterface $renderer = null,
        ?OneLoginService $oneLoginService = null,
        ?LoggerInterface $logger = null,
    ): YourDetailsHandler {
        $formElementManager = $this->createStub(FormElementManager::class);
        $formElementManager->method('get')->willReturnCallback(
            fn(string $name) => $name === AboutYou::class ? $this->form : throw new LogicException($name)
        );

        return new YourDetailsHandler(
            $renderer ?? $this->renderer,
            $formElementManager,
            new OneLoginSessionManager($this->createStub(SignedOutSubjects::class), new NullLogger()),
            $oneLoginService ?? $this->oneLoginService,
            $logger ?? $this->logger,
        );
    }

    /**
     * @param array<string, mixed>|null $pendingLink
     * @param array<string, mixed>|null $onboarding
     */
    private function createRequest(
        string $method = 'GET',
        array $postData = [],
        ?array $pendingLink = self::PENDING_LINK,
        ?array $onboarding = self::NEW_USER,
        ?SessionInterface $session = null,
    ): ServerRequest {
        $session ??= $this->session;
        $session
            ->method('get')
            ->willReturnCallback(fn (string $key) => match ($key) {
                // Signed in just now, so the pending link has not expired
                'onelogin_pending_link' => $pendingLink === null ? null : $pendingLink + ['signedInAt' => time()],
                'onelogin_onboarding'   => $onboarding,
                default                 => null,
            });

        $request = (new ServerRequest())
            ->withMethod($method)
            ->withUri(new Uri('/your-details'))
            ->withAttribute(CsrfValidationMiddleware::TOKEN_ATTRIBUTE, 'test-token')
            ->withAttribute(SessionMiddleware::SESSION_ATTRIBUTE, $session);

        return $method === 'POST' ? $request->withParsedBody($postData) : $request;
    }

    public function testWithoutAPendingOneLoginLinkTheUserIsSentToSignIn(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())
            ->method('warning')
            ->with('auth.onelogin.onboarding_missing_pending_link');

        $response = $this->createHandler(logger: $logger)->handle($this->createRequest('GET', [], null));

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame('/home', $response->getHeaderLine('Location'));
    }

    /**
     * @return array<string, array{array<string, mixed>|null, string}>
     */
    public static function unansweredProvider(): array
    {
        return [
            'nothing answered'                  => [null, '/which-best-describes-you'],
            'existing account not answered yet' => [['userType' => 'lay'], '/existing-account'],
            'keeps their existing account'      => [
                ['userType' => 'lay', 'hasExistingAccount' => true, 'keepExistingAccount' => true],
                '/existing-account',
            ],
        ];
    }

    /**
     * @param array<string, mixed>|null $onboarding
     */
    #[DataProvider('unansweredProvider')]
    public function testTheUserMustBeCreatingANewAccountToSeeThisPage(?array $onboarding, string $expected): void
    {
        $renderer = $this->createMock(TemplateRendererInterface::class);
        $renderer->expects($this->never())->method('render');
        $oneLoginService = $this->createMock(OneLoginService::class);
        $oneLoginService->expects($this->never())->method('createAndLinkAccount');

        $response = $this->createHandler(renderer: $renderer, oneLoginService: $oneLoginService)->handle($this->createRequest('GET', [], self::PENDING_LINK, $onboarding));

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame($expected, $response->getHeaderLine('Location'));
    }

    public function testGetShowsTheEmptyDetailsForm(): void
    {
        $renderer = $this->createMock(TemplateRendererInterface::class);
        $renderer->expects($this->once())
            ->method('render')
            ->with(
                'application/authenticated/onboarding/your-details.twig',
                $this->callback(function (array $vars): bool {
                    $this->assertSame($this->form, $vars['form']);
                    $this->assertNull($vars['error']);
                    return true;
                }),
            )
            ->willReturn('<html>details</html>');

        $response = $this->createHandler(renderer: $renderer)->handle($this->createRequest());

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function backLinkProvider(): array
    {
        return [
            'new to Make'                  => [self::NEW_USER, 'existing-account'],
            'chose not to keep an account' => [
                ['userType' => 'lay', 'hasExistingAccount' => true, 'keepExistingAccount' => false],
                'keep-your-lpas',
            ],
        ];
    }

    /**
     * @param array<string, mixed> $onboarding
     */
    #[DataProvider('backLinkProvider')]
    public function testBackGoesToThePreviousQuestion(array $onboarding, string $backRoute): void
    {
        $renderer = $this->createMock(TemplateRendererInterface::class);
        $renderer->expects($this->once())
            ->method('render')
            ->with($this->anything(), $this->callback(function (array $vars) use ($backRoute): bool {
                $this->assertSame($backRoute, $vars['backRoute']);
                return true;
            }))
            ->willReturn('<html>details</html>');

        $this->createHandler(renderer: $renderer)->handle($this->createRequest('GET', [], self::PENDING_LINK, $onboarding));
    }

    public function testPostWithMissingDetailsShowsTheFormAgainWithoutCreatingAnAccount(): void
    {
        $oneLoginService = $this->createMock(OneLoginService::class);
        $oneLoginService->expects($this->never())->method('createAndLinkAccount');
        $renderer = $this->createMock(TemplateRendererInterface::class);
        $renderer->expects($this->once())->method('render')->willReturn('<html>errors</html>');

        $response = $this->createHandler(renderer: $renderer, oneLoginService: $oneLoginService)->handle($this->createRequest('POST', ['name-first' => '', 'name-last' => ''] + self::DETAILS));

        $this->assertInstanceOf(HtmlResponse::class, $response);
        $this->assertNotEmpty($this->form->getMessages());
    }

    public function testSavingCreatesTheAccountWithTheOnboardingAnswersAndSignsTheUserIn(): void
    {
        $oneLoginService = $this->createMock(OneLoginService::class);
        $oneLoginService->expects($this->once())
            ->method('createAndLinkAccount')
            ->with(
                self::PENDING_LINK['sub'],
                self::PENDING_LINK['email'],
                UserType::Professional,
                $this->callback(function (array $profile): bool {
                    $this->assertSame(['name', 'dob', 'address'], array_keys($profile));
                    $this->assertSame('Joe', $profile['name']['first']);
                    $this->assertSame('AB1 2CD', $profile['address']['postcode']);
                    return true;
                }),
            )
            ->willReturn(self::IDENTITY);

        $session = $this->createMock(SessionInterface::class);
        $session->expects($this->once())->method('clear');
        $session->expects($this->once())->method('regenerate');

        $response = $this->createHandler(oneLoginService: $oneLoginService)->handle($this->createRequest('POST', self::DETAILS, session: $session));

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame('/user/dashboard?account=created', $response->getHeaderLine('Location'));
    }

    public function testAnApiFailureKeepsTheUserOnThePageWithAnError(): void
    {
        $this->oneLoginService->method('createAndLinkAccount')->willThrowException(new RuntimeException('api down'));
        $session = $this->createMock(SessionInterface::class);
        $session->expects($this->never())->method('clear');
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('error')->with('auth.onelogin.create_error');

        $renderer = $this->createMock(TemplateRendererInterface::class);
        $renderer->expects($this->once())
            ->method('render')
            ->with('application/authenticated/onboarding/your-details.twig', $this->callback(function (array $vars): bool {
                $this->assertSame('api-error', $vars['error']);
                return true;
            }))
            ->willReturn('<html>error</html>');

        $response = $this->createHandler(renderer: $renderer, logger: $logger)->handle($this->createRequest('POST', self::DETAILS, session: $session));

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }
}
