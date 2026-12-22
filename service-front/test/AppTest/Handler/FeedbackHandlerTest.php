<?php

declare(strict_types=1);

namespace AppTest\Handler;

use App\Handler\FeedbackHandler;
use App\Service\Date\DateService;
use App\Service\Feedback\FeedbackService;
use App\Service\Feedback\FeedbackValidationException;
use DateTime;
use Laminas\Diactoros\Response\HtmlResponse;
use Laminas\Diactoros\Response\RedirectResponse;
use Laminas\Diactoros\ServerRequest;
use Laminas\Form\FormElementManager;
use Laminas\Form\FormInterface;
use Mezzio\Session\SessionInterface;
use App\Middleware\CsrfValidationMiddleware;
use Mezzio\Session\SessionMiddleware;
use Mezzio\Template\TemplateRendererInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

final class FeedbackHandlerTest extends TestCase
{
    private DateService&MockObject $dateService;
    private SessionInterface&MockObject $session;

    /** @var array<string, mixed> */
    private array $originalServer = [];

    protected function setUp(): void
    {
        $this->dateService = $this->createMock(DateService::class);
        $this->session = $this->createMock(SessionInterface::class);

        $this->originalServer = $_SERVER;
    }

    private function createHandler(
        TemplateRendererInterface $renderer,
        FormInterface $form,
        FeedbackService $feedbackService,
        LoggerInterface $logger,
    ): FeedbackHandler {
        $formElementManager = $this->createStub(FormElementManager::class);
        $formElementManager
            ->method('get')
            ->willReturnCallback(function (string $name) use ($form): FormInterface {
                $this->assertSame('App\Form\General\FeedbackForm', $name);
                return $form;
            });

        return new FeedbackHandler(
            $renderer,
            $formElementManager,
            $feedbackService,
            $logger,
            $this->dateService,
        );
    }

    protected function tearDown(): void
    {
        $_SERVER = $this->originalServer;
    }

    private function createRequest(
        string $method = 'GET',
        array $body = [],
        array $headers = [],
    ): ServerRequest {
        $request = (new ServerRequest())
            ->withMethod($method)
            ->withAttribute(SessionMiddleware::SESSION_ATTRIBUTE, $this->session)
            ->withAttribute(CsrfValidationMiddleware::TOKEN_ATTRIBUTE, 'a-real-token');

        foreach ($headers as $name => $value) {
            $request = $request->withHeader($name, $value);
        }

        if ($method === 'POST') {
            $request = $request->withParsedBody($body);
        }

        return $request;
    }

    public function testGetStoresGeneratedTimeAndRefererAndRendersForm(): void
    {
        $renderer = $this->createMock(TemplateRendererInterface::class);
        $form = $this->createStub(FormInterface::class);
        $feedbackService = $this->createStub(FeedbackService::class);
        $logger = $this->createStub(LoggerInterface::class);
        $handler = $this->createHandler($renderer, $form, $feedbackService, $logger);
        $now = new DateTime('2026-07-03 12:00:00');
        $calls = [];

        $this->dateService->expects($this->once())->method('getNow')->willReturn($now);
        $this->session
            ->expects($this->exactly(2))
            ->method('set')
            ->willReturnCallback(function (string $key, mixed $value) use (&$calls): void {
                $calls[$key] = $value;
            });

        $renderer
            ->expects($this->once())
            ->method('render')
            ->with(
                'application/general/feedback/index.twig',
                $this->callback(
                    function (array $params) use ($form): bool {
                        $this->assertSame($form, $params['form']);
                        $this->assertSame('a-real-token', $params['csrfToken']);
                        return true;
                    }
                )
            )
            ->willReturn('<html>feedback form</html>');

        $response = $handler->handle($this->createRequest(
            headers: ['Referer' => 'https://example.org/user/dashboard?page=2']
        ));

        $this->assertInstanceOf(HtmlResponse::class, $response);
        $this->assertSame($now->getTimestamp(), $calls['feedback_form_generated_time']);
        $this->assertSame('/user/dashboard', $calls['feedback_from_page']);
    }

