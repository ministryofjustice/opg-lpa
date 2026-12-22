<?php

declare(strict_types=1);

namespace AppTest\Handler\Lpa\PeopleToNotify;

use App\Handler\Lpa\PeopleToNotify\PeopleToNotifyHandler;
use App\Middleware\CsrfValidationMiddleware;
use App\Middleware\RequestAttribute;
use App\Model\FormFlowChecker;
use App\Service\Lpa\Application as LpaApplicationService;
use App\Service\Lpa\Metadata;
use Laminas\Diactoros\Response\HtmlResponse;
use Laminas\Diactoros\Response\RedirectResponse;
use Laminas\Diactoros\ServerRequest;
use Laminas\Form\FormElementManager;
use MakeShared\DataModel\Common\Address;
use MakeShared\DataModel\Common\Name;
use MakeShared\DataModel\Lpa\Document\Document;
use MakeShared\DataModel\Lpa\Document\NotifiedPerson;
use MakeShared\DataModel\Lpa\Lpa;
use Mezzio\Helper\UrlHelper;
use Mezzio\Template\TemplateRendererInterface;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

final class PeopleToNotifyHandlerTest extends TestCase
{
    private const string IF_MATCH_VALUE = '5';

    private TemplateRendererInterface&Stub $renderer;
    private FormElementManager&Stub $formElementManager;
    private UrlHelper&Stub $urlHelper;
    private Metadata&Stub $metadata;
    private PeopleToNotifyHandler $handler;

    protected function setUp(): void
    {
        $this->renderer = $this->createStub(TemplateRendererInterface::class);
        $this->formElementManager = $this->createStub(FormElementManager::class);
        $this->urlHelper = $this->createStub(UrlHelper::class);
        $this->metadata = $this->createStub(Metadata::class);

        $this->handler = $this->createHandler($this->metadata);
    }

    private function createHandler(Metadata $metadata): PeopleToNotifyHandler
    {
        return new PeopleToNotifyHandler(
            $this->renderer,
            $this->formElementManager,
            $this->createStub(LpaApplicationService::class),
            $this->urlHelper,
            $metadata,
        );
    }

    private function createLpa(int $numPeople = 0): Lpa
    {
        $lpa = new Lpa();
        $lpa->id = 91333263035;
        $lpa->document = new Document();
        $lpa->document->primaryAttorneys = [];
        $lpa->document->replacementAttorneys = [];
        $lpa->document->peopleToNotify = [];

        for ($i = 0; $i < $numPeople; $i++) {
            $np = new NotifiedPerson();
            $np->id = $i + 1;
            $np->name = new Name(['title' => 'Mr', 'first' => 'Person' . $i, 'last' => 'Notify']);
            $np->address = new Address(['address1' => $i . ' Road', 'postcode' => 'AB1 2CD']);
            $lpa->document->peopleToNotify[] = $np;
        }

        return $lpa;
    }

    private function createRequest(string $method, Lpa $lpa, array $postData = []): ServerRequest
    {
        $flowChecker = $this->createStub(FormFlowChecker::class);
        $flowChecker->method('nextRoute')->willReturn('lpa/instructions');
        $flowChecker->method('getRouteOptions')->willReturn([]);

        $request = (new ServerRequest())
            ->withMethod($method)
            ->withAttribute(RequestAttribute::LPA, $lpa)
            ->withAttribute(RequestAttribute::FLOW_CHECKER, $flowChecker)
            ->withAttribute(RequestAttribute::CURRENT_ROUTE_NAME, 'lpa/people-to-notify')
            ->withAttribute(CsrfValidationMiddleware::TOKEN_ATTRIBUTE, 'test-token');

        if ($method === 'POST') {
            $request = $request->withParsedBody($postData);
        }

        return $request;
    }

    public function testGetRendersNoPeopleToNotify(): void
    {
        $lpa = $this->createLpa(0);

        $form = $this->createStub(\Laminas\Form\FormInterface::class);
        $this->formElementManager->method('get')->willReturn($form);
        $this->urlHelper->method('generate')->willReturn('/lpa/91333263035/people-to-notify/add');
        $this->renderer->method('render')->willReturn('<html>index</html>');

        $response = $this->handler->handle($this->createRequest('GET', $lpa));

        $this->assertInstanceOf(HtmlResponse::class, $response);
        $this->assertSame(200, $response->getStatusCode());
    }

    public function testGetRendersWithMultiplePeople(): void
    {
        $lpa = $this->createLpa(3);

        $form = $this->createStub(\Laminas\Form\FormInterface::class);
        $this->formElementManager->method('get')->willReturn($form);
        $this->urlHelper->method('generate')->willReturn('/some-url');
        $this->renderer->method('render')->willReturn('<html>index</html>');

        $response = $this->handler->handle($this->createRequest('GET', $lpa));

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testPostValidSetsMetadataAndRedirects(): void
    {
        $lpa = $this->createLpa(1);

        $form = $this->createStub(\Laminas\Form\FormInterface::class);
        $form->method('isValid')->willReturn(true);
        $this->formElementManager->method('get')->willReturn($form);
        $metadata = $this->createMock(Metadata::class);
        $metadata->expects($this->once())->method('setPeopleToNotifyConfirmed');
        $handler = $this->createHandler($metadata);
        $this->urlHelper->method('generate')->willReturn('/lpa/91333263035/instructions');

        $response = $handler->handle($this->createRequest('POST', $lpa, ['submit' => 'Save and continue', 'version' => self::IF_MATCH_VALUE]));

        $this->assertInstanceOf(RedirectResponse::class, $response);
    }

    public function testPostInvalidRendersForm(): void
    {
        $lpa = $this->createLpa(1);

        $form = $this->createStub(\Laminas\Form\FormInterface::class);
        $form->method('isValid')->willReturn(false);
        $this->formElementManager->method('get')->willReturn($form);
        $this->urlHelper->method('generate')->willReturn('/some-url');
        $this->renderer->method('render')->willReturn('<html>index</html>');

        $response = $this->handler->handle($this->createRequest('POST', $lpa, ['version' => self::IF_MATCH_VALUE]));

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }
}
