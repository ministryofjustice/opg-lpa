<?php

declare(strict_types=1);

namespace App\Handler;

use App\Handler\Traits\CommonTemplateVariablesTrait;
use Laminas\Diactoros\Response\HtmlResponse;
use Mezzio\Template\TemplateRendererInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

class HomeHandler implements RequestHandlerInterface
{
    use CommonTemplateVariablesTrait;

    public function __construct(
        private readonly TemplateRendererInterface $renderer,
    ) {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $html = $this->renderer->render(
            'application/general/home/index.twig',
            array_merge($this->getTemplateVariables($request), [
                'pageTitle' => 'Make a lasting power of attorney',
                'isTimeout' => $request->getAttribute('state') === 'timeout',
                'isInternalSystemError' => $request->getAttribute('state') === 'internal-system-error',
            ])
        );

        return new HtmlResponse($html);
    }
}