    public function testPostValidFormRedirectsToThanksPage(): void
    {
        $renderer = $this->createStub(TemplateRendererInterface::class);
        $form = $this->createMock(FormInterface::class);
        $feedbackService = $this->createMock(FeedbackService::class);
        $logger = $this->createStub(LoggerInterface::class);
        $handler = $this->createHandler($renderer, $form, $feedbackService, $logger);
        $now = new DateTime('2026-07-03 12:00:05');
        $_SERVER['HTTP_USER_AGENT'] = 'CLI Test Agent';

        $this->session->method('get')->willReturnCallback(
            fn(string $key): mixed => match ($key) {
                'feedback_form_generated_time' => $now->getTimestamp() - 5,
                'feedback_from_page' => null,
                default => null,
            }
        );
        $this->session->expects($this->once())->method('unset')->with('feedback_form_generated_time');

        $this->dateService->expects($this->once())->method('getNow')->willReturn($now);
        $form->expects($this->once())->method('setData')->with(['details' => 'Helpful']);
        $form->expects($this->once())->method('isValid')->willReturn(true);
        $form->expects($this->once())->method('getData')->willReturn(['details' => 'Helpful']);

        $feedbackService
            ->expects($this->once())
            ->method('add')
            ->with([
                'details' => 'Helpful',
                'agent' => 'CLI Test Agent',
                'fromPage' => 'Unknown',
            ]);

        $response = $handler->handle($this->createRequest('POST', ['details' => 'Helpful']));

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame('/feedback-thanks', $response->getHeaderLine('Location'));
    }

