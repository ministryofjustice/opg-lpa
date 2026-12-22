<?php

declare(strict_types=1);

namespace AppTest\Service\Mail\Transport;

use Alphagov\Notifications\Client as NotifyClient;
use Alphagov\Notifications\Exception\NotifyException;
use App\Service\Mail\Exception\InvalidArgumentException;
use App\Service\Mail\MailParameters;
use App\Service\Mail\Transport\NotifyMailTransport;
use App\Service\UserDetails;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

final class NotifyMailTransportTest extends TestCase
{
    private const FEEDBACK_TEMPLATE_ID = '3fb12879-7665-4ffe-a76f-ed90cde7a35d';
    private const PASSWORD_RESET_TEMPLATE_ID = 'a4f2c358-0484-431f-8148-6d1280d79f44';

    private NotifyClient&MockObject $client;
    private LoggerInterface&MockObject $logger;

    protected function setUp(): void
    {
        $this->client = $this->createMock(NotifyClient::class);
        $this->logger = $this->createMock(LoggerInterface::class);
    }

    public function testSendSendsEachRecipientUsingMappedTemplate(): void
    {
        $transport = $this->createTransport();
        $mailParameters = new MailParameters(
            ['one@example.com', 'two@example.com'],
            UserDetails::EMAIL_PASSWORD_RESET,
            ['token' => 'abc123']
        );

        $calls = [];

        $this->client->expects($this->exactly(2))
            ->method('sendEmail')
            ->willReturnCallback(function (string $toAddress, string $templateId, array $data) use (&$calls): void {
                $calls[] = [$toAddress, $templateId, $data];
            });

        $transport->send($mailParameters);

        $this->assertSame(
            [
                ['one@example.com', self::PASSWORD_RESET_TEMPLATE_ID, ['token' => 'abc123']],
                ['two@example.com', self::PASSWORD_RESET_TEMPLATE_ID, ['token' => 'abc123']],
            ],
            $calls
        );
    }

    public function testShippedMapResolvesEveryTemplateConstant(): void
    {
        $templateRefs = [
            UserDetails::EMAIL_PASSWORD_RESET,
            UserDetails::EMAIL_PASSWORD_RESET_NO_ACCOUNT,
            UserDetails::EMAIL_ACCOUNT_HAS_NO_PASSWORD,
        ];

        $notifyIds = [];
        $this->client->method('sendEmail')->willReturnCallback(
            function (string $to, string $templateId) use (&$notifyIds): array {
                $notifyIds[] = $templateId;
                return [];
            }
        );

        $transport = $this->createTransport();

        foreach ($templateRefs as $templateRef) {
            $transport->send(new MailParameters('someone@example.com', $templateRef, []));
        }

        $this->assertCount(count($templateRefs), $notifyIds);
        $this->assertCount(count($templateRefs), array_unique($notifyIds));
    }

    public function testPasswordResetNoAccountUsesTheOneLoginTemplate(): void
    {
        $this->client
            ->expects($this->once())
            ->method('sendEmail')
            ->with('someone@example.com', '255e40d8-f51c-48f0-8e3d-d2e790d8d6d2', [])
            ->willReturn([]);

        $transport = $this->createTransport();
        $transport->send(new MailParameters('someone@example.com', UserDetails::EMAIL_PASSWORD_RESET_NO_ACCOUNT, []));
    }

    public function testSendThrowsWhenTemplateReferenceIsUnknown(): void
    {
        $transport = $this->createTransport();

        $this->client->expects($this->never())->method('sendEmail');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Could not find Notify template for template reference unknown-template');

        $transport->send(new MailParameters('person@example.com', 'unknown-template', []));
    }

    public function testSendLogsAndWrapsNotifyFailures(): void
    {
        $transport = $this->createTransport();
        $exception = new NotifyException('Notify is unavailable');

        $this->client->expects($this->once())
            ->method('sendEmail')
            ->willThrowException($exception);
        $this->logger->expects($this->once())
            ->method('error')
            ->with(
                'Failed sending email via Notify',
                $this->callback(
                    function (array $context) use ($exception): bool {
                        $this->assertSame(500, $context['status']);
                        $this->assertSame($exception, $context['exception']);
                        return true;
                    }
                )
            );

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Notify is unavailable');

        $transport->send(new MailParameters('person@example.com', UserDetails::EMAIL_PASSWORD_RESET, ['token' => 'abc123']));
    }

    public function testHealthcheckReturnsPassingResultWhenSmokeTestSucceeds(): void
    {
        $transport = $this->createTransport('smoke@example.com');

        $this->client->expects($this->once())
            ->method('sendEmail')
            ->with(
                'smoke@example.com',
                self::FEEDBACK_TEMPLATE_ID,
                $this->callback(static function (array $data): bool {
                    self::assertSame('smoke@example.com', $data['email']);
                    self::assertSame('', $data['rating']);
                    self::assertSame('', $data['details']);
                    self::assertSame('', $data['currentDateTime']);
                    return true;
                })
            );
        $this->logger->expects($this->never())->method('error');

        $this->assertSame(
            [
                'ok' => true,
                'details' => ['smokeTestEmailAddress' => 'smoke@example.com'],
            ],
            $transport->healthcheck()
        );
    }

    public function testHealthcheckLogsFailureAndReturnsFailingResult(): void
    {
        $transport = $this->createTransport('smoke@example.com');
        $exception = new NotifyException('boom');

        $this->client->expects($this->once())
            ->method('sendEmail')
            ->willThrowException($exception);
        $this->logger->expects($this->once())
            ->method('error')
            ->with(
                'Healthcheck on Notify failed',
                $this->callback(
                    function (array $context) use ($exception): bool {
                        $this->assertSame(500, $context['status']);
                        $this->assertSame($exception, $context['exception']);
                        return true;
                    }
                )
            );

        $this->assertSame(
            [
                'ok' => false,
                'details' => [
                    'smokeTestEmailAddress' => 'smoke@example.com',
                    'exception' => 'Unable to send email to smoke test address',
                ],
            ],
            $transport->healthcheck()
        );
    }

    private function createTransport(?string $smokeTestEmailAddress = null): NotifyMailTransport
    {
        return new NotifyMailTransport($this->client, $smokeTestEmailAddress, $this->logger);
    }
}
