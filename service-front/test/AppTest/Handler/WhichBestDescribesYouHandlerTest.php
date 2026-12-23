<?php

declare(strict_types=1);

namespace AppTest\Handler;

use App\Form\User\WhichBestDescribesYouForm;
use App\Handler\WhichBestDescribesYouHandler;
use App\Middleware\CsrfValidationMiddleware;
use App\Service\OneLogin\OneLoginSessionManager;
use App\Service\OneLogin\SignedOutSubjects;
use Laminas\Diactoros\Response\HtmlResponse;
use Laminas\Diactoros\Response\RedirectResponse;
use Laminas\Diactoros\ServerRequest;
use Laminas\Diactoros\Uri;
use Laminas\Form\FormElementManager;
use LogicException;
use Mezzio\Session\SessionInterface;
use Mezzio\Session\SessionMiddleware;
use Mezzio\Template\TemplateRendererInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

use function time;

final class WhichBestDescribesYouHandlerTest extends TestCase
{
    private const array PENDING_LINK = [
        'sub'     => 'urn:fdc:gov.uk:2022:newuser',
        'email'   => 'newuser@example.com',
        'idToken' => 'pending.id.token',
    ];

    private TemplateRendererInterface&Stub $renderer;
    private LoggerInterface&Stub $logger;
    private SessionInterface&Stub $session;
    private WhichBestDescribesYouForm $form;

    protected function setUp(): void
    {
        $this->renderer = $this->createStub(TemplateRendererInterface::class);
        $this->logger   = $this->createStub(LoggerInterface::class);
        $this->session  = $this->createStub(SessionInterface::class);

        $this->form = new WhichBestDescribesYouForm();
        $this->form->init();
    }

    private function createHandler(
        ?TemplateRendererInterface $renderer = null,
        ?LoggerInterface $logger = null,
    ): WhichBestDescribesYouHandler {
        $formElementManager = $this->createStub(FormElementManager::class);
        $formElementManager->method('get')->willReturnCallback(
            fn(string $name) => $name === WhichBestDescribesYouForm::class ? $this->form : throw new LogicException($name)
        );

        return new WhichBestDescribesYouHandler(
            $renderer ?? $this->renderer,
            $formElementManager,
            new OneLoginSessionManager($this->createStub(SignedOutSubjects::class), new NullLogger()),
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
        ?array $onboarding = null,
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
            ->withUri(new Uri('/which-best-describes-you'))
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
        $renderer = $this->createMock(TemplateRendererInterface::class);
        $renderer->expects($this->never())->method('render');

        $response = $this->createHandler($renderer, $logger)->handle($this->createRequest('GET', [], null));

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame('/home', $response->getHeaderLine('Location'));
    }

    public function testGetShowsTheQuestionWithNothingSelected(): void
    {
        $renderer = $this->createMock(TemplateRendererInterface::class);
        $renderer->expects($this->once())
            ->method('render')
            ->with(
                'application/authenticated/onboarding/which-best-describes-you.twig',
                $this->callback(function (array $vars): bool {
                    $this->assertSame($this->form, $vars['form']);
                    $this->assertSame('test-token', $vars['csrfToken']);
                    return true;
                }),
            )
            ->willReturn('<html>question</html>');

        $response = $this->createHandler($renderer)->handle($this->createRequest());

        $this->assertInstanceOf(HtmlResponse::class, $response);
        $this->assertNull($this->form->get('userType')->getValue());
    }

    public function testGetShowsTheAnswerAlreadyGiven(): void
    {
        $this->renderer->method('render')->willReturn('<html>question</html>');

        $this->createHandler()->handle($this->createRequest('GET', [], self::PENDING_LINK, ['userType' => 'professional']));

        $this->assertSame('professional', $this->form->get('userType')->getValue());
    }

    public function testPostWithoutAnAnswerShowsTheQuestionAgainWithAnError(): void
    {
        $session = $this->createMock(SessionInterface::class);
        $session->expects($this->never())->method('set');
        $renderer = $this->createMock(TemplateRendererInterface::class);
        $renderer->expects($this->once())->method('render')->willReturn('<html>error</html>');

        $response = $this->createHandler($renderer)->handle(
            $this->createRequest('POST', ['userType' => ''], session: $session)
        );

        $this->assertInstanceOf(HtmlResponse::class, $response);
        $this->assertArrayHasKey('isEmpty', $this->form->get('userType')->getMessages());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function userTypeProvider(): array
    {
        return [
            'lay'          => ['lay'],
            'professional' => ['professional'],
        ];
    }

    #[DataProvider('userTypeProvider')]
    public function testPostKeepsTheAnswerInTheSessionAndContinuesOnboarding(string $userType): void
    {
        $session = $this->createMock(SessionInterface::class);
        $session->expects($this->once())
            ->method('set')
            ->with('onelogin_onboarding', ['userType' => $userType, 'hasExistingAccount' => null, 'keepExistingAccount' => null]);

        $response = $this->createHandler()->handle(
            $this->createRequest('POST', ['userType' => $userType], session: $session)
        );

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame('/existing-account', $response->getHeaderLine('Location'));
    }
}
