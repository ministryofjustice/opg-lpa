<?php

declare(strict_types=1);

namespace App\Handler;

use App\Form\SharedSpace\InviteMemberForm;
use App\Handler\Traits\CommonTemplateVariablesTrait;
use App\Middleware\RequestAttribute;
use App\Service\SharedSpace\SharedSpaceService;
use App\View\Twig\FlashMessenger;
use Fig\Http\Message\RequestMethodInterface;
use Laminas\Diactoros\Response\HtmlResponse;
use Laminas\Diactoros\Response\RedirectResponse;
use Laminas\Form\Element\Checkbox;
use Laminas\Form\FormElementManager;
use Laminas\Form\FormInterface;
use Mezzio\Flash\FlashMessageMiddleware;
use Mezzio\Flash\FlashMessagesInterface;
use Mezzio\Template\TemplateRendererInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use MakeShared\DataModel\User\User;
use Throwable;

class InviteMemberHandler implements RequestHandlerInterface
{
    use CommonTemplateVariablesTrait;

    public function __construct(
        private readonly TemplateRendererInterface $renderer,
        private readonly FormElementManager $formElementManager,
        private readonly SharedSpaceService $sharedSpaceService,
    ) {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        /** @var InviteMemberForm $form */
        $form = $this->formElementManager->get(InviteMemberForm::class);
        $error = null;

        if ($request->getMethod() === RequestMethodInterface::METHOD_POST) {
            $postData = $request->getParsedBody() ?? [];
            if (!is_array($postData)) {
                $postData = [];
            }

            $form->setData($postData);

            /** @var User|null $userDetails */
            $userDetails = $request->getAttribute(RequestAttribute::USER_DETAILS);

            if ($form->isValid()) {
                /** @var Checkbox */
                $permissions = $form->get('permissions');
                $formData = $form->getData(FormInterface::VALUES_AS_ARRAY);

                try {
                    $ok = $this->sharedSpaceService->invite(
                        $userDetails,
                        $formData['firstName'],
                        $formData['lastName'],
                        $formData['email'],
                        $permissions->isChecked(),
                    );

                    if ($ok) {
                        /** @var FlashMessagesInterface $flash */
                        $flash = $request->getAttribute(FlashMessageMiddleware::FLASH_ATTRIBUTE);
                        $flash->flash(FlashMessenger::SUCCESS, [
                            'An invite has been sent to ' . $form->get('firstName')->getValue() . ' ' . $form->get('lastName')->getValue() . '.',
                        ]);

                        return new RedirectResponse('/shared-space');
                    }
                } catch (Throwable $e) {
                    match ($e->getMessage()) {
                        'user-already-in-shared-space' => $form->setMessages(['email' => ['Email address belongs to an active member of this shared space -– enter a different email address']]),
                        'invite-already-exists' => $form->setMessages(['email' => ['Email address is for a pending member of this shared space – enter a different one or cancel the previous invite']]),
                        default => $error = 'An error occurred while sending the invitation. Please try again later.',
                    };
                }
            }
        }

        return new HtmlResponse($this->renderer->render(
            'application/authenticated/shared-space/invite.twig',
            array_merge(
                $this->getTemplateVariables($request),
                [
                    'form' => $form,
                    'error' => $error,
                ],
            ),
        ));
    }
}