    public function testPostTooQuicklyRendersFormWithError(): void
    {
        $renderer = $this->createMock(TemplateRendererInterface::class);
        $form = $this->createMock(FormInterface::class);
        $feedbackService = $this->createStub(FeedbackService::class);
        $logger = $this->createMock(LoggerInterface::class);
        $handler = $this->createHandler($renderer, $form, $feedbackService, $logger);
        $now = new DateTime('2026-07-03 12:00:02');

        $this->session->expects($this->atLeastOnce())->method('get')->with('feedback_form_generated_time')->willReturn($now->getTimestamp() - 1);
        $this->session->expects($this->once())->method('unset')->with('feedback_form_generated_time');

        $this->dateService->expects($this->once())->method('getNow')->willReturn($now);
        $form->expects($this->once())->method('setData')->with(['details' => 'Helpful']);
        $form->expects($this->never())->method('isValid');

        $logger
            ->expects($this->once())
            ->method('error')
            ->with('Feedback form submitted too quickly, possible bot submission');

        $renderer
            ->expects($this->once())
            ->method('render')
            ->with(
                'application/general/feedback/index.twig',
                $this->callback(function (array $params) use ($form): bool {
                    $this->assertSame($form, $params['form']);
                    $this->assertSame('An error occurred while submitting feedback. Please try again.', $params['error']);
                    return true;
                })
            )
            ->willReturn('<html>too quick</html>');

        $response = $handler->handle($this->createRequest('POST', ['details' => 'Helpful']));

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testPostInvalidFormRendersFormWithValidationErrors(): void
    {
        $renderer = $this->createMock(TemplateRendererInterface::class);
        $form = $this->createMock(FormInterface::class);
        $feedbackService = $this->createMock(FeedbackService::class);
        $logger = $this->createStub(LoggerInterface::class);
        $handler = $this->createHandler($renderer, $form, $feedbackService, $logger);
        $now = new DateTime('2026-07-03 12:00:05');

        $this->session->expects($this->atLeastOnce())->method('get')->with('feedback_form_generated_time')->willReturn($now->getTimestamp() - 5);
        $this->session->expects($this->once())->method('unset')->with('feedback_form_generated_time');

        $this->dateService->expects($this->once())->method('getNow')->willReturn($now);
        $form->expects($this->once())->method('setData')->with(['details' => '']);
        $form->expects($this->once())->method('isValid')->willReturn(false);

        $feedbackService->expects($this->never())->method('add');

        $renderer
            ->expects($this->once())
            ->method('render')
            ->with(
                'application/general/feedback/index.twig',
                $this->callback(fn(array $params): bool => $params['form'] === $form && !isset($params['error']))
            )
            ->willReturn('<html>invalid form</html>');

        $response = $handler->handle($this->createRequest('POST', ['details' => '']));

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testPostValidationExceptionRendersFormWithErrorMessage(): void
    {
        $renderer = $this->createMock(TemplateRendererInterface::class);
        $form = $this->createMock(FormInterface::class);
        $feedbackService = $this->createMock(FeedbackService::class);
        $logger = $this->createStub(LoggerInterface::class);
        $handler = $this->createHandler($renderer, $form, $feedbackService, $logger);
        $now = new DateTime('2026-07-03 12:00:05');

        $this->session->method('get')->willReturnCallback(
            fn(string $key): mixed => match ($key) {
                'feedback_form_generated_time' => $now->getTimestamp() - 5,
                'feedback_from_page' => '/user/dashboard',
                default => null,
            }
        );
        $this->session->expects($this->once())->method('unset')->with('feedback_form_generated_time');

        $this->dateService->expects($this->once())->method('getNow')->willReturn($now);
        $form->method('setData');
        $form->expects($this->once())->method('isValid')->willReturn(true);
        $form->expects($this->once())->method('getData')->willReturn(['details' => 'Helpful']);

        $feedbackService
            ->expects($this->once())
            ->method('add')
            ->willThrowException(new FeedbackValidationException('Please enter more detail'));

        $renderer
            ->expects($this->once())
            ->method('render')
            ->with(
                'application/general/feedback/index.twig',
                $this->callback(function (array $params): bool {
                    $this->assertSame('Please enter more detail', $params['error']);
                    return true;
                })
            )
            ->willReturn('<html>validation error</html>');

        $response = $handler->handle($this->createRequest('POST', ['details' => 'Helpful']));

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testPostGenericExceptionRendersFormWithGenericError(): void
    {
        $renderer = $this->createMock(TemplateRendererInterface::class);
        $form = $this->createMock(FormInterface::class);
        $feedbackService = $this->createMock(FeedbackService::class);
        $logger = $this->createMock(LoggerInterface::class);
        $handler = $this->createHandler($renderer, $form, $feedbackService, $logger);
        $now = new DateTime('2026-07-03 12:00:05');
        $exception = new RuntimeException('API unavailable');

        $this->session->method('get')->willReturnCallback(
            fn(string $key): mixed => match ($key) {
                'feedback_form_generated_time' => $now->getTimestamp() - 5,
                'feedback_from_page' => '/user/dashboard',
                default => null,
            }
        );
        $this->session->expects($this->once())->method('unset')->with('feedback_form_generated_time');

        $this->dateService->expects($this->once())->method('getNow')->willReturn($now);
        $form->method('setData');
        $form->expects($this->once())->method('isValid')->willReturn(true);
        $form->expects($this->once())->method('getData')->willReturn(['details' => 'Helpful']);

        $feedbackService
            ->expects($this->once())
            ->method('add')
            ->willThrowException($exception);

        $logger
            ->expects($this->once())
            ->method('error')
            ->with(
                'API exception while adding feedback from Feedback service',
                ['exception' => $exception]
            );

        $renderer
            ->expects($this->once())
            ->method('render')
            ->with(
                'application/general/feedback/index.twig',
                $this->callback(function (array $params): bool {
                    $this->assertSame('An error occurred while submitting feedback', $params['error']);
                    return true;
                })
            )
            ->willReturn('<html>generic error</html>');

        $response = $handler->handle($this->createRequest('POST', ['details' => 'Helpful']));

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }
}
