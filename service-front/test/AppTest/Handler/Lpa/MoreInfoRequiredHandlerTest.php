<?php

declare(strict_types=1);

namespace AppTest\Handler\Lpa;

use App\Handler\Lpa\MoreInfoRequiredHandler;
use App\Middleware\RequestAttribute;
use Laminas\Diactoros\Response\HtmlResponse;
use Laminas\Diactoros\ServerRequest;
use MakeShared\DataModel\Lpa\Lpa;
use MakeShared\DataModel\User\User;
use Mezzio\Template\TemplateRendererInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class MoreInfoRequiredHandlerTest extends TestCase
{
    private TemplateRendererInterface&MockObject $renderer;
    private MoreInfoRequiredHandler $handler;

    protected function setUp(): void
    {
        $this->renderer = $this->createMock(TemplateRendererInterface::class);

        $this->handler = new MoreInfoRequiredHandler(
            $this->renderer,
        );
    }

    private function createLpa(int $id = 91333263035): Lpa
    {
        $lpa = new Lpa();
        $lpa->id = $id;

        return $lpa;
    }

    private function createRequest(?Lpa $lpa = null): ServerRequest
    {
        $lpa = $lpa ?? $this->createLpa();

        $user = new User();

        return (new ServerRequest())
            ->withAttribute(RequestAttribute::LPA, $lpa)
            ->withAttribute(RequestAttribute::USER_DETAILS, $user)
            ->withAttribute('secondsUntilSessionExpires', 3600)
            ->withAttribute(RequestAttribute::CURRENT_ROUTE_NAME, 'lpa/more-info-required');
    }

    public function testHandleRendersTemplateWithLpaId(): void
    {
        $lpa = $this->createLpa(12345678901);

        $this->renderer
            ->expects($this->once())
            ->method('render')
            ->with(
                'application/more-info-required/index.twig',
                $this->callback(function (array $params) use ($lpa): bool {
                    $this->assertSame($lpa->id, $params['lpaId']);
                    $this->assertArrayHasKey('signedInUser', $params);
                    $this->assertArrayHasKey('secondsUntilSessionExpires', $params);
                    $this->assertArrayHasKey('lpa', $params);
                    $this->assertArrayHasKey('currentRouteName', $params);
                    return true;
                })
            )
            ->willReturn('more info required page');

        $response = $this->handler->handle($this->createRequest($lpa));

        $this->assertInstanceOf(HtmlResponse::class, $response);
        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('more info required page', (string) $response->getBody());
    }

    public function testHandleIncludesCommonTemplateVariables(): void
    {
        $lpa = $this->createLpa();
        $user = new User();

        $request = (new ServerRequest())
            ->withAttribute(RequestAttribute::LPA, $lpa)
            ->withAttribute(RequestAttribute::USER_DETAILS, $user)
            ->withAttribute('secondsUntilSessionExpires', 1800)
            ->withAttribute(RequestAttribute::CURRENT_ROUTE_NAME, 'lpa/more-info-required');

        $this->renderer
            ->expects($this->once())
            ->method('render')
            ->with(
                'application/more-info-required/index.twig',
                $this->callback(function (array $params) use ($lpa, $user): bool {
                    $this->assertSame($user, $params['signedInUser']);
                    $this->assertSame(1800, $params['secondsUntilSessionExpires']);
                    $this->assertSame($lpa, $params['lpa']);
                    $this->assertSame('lpa/more-info-required', $params['currentRouteName']);
                    $this->assertSame($lpa->id, $params['lpaId']);
                    return true;
                })
            )
            ->willReturn('rendered');

        $response = $this->handler->handle($request);

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }
}
