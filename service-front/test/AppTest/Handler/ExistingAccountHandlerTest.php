<?php

declare(strict_types=1);

namespace AppTest\Handler;

use App\Form\User\ExistingAccountForm;
use App\Handler\ExistingAccountHandler;
use App\Middleware\CsrfValidationMiddleware;
use App\Service\OneLogin\OneLoginSessionManager;
use App\Service\OneLogin\SignedOutSubjects;
use Laminas\Diactoros\Response\HtmlResponse;
use Laminas\Diactoros\Response\RedirectResponse;
use Laminas\Diactoros\ServerRequest;
use Laminas\Diactoros\Uri;
use Laminas\Form\FormElementManager;
use Mezzio\Session\SessionInterface;
use Mezzio\Session\SessionMiddleware;
use Mezzio\Template\TemplateRendererInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

final class ExistingAccountHandlerTest extends TestCase
{
    private const array PENDING_LINK = [
        'sub'     => 'urn:fdc:gov.uk:2022:newuser',
        'email'   => 'newuser@example.com',
        'idToken' => 'pending.id.token',
    ];

    private const array ANSWERED_USER_TYPE = ['userType' => 'lay'];

    private TemplateRendererInterface&Stub $renderer;
    private LoggerInterface&Stub $logger;
    private SessionInterface&Stub $session;
    private ExistingAccountForm $form;
    private ExistingAccountHandler $handler;

    protected function setUp(): void
    {
        $this->buildFixtures();
    }

    /** @param list<string> $mocks properties that need expectations in the calling test */
    private function buildFixtures(array $mocks = []): void
    {
        $this->renderer = in_array('renderer', $mocks, true)
            ? $this->createMock(TemplateRendererInterface::class)
            : $this->createStub(TemplateRendererInterface::class);
        $this->logger = in_array('logger', $mocks, true)
            ? $this->createMock(LoggerInterface::class)
            : $this->createStub(LoggerInterface::class);
        $this->session = in_array('session', $mocks, true)
            ? $this->createMock(SessionInterface::class)
            : $this->createStub(SessionInterface::class);

        $this->form = new ExistingAccountForm();
        $this->form->init();

        $formElementManager = $this->createStub(FormElementManager::class);
        $formElementManager->method('get')->willReturnCallback(function (string $name): ExistingAccountForm {
            $this->assertSame(ExistingAccountForm::class, $name);

            return $this->form;
        });

        $this->handler = new ExistingAccountHandler(
            $this->renderer,
            $formElementManager,
            new OneLoginSessionManager($this->createStub(SignedOutSubjects::class), new NullLogger()),
            $this->logger,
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
        ?array $onboarding = self::ANSWERED_USER_TYPE,
    ): ServerRequest {
        $this->session
            ->method('get')
            ->willReturnCallback(fn (string $key) => match ($key) {
                // Signed in just now, so the pending link has not expired
                'onelogin_pending_link' => $pendingLink === null ? null : $pendingLink + ['signedInAt' => time()],
                'onelogin_onboarding'   => $onboarding,
                default                 => null,
            });

        $request = (new ServerRequest())
            ->withMethod($method)
            ->withUri(new Uri('/existing-account'))
            ->withAttribute(CsrfValidationMiddleware::TOKEN_ATTRIBUTE, 'test-token')
            ->withAttribute(SessionMiddleware::SESSION_ATTRIBUTE, $this->session);

        return $method === 'POST' ? $request->withParsedBody($postData) : $request;
    }

    public function testWithoutAPendingOneLoginLinkTheUserIsSentToSignIn(): void
    {
        $this->buildFixtures(['renderer', 'logger']);
        $this->logger->expects($this->once())
            ->method('warning')
            ->with('auth.onelogin.onboarding_missing_pending_link');
        $this->renderer->expects($this->never())->method('render');

        $response = $this->handler->handle($this->createRequest('GET', [], null));

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame('/home', $response->getHeaderLine('Location'));
    }

    public function testTheUserIsSentBackIfTheyHaveNotSaidWhichBestDescribesThem(): void
    {
        $this->buildFixtures(['renderer']);
        $this->renderer->expects($this->never())->method('render');

        $response = $this->handler->handle($this->createRequest('GET', [], self::PENDING_LINK, null));

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame('/which-best-describes-you', $response->getHeaderLine('Location'));
    }

    public function testGetShowsTheQuestionWithNothingSelected(): void
    {
        $this->buildFixtures(['renderer']);
        $this->renderer->expects($this->once())
            ->method('render')
            ->with(
                'application/authenticated/onboarding/existing-account.twig',
                $this->callback(function (array $vars): bool {
                    $this->assertSame($this->form, $vars['form']);
                    $this->assertSame('test-token', $vars['csrfToken']);
                    return true;
                }),
            )
            ->willReturn('<html>question</html>');

        $response = $this->handler->handle($this->createRequest());

        $this->assertInstanceOf(HtmlResponse::class, $response);
        $this->assertNull($this->form->get('hasExistingAccount')->getValue());
    }

    /**
     * @return array<string, array{bool, string, string}>
     */
    public static function answerProvider(): array
    {
        return [
            'new to the service' => [false, 'no', '/your-details'],
            'existing account'   => [true, 'yes', '/keep-your-lpas'],
        ];
    }

    #[DataProvider('answerProvider')]
    public function testGetShowsTheAnswerAlreadyGiven(bool $hasExistingAccount, string $selected, string $next): void
    {
        $this->renderer->method('render')->willReturn('<html>question</html>');

        $this->handler->handle($this->createRequest(
            'GET',
            [],
            self::PENDING_LINK,
            self::ANSWERED_USER_TYPE + ['hasExistingAccount' => $hasExistingAccount],
        ));

        $this->assertSame($selected, $this->form->get('hasExistingAccount')->getValue());
    }

    public function testPostWithoutAnAnswerShowsTheQuestionAgainWithAnError(): void
    {
        $this->buildFixtures(['renderer', 'session']);
        $this->session->expects($this->never())->method('set');
        $this->renderer->expects($this->once())->method('render')->willReturn('<html>error</html>');

        $response = $this->handler->handle($this->createRequest('POST', ['hasExistingAccount' => '']));

        $this->assertInstanceOf(HtmlResponse::class, $response);
        $this->assertArrayHasKey('isEmpty', $this->form->get('hasExistingAccount')->getMessages());
    }

    #[DataProvider('answerProvider')]
    public function testPostKeepsTheAnswerInTheSessionAndContinuesOnboarding(
        bool $hasExistingAccount,
        string $answer,
        string $next,
    ): void {
        $this->buildFixtures(['session']);
        $this->session->expects($this->once())
            ->method('set')
            ->with('onelogin_onboarding', [
                'userType'            => 'lay',
                'hasExistingAccount'  => $hasExistingAccount,
                'keepExistingAccount' => null,
            ]);

        $response = $this->handler->handle($this->createRequest('POST', ['hasExistingAccount' => $answer]));

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame($next, $response->getHeaderLine('Location'));
    }
}
