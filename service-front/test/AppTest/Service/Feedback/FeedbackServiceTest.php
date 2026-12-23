<?php

declare(strict_types=1);

namespace AppTest\Service\Feedback;

use App\Service\ApiClient\Client as ApiClient;
use App\Service\ApiClient\Exception\ApiException;
use App\Service\Feedback\FeedbackService;
use App\Service\Feedback\FeedbackValidationException;
use App\Service\Mail\MailParameters;
use App\Service\Mail\Transport\MailTransportInterface;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamInterface;
use Psr\Log\LoggerInterface;

final class FeedbackServiceTest extends TestCase
{
    private ApiClient&Stub $apiClient;
    private LoggerInterface&Stub $logger;

    protected function setUp(): void
    {
        $this->apiClient = $this->createStub(ApiClient::class);
        $this->logger = $this->createStub(LoggerInterface::class);
    }

    public function testAddCallsApiClientHttpPost(): void
    {
        $data = ['rating' => 5, 'details' => 'Very helpful'];

        $apiClient = $this->createMock(ApiClient::class);
        $apiClient->expects($this->once())
            ->method('httpPost')
            ->with('/user-feedback', $data);

        $this->createService(apiClient: $apiClient)->add($data);
    }

    public function testAddWithBadRequestThrowsFeedbackValidationException(): void
    {
        $exception = $this->makeApiException(400, 'invalid feedback');

        $this->apiClient->method('httpPost')->willThrowException($exception);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())
            ->method('warning')
            ->with(
                'Failed to send feedback data to the API',
                $this->callback(function (array $context) use ($exception): bool {
                    $this->assertSame(400, $context['status']);
                    $this->assertSame($exception, $context['exception']);
                    return true;
                })
            );

        $this->expectException(FeedbackValidationException::class);
        $this->expectExceptionMessage('invalid feedback');

        $this->createService(logger: $logger)->add(['details' => 'Invalid']);
    }

    public function testAddWithNonValidationApiExceptionRethrowsApiException(): void
    {
        $exception = $this->makeApiException(500, 'server error');

        $this->apiClient->method('httpPost')->willThrowException($exception);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())
            ->method('warning')
            ->with(
                'Failed to send feedback data to the API',
                $this->callback(function (array $context) use ($exception): bool {
                    $this->assertSame(500, $context['status']);
                    $this->assertSame($exception, $context['exception']);
                    return true;
                })
            );

        try {
            $this->createService(logger: $logger)->add(['details' => 'Invalid']);
            $this->fail('Expected ApiException to be thrown');
        } catch (ApiException $caught) {
            $this->assertSame($exception, $caught);
        }
    }

    public function testAddWithMailTransportSendsMailWhenConfigured(): void
    {
        $data = [
            'rating' => 5,
            'details' => 'Very helpful',
            'email' => 'person@example.com',
            'phone' => '01234 567890',
            'fromPage' => '/contact',
            'agent' => 'Firefox',
        ];

        $apiClient = $this->createMock(ApiClient::class);
        $mailTransport = $this->createMock(MailTransportInterface::class);
        $apiClient->expects($this->once())
            ->method('httpPost')
            ->with('/user-feedback', $data);
        $mailTransport->expects($this->once())
            ->method('send')
            ->with($this->callback(function (MailParameters $mailParameters) use ($data): bool {
                $templateData = $mailParameters->getData();

                return $mailParameters->getToAddresses() === ['feedback@example.com']
                    && $mailParameters->getTemplateRef() === FeedbackService::EMAIL_FEEDBACK
                    && $templateData['rating'] === $data['rating']
                    && $templateData['details'] === $data['details']
                    && $templateData['email'] === $data['email']
                    && $templateData['phone'] === $data['phone']
                    && $templateData['fromPage'] === $data['fromPage']
                    && $templateData['agent'] === $data['agent']
                    && is_string($templateData['currentDateTime'])
                    && $templateData['currentDateTime'] !== '';
            }));

        $this->createService($mailTransport, 'feedback@example.com', $apiClient)->add($data);
    }

    public function testAddWithMailTransportDoesNotSendWhenRecipientIsEmpty(): void
    {
        $data = ['email' => 'person@example.com'];

        $apiClient = $this->createMock(ApiClient::class);
        $mailTransport = $this->createMock(MailTransportInterface::class);
        $apiClient->expects($this->once())
            ->method('httpPost')
            ->with('/user-feedback', $data);
        $mailTransport->expects($this->never())->method('send');

        $this->createService($mailTransport, '', $apiClient)->add($data);
    }

    private function createService(
        ?MailTransportInterface $mailTransport = null,
        string $sendFeedbackEmailTo = '',
        ?ApiClient $apiClient = null,
        ?LoggerInterface $logger = null
    ): FeedbackService {
        return new FeedbackService(
            $apiClient ?? $this->apiClient,
            $logger ?? $this->logger,
            $mailTransport,
            $sendFeedbackEmailTo,
        );
    }

    private function makeApiException(int $statusCode, string $message): ApiException
    {
        $stream = $this->createStub(StreamInterface::class);
        $stream->method('__toString')->willReturn('{"detail":"' . $message . '"}');

        $response = $this->createStub(ResponseInterface::class);
        $response->method('getStatusCode')->willReturn($statusCode);
        $response->method('getBody')->willReturn($stream);

        return new ApiException($response, $message);
    }
}
