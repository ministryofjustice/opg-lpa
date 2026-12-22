<?php

declare(strict_types=1);

namespace AppTest\View\Twig;

use App\Form\Error\FormLinkedErrors;
use App\Model\FlashMessagesHolder;
use App\Model\FormFlowChecker;
use App\Model\Service\Authentication\Identity\User;
use App\Model\Service\Session\PersistentSessionDetails;
use App\Model\UserDetailsHolder;
use App\Service\AccordionService;
use App\Service\OneLogin\OneLoginSessionManager;
use App\Service\OneLogin\SignedOutSubjects;
use App\Service\SystemMessage;
use App\Storage\MezzioSessionStorage;
use App\View\Twig\LegacyCompatExtension;
use DateTime;
use Laminas\Form\Element;
use Laminas\Form\Element\Checkbox;
use Laminas\Form\Element\MultiCheckbox;
use Laminas\Form\Element\Radio;
use Laminas\Form\Fieldset;
use Laminas\Form\Form;
use MakeShared\DataModel\Lpa\Lpa;
use Mezzio\Helper\UrlHelper;
use Mezzio\Session\SessionInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Twig\Environment;

final class LegacyCompatExtensionTest extends TestCase
{
    private LegacyCompatExtension $extension;
    private UrlHelper&Stub $urlHelper;
    private MezzioSessionStorage&Stub $sessionStorage;
    private FormLinkedErrors&Stub $formLinkedErrors;
    private AccordionService&Stub $accordionService;
    private UserDetailsHolder&Stub $userDetailsHolder;
    private FlashMessagesHolder&Stub $flashMessagesHolder;
    private SystemMessage&Stub $systemMessage;
    private string|false $sharedSpacesEnabled;

    protected function setUp(): void
    {
        $this->sharedSpacesEnabled = getenv('SHARED_SPACES_ENABLED');

        $this->urlHelper           = $this->createStub(UrlHelper::class);
        $this->sessionStorage      = $this->createStub(MezzioSessionStorage::class);
        $this->formLinkedErrors    = $this->createStub(FormLinkedErrors::class);
        $this->accordionService    = $this->createStub(AccordionService::class);
        $this->userDetailsHolder   = $this->createStub(UserDetailsHolder::class);
        $this->flashMessagesHolder = $this->createStub(FlashMessagesHolder::class);
        $this->systemMessage       = $this->createStub(SystemMessage::class);

        $this->extension = new LegacyCompatExtension(
            ['version' => ['cache' => '', 'tag' => 'dev']],
            $this->formLinkedErrors,
            new PersistentSessionDetails(),
            $this->accordionService,
            $this->sessionStorage,
            $this->userDetailsHolder,
            $this->urlHelper,
            $this->flashMessagesHolder,
            $this->systemMessage,
            new OneLoginSessionManager($this->createStub(SignedOutSubjects::class), new NullLogger()),
        );
    }

    protected function tearDown(): void
    {
        putenv($this->sharedSpacesEnabled === false
                ? 'SHARED_SPACES_ENABLED'
                : 'SHARED_SPACES_ENABLED=' . $this->sharedSpacesEnabled);
    }

    // -------------------------------------------------------------------------
    // Registration
    // -------------------------------------------------------------------------

    public function testRegistersExpectedFilters(): void
    {
        $names = array_map(fn($f) => $f->getName(), $this->extension->getFilters());

        $this->assertContains('asset_path', $names);
        $this->assertContains('ordinal_suffix', $names);
        $this->assertContains('format_lpa_id', $names);
        $this->assertContains('concat_names', $names);
        $this->assertContains('money_format', $names);
    }

    public function testRegistersExpectedFunctions(): void
    {
        $names = array_map(fn($f) => $f->getName(), $this->extension->getFunctions());

        foreach (
            ['url', 'formElement', 'formCheckbox', 'formRadio', 'formElementErrorsV2',
                  'formErrorTextExchange', 'form_linked_errors', 'serverUrl',
                  'final_check_accessible', 'applicant_names', 'routeName',
                  'accordionTop', 'accordionBottom', 'flashMessenger', 'renderNavigation',
                  'showOneLoginHeader'] as $fn
        ) {
            $this->assertContains($fn, $names, "Missing function: $fn");
        }
    }

    /**
     * @return array<string, array{bool, bool, bool, bool}>
     */
    public static function oneLoginHeaderProvider(): array
    {
        return [
            'signed in through One Login'    => [true, true, false, true],
            'signed in with a password'      => [true, false, false, false],
            'onboarding with a pending link' => [false, false, true, true],
            'signed out'                     => [false, false, false, false],
        ];
    }

    #[DataProvider('oneLoginHeaderProvider')]
    public function testShowOneLoginHeaderForUsersSignedInToOneLogin(
        bool $signedIn,
        bool $hasIdToken,
        bool $pendingLink,
        bool $expected,
    ): void {
        $this->sessionStorage->method('read')->willReturn($signedIn ? $this->signedInUser() : null);
        $this->sessionStorage->method('session')->willReturn($this->session($hasIdToken, $pendingLink));

        $this->assertSame($expected, $this->extension->showOneLoginHeader());
    }

    public function testShowOneLoginHeaderIsFalseWithNoSession(): void
    {
        $this->sessionStorage->method('read')->willReturn(null);
        $this->sessionStorage->method('session')->willReturn(null);

        $this->assertFalse($this->extension->showOneLoginHeader());
    }

    public function testRenderNavigationTellsTheNavWhenTheOneLoginHeaderIsShown(): void
    {
        $this->sessionStorage->method('read')->willReturn($this->signedInUser());
        $this->sessionStorage->method('session')->willReturn($this->session(hasIdToken: true));

        $twig = $this->createMock(Environment::class);
        $twig->expects($this->once())
            ->method('render')
            ->with(
                'application/partials/nav.twig',
                $this->callback(function (array $vars): bool {
                    $this->assertTrue($vars['nav']->showOneLoginHeader);
                    return true;
                }),
            )
            ->willReturn('');

        $this->extension->renderNavigation($twig);
    }

    #[DataProvider('sharedSpaceDashboardRoutes')]
    public function testRenderNavigationHighlightsYourLpasOnEverySharedSpaceDashboardPage(string $route): void
    {
        putenv('SHARED_SPACES_ENABLED=true');
        $this->sessionStorage->method('read')
            ->willReturn(new User('user-1', 'token', 10000, new DateTime('2026-01-01'), false, 'space-1'));

        $twig = $this->createMock(Environment::class);
        $twig->expects($this->once())
            ->method('render')
            ->with(
                'application/partials/nav.twig',
                $this->callback(function (array $vars): bool {
                    $this->assertSame('shared-space.dashboard', $vars['nav']->parentRoute);
                    return true;
                }),
            )
            ->willReturn('');

        $this->extension->renderNavigation($twig, $route);
    }

    /** @return array<string, array{string}> */
    public static function sharedSpaceDashboardRoutes(): array
    {
        return [
            'first page' => ['shared-space.dashboard'],
            'later page' => ['shared-space.dashboard.pagination'],
        ];
    }

    private function session(bool $hasIdToken = false, bool $pendingLink = false): SessionInterface
    {
        $session = $this->createStub(SessionInterface::class);
        $session->method('get')->willReturnCallback(fn (string $key) => match (true) {
            $hasIdToken && $key === 'onelogin_id_token'      => 'h.p.s',
            $pendingLink && $key === 'onelogin_pending_link' => [
                'sub'        => 'urn:fdc:gov.uk:2022:newuser',
                'email'      => 'new@example.com',
                'idToken'    => 'h.p.s',
                'signedInAt' => time(),
            ],
            default => null,
        });

        return $session;
    }

    private function signedInUser(): User
    {
        return new User('user-1', 'token', 10000, new DateTime('2026-01-01'));
    }

    // -------------------------------------------------------------------------
    // assetPath
    // -------------------------------------------------------------------------

    public function testAssetPathReturnsPathUnchangedWhenNoCacheVersion(): void
    {
        $this->assertSame('/assets/app.js', $this->extension->assetPath('/assets/app.js'));
    }

    public function testAssetPathInjectsCacheVersion(): void
    {
        $ext = new LegacyCompatExtension(
            ['version' => ['cache' => 'abc123', 'tag' => 'dev']],
            $this->formLinkedErrors,
            new PersistentSessionDetails(),
            $this->accordionService,
            $this->sessionStorage,
            $this->userDetailsHolder,
            $this->urlHelper,
            $this->flashMessagesHolder,
            $this->systemMessage,
            new OneLoginSessionManager($this->createStub(SignedOutSubjects::class), new NullLogger()),
        );

        $this->assertSame('/assets/abc123/app.js', $ext->assetPath('/assets/app.js'));
    }

    public function testAssetPathAddsMinSuffix(): void
    {
        $result = $this->extension->assetPath('/assets/app.js', ['minify' => true]);
        $this->assertSame('/assets/app.min.js', $result);
    }

    // -------------------------------------------------------------------------
    // ordinalSuffix
    // -------------------------------------------------------------------------

    #[\PHPUnit\Framework\Attributes\DataProvider('ordinalSuffixProvider')]
    public function testOrdinalSuffix(int $n, string $expected): void
    {
        $this->assertSame($expected, $this->extension->ordinalSuffix($n));
    }

    public static function ordinalSuffixProvider(): array
    {
        return [
            [1, '1st'],
            [2, '2nd'],
            [3, '3rd'],
            [4, '4th'],
            [11, '11th'],
            [12, '12th'],
            [13, '13th'],
            [21, '21st'],
            [22, '22nd'],
            [23, '23rd'],
            [24, '24th'],
        ];
    }

    public function testFormatLpaIdReturnsEmptyStringWhenIdIsNull(): void
    {
        $this->assertSame('', $this->extension->formatLpaId(null));
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('formatLpaIdProvider')]
    public function testFormatLpaIdFormatsInteger(int $id, string $expected): void
    {
        $this->assertSame($expected, $this->extension->formatLpaId($id));
    }

    public static function formatLpaIdProvider(): array
    {
        return [
            [0, 'A000 0000 0000'],
            [1, 'A000 0000 0001'],
            [123456789, 'A001 2345 6789'],
            [98765432101, 'A987 6543 2101'],
        ];
    }

    // -------------------------------------------------------------------------
    // url
    // -------------------------------------------------------------------------

    public function testUrlDelegatesToUrlHelper(): void
    {
        $urlHelper = $this->createMock(UrlHelper::class);
        $urlHelper->expects($this->once())
            ->method('generate')
            ->with('user/dashboard', [])
            ->willReturn('/user/dashboard');

        $extension = new LegacyCompatExtension(
            ['version' => ['cache' => '', 'tag' => 'dev']],
            $this->formLinkedErrors,
            new PersistentSessionDetails(),
            $this->accordionService,
            $this->sessionStorage,
            $this->userDetailsHolder,
            $urlHelper,
            $this->flashMessagesHolder,
            $this->systemMessage,
            new OneLoginSessionManager($this->createStub(SignedOutSubjects::class), new NullLogger()),
        );

        $this->assertSame('/user/dashboard', $extension->url('user/dashboard'));
    }

    public function testUrlFallsBackToSlashPrefixedRouteNameOnException(): void
    {
        $this->urlHelper->method('generate')->willThrowException(new \RuntimeException('no route'));

        $this->assertSame('/unregistered/route', $this->extension->url('unregistered/route'));
    }

    // -------------------------------------------------------------------------
    // formElementErrorsV2
    // -------------------------------------------------------------------------

    public function testFormElementErrorsV2ReturnsEmptyStringForNull(): void
    {
        $this->assertSame('', $this->extension->formElementErrorsV2(null));
    }

    public function testFormElementErrorsV2ReturnsEmptyStringForEmptyArray(): void
    {
        $this->assertSame('', $this->extension->formElementErrorsV2([]));
    }

    public function testFormElementErrorsV2ReturnsEmptyStringForNonArray(): void
    {
        $this->assertSame('', $this->extension->formElementErrorsV2('not-an-array'));
    }

    public function testFormElementErrorsV2RendersMessagesFromArray(): void
    {
        $result = $this->extension->formElementErrorsV2(['isEmpty' => 'Enter a value']);

        $this->assertStringContainsString('Enter a value', $result);
        $this->assertStringContainsString('data-cy="form-error"', $result);
    }

    public function testFormElementErrorsV2FlattensNestedErrors(): void
    {
        $result = $this->extension->formElementErrorsV2([
            'isEmpty' => 'Required',
            'length'  => ['tooShort' => 'Too short'],
        ]);

        $this->assertStringContainsString('Required', $result);
        $this->assertStringContainsString('Too short', $result);
    }

    public function testFormElementErrorsV2AcceptsFormElement(): void
    {
        $element = $this->createStub(Element::class);
        $element->method('getMessages')->willReturn(['isEmpty' => 'Required']);

        $result = $this->extension->formElementErrorsV2($element);

        $this->assertStringContainsString('Required', $result);
    }

    // -------------------------------------------------------------------------
    // formErrorTextExchange
    // -------------------------------------------------------------------------

    public function testFormErrorTextExchangeReplacesMessageValues(): void
    {
        $form = new Form();
        $form->add(['name' => 'email', 'type' => 'text']);
        $form->get('email')->setMessages(['isEmpty' => 'cannot-be-empty']);

        $this->extension->formErrorTextExchange($form, [
            'email' => ['cannot-be-empty' => 'Enter your email address'],
        ]);

        $this->assertSame(
            ['isEmpty' => 'Enter your email address'],
            $form->get('email')->getMessages(),
        );
    }

    public function testFormErrorTextExchangeLeavesUnmappedMessagesUnchanged(): void
    {
        $form = new Form();
        $form->add(['name' => 'email', 'type' => 'text']);
        $form->get('email')->setMessages(['isEmpty' => 'some-unknown-key']);

        $this->extension->formErrorTextExchange($form, [
            'email' => ['cannot-be-empty' => 'Enter your email address'],
        ]);

        $this->assertSame(
            ['isEmpty' => 'some-unknown-key'],
            $form->get('email')->getMessages(),
        );
    }

    public function testFormErrorTextExchangeSkipsMissingElements(): void
    {
        $form = new Form();
        // 'missing' is not in the form — should not throw
        $result = $this->extension->formErrorTextExchange($form, [
            'missing' => ['cannot-be-empty' => 'Enter a value'],
        ]);

        $this->assertSame($form, $result);
    }


    public function testFormErrorTextExchangePreservesNestedFieldsetMessages(): void
    {
        $form     = new Form();
        $fieldset = new Fieldset('correspondence');
        $fieldset->add(['name' => 'email-address', 'type' => 'text']);
        $form->add($fieldset);

        $nestedMessages = [
            'email-address' => ['isEmpty' => 'Value is required'],
        ];
        $fieldset->setMessages($nestedMessages);

        // Must not throw TypeError.
        $result = $this->extension->formErrorTextExchange($form, [
            'correspondence' => [
                'at-least-one-option-needs-to-be-selected' => 'Select how the correspondent would like to be contacted',
            ],
        ]);

        $this->assertSame($form, $result);
        // Nested child messages must be preserved intact.
        $this->assertSame($nestedMessages, $form->get('correspondence')->getMessages());
    }

    public function testFormErrorTextExchangeReplacesTopLevelFieldsetMessages(): void
    {
        $form     = new Form();
        $fieldset = new Fieldset('correspondence');
        $form->add($fieldset);

        $fieldset->setMessages([
            'myKey' => 'at-least-one-option-needs-to-be-selected',
        ]);

        $this->extension->formErrorTextExchange($form, [
            'correspondence' => [
                'at-least-one-option-needs-to-be-selected' => 'Select how the correspondent would like to be contacted',
            ],
        ]);

        $this->assertSame(
            ['myKey' => 'Select how the correspondent would like to be contacted'],
            $form->get('correspondence')->getMessages()
        );
    }

    // -------------------------------------------------------------------------
    // formCheckbox
    // -------------------------------------------------------------------------

    public function testFormCheckboxRendersCheckedValue(): void
    {
        $checkbox = new Checkbox('terms');
        $checkbox->setAttribute('id', 'terms');

        $html = $this->extension->formCheckbox($checkbox);

        $this->assertStringContainsString('type="checkbox"', $html);
        $this->assertStringContainsString('value="1"', $html);
        $this->assertStringNotContainsString('checked', $html);
    }

    public function testFormCheckboxRendersCheckedWhenChecked(): void
    {
        $checkbox = new Checkbox('terms');
        $checkbox->setAttribute('id', 'terms');
        $checkbox->setChecked(true);

        $html = $this->extension->formCheckbox($checkbox);

        $this->assertStringContainsString('checked', $html);
    }

    public function testFormCheckboxRendersDataCyAttribute(): void
    {
        $checkbox = new Checkbox('terms');
        $checkbox->setAttributes(['id' => 'terms', 'data-cy' => 'signup-terms']);

        $html = $this->extension->formCheckbox($checkbox);

        $this->assertStringContainsString('data-cy="signup-terms"', $html);
    }

    public function testFormCheckboxUsesDefaultClass(): void
    {
        $checkbox = new Checkbox('terms');
        $checkbox->setAttribute('id', 'terms');

        $html = $this->extension->formCheckbox($checkbox);

        $this->assertStringContainsString('govuk-checkboxes__input', $html);
    }

    // -------------------------------------------------------------------------
    // formCheckbox — MultiCheckbox
    // -------------------------------------------------------------------------

    public function testFormCheckboxRendersOneItemPerValueOption(): void
    {
        $multi = new MultiCheckbox('attorneyList');
        $multi->setValueOptions([
            1 => ['label' => 'Amy Wheeler',   'value' => 1, 'attributes' => ['id' => 'attorney-1']],
            2 => ['label' => 'David Wheeler', 'value' => 2, 'attributes' => ['id' => 'attorney-2']],
        ]);

        $html = $this->extension->formCheckbox($multi);

        $this->assertSame(2, substr_count($html, 'type="checkbox"'));
        $this->assertStringContainsString('value="1"', $html);
        $this->assertStringContainsString('value="2"', $html);
        $this->assertStringContainsString('Amy Wheeler', $html);
        $this->assertStringContainsString('David Wheeler', $html);
    }

    public function testFormCheckboxMultiUsesArrayNameForSubmission(): void
    {
        $multi = new MultiCheckbox('attorneyList');
        $multi->setValueOptions([
            1 => ['label' => 'Amy Wheeler', 'value' => 1, 'attributes' => ['id' => 'attorney-1']],
        ]);

        $html = $this->extension->formCheckbox($multi);

        $this->assertStringContainsString('name="attorneyList[]"', $html);
    }

    public function testFormCheckboxMultiWrapsEachOptionInGovukItem(): void
    {
        $multi = new MultiCheckbox('attorneyList');
        $multi->setValueOptions([
            1 => ['label' => 'Amy Wheeler', 'value' => 1, 'attributes' => ['id' => 'attorney-1']],
        ]);

        $html = $this->extension->formCheckbox($multi);

        $this->assertStringContainsString('class="govuk-checkboxes__item"', $html);
        $this->assertStringContainsString('<label', $html);
        $this->assertStringContainsString('for="attorney-1"', $html);
    }

    public function testFormCheckboxMultiMarksSelectedValuesAsChecked(): void
    {
        $multi = new MultiCheckbox('attorneyList');
        $multi->setValueOptions([
            1 => ['label' => 'Amy Wheeler',   'value' => 1, 'attributes' => ['id' => 'attorney-1']],
            2 => ['label' => 'David Wheeler', 'value' => 2, 'attributes' => ['id' => 'attorney-2']],
        ]);
        $multi->setValue([1]); // only attorney 1 selected

        $html = $this->extension->formCheckbox($multi);

        $this->assertSame(1, substr_count($html, ' checked'));
        // value and checked must be adjacent — matching the legacy FormMultiCheckbox
        // view helper which set checked as a boolean in the attributes array so that
        // createAttributesString() produced `value="X" checked` as adjacent tokens.
        $this->assertStringContainsString('value="1" checked', $html);
        $this->assertStringNotContainsString('value="2" checked', $html);
    }

    public function testFormCheckboxMultiAddsSelectedClassWhenChecked(): void
    {
        $multi = new MultiCheckbox('attorneyList');
        $multi->setValueOptions([
            1 => ['label' => 'Amy Wheeler', 'value' => 1, 'attributes' => ['id' => 'attorney-1']],
        ]);
        $multi->setValue([1]);

        $html = $this->extension->formCheckbox($multi);

        $this->assertStringContainsString('govuk-checkboxes__item selected', $html);
    }

    public function testFormCheckboxMultiStripsInternalDivAttributes(): void
    {
        $multi = new MultiCheckbox('attorneyList');
        $multi->setValueOptions([
            1 => ['label' => 'Amy Wheeler', 'value' => 1, 'attributes' => [
                'id' => 'attorney-1',
                'div-attributes' => ['class' => 'multiple-choice'],
            ]],
        ]);

        $html = $this->extension->formCheckbox($multi);

        $this->assertStringNotContainsString('div-attributes', $html);
        $this->assertStringNotContainsString('multiple-choice', $html);
    }

    public function testFormCheckboxMultiEscapesLabelHtmlByDefault(): void
    {
        $multi = new MultiCheckbox('items');
        $multi->setValueOptions([
            'a' => ['label' => '<strong>Option A</strong>', 'value' => 'a', 'attributes' => ['id' => 'items-a']],
        ]);

        $html = $this->extension->formCheckbox($multi);

        $this->assertStringContainsString('&lt;strong&gt;Option A&lt;/strong&gt;', $html);
        $this->assertStringNotContainsString('<strong>Option A</strong>', $html);
    }

    public function testFormCheckboxMultiRendersLabelHtmlWhenDisableHtmlEscapeSetOnElement(): void
    {
        $multi = new MultiCheckbox('items');
        $multi->setValueOptions([
            'a' => ['label' => '<strong>Option A</strong>', 'value' => 'a', 'attributes' => ['id' => 'items-a']],
        ]);
        $multi->setLabelOptions(['disable_html_escape' => true]);

        $html = $this->extension->formCheckbox($multi);

        $this->assertStringContainsString('<strong>Option A</strong>', $html);
        $this->assertStringNotContainsString('&lt;strong&gt;', $html);
    }

    public function testFormCheckboxMultiRendersLabelHtmlWhenDisableHtmlEscapeSetPerOption(): void
    {
        $multi = new MultiCheckbox('items');
        $multi->setValueOptions([
            'a' => [
                'label'               => '<strong>Option A</strong>',
                'value'               => 'a',
                'attributes'          => ['id' => 'items-a'],
                'disable_html_escape' => true,
            ],
            'b' => ['label' => '<em>Option B</em>', 'value' => 'b', 'attributes' => ['id' => 'items-b']],
        ]);

        $html = $this->extension->formCheckbox($multi);

        $this->assertStringContainsString('<strong>Option A</strong>', $html);
        $this->assertStringContainsString('&lt;em&gt;Option B&lt;/em&gt;', $html);
    }

    public function testFormElementDispatchesToFormCheckboxForMultiCheckbox(): void
    {
        $multi = new MultiCheckbox('items');
        $multi->setValueOptions(['a' => ['label' => 'Option A', 'value' => 'a']]);

        $html = $this->extension->formElement($multi);

        $this->assertStringContainsString('type="checkbox"', $html);
        $this->assertStringContainsString('name="items[]"', $html);
    }

    // -------------------------------------------------------------------------
    // formRadio
    // -------------------------------------------------------------------------

    public function testFormRadioRendersOptionsAsRadioInputs(): void
    {
        $radio = new Radio('lpa-type');
        $radio->setAttributes(['name' => 'lpa-type', 'id' => 'lpa-type']);
        $radio->setValueOptions(['property-finance' => 'Property and finance', 'health-welfare' => 'Health and welfare']);

        $html = $this->extension->formRadio($radio);

        $this->assertStringContainsString('type="radio"', $html);
        $this->assertStringContainsString('value="property-finance"', $html);
        $this->assertStringContainsString('value="health-welfare"', $html);
        $this->assertStringContainsString('Property and finance', $html);
        $this->assertStringContainsString('Health and welfare', $html);
    }

    public function testFormRadioMarksCurrentValueAsChecked(): void
    {
        $radio = new Radio('lpa-type');
        $radio->setAttributes(['name' => 'lpa-type', 'id' => 'lpa-type']);
        $radio->setValueOptions(['property-finance' => 'Property and finance', 'health-welfare' => 'Health and welfare']);
        $radio->setValue('health-welfare');

        $html = $this->extension->formRadio($radio);

        // Should have exactly one checked
        $this->assertSame(1, substr_count($html, 'checked'));
        // checked attribute appears on the health-welfare input (attribute order may vary)
        $this->assertMatchesRegularExpression('/value="health-welfare"[^>]*\bchecked\b/', $html);
    }

    public function testFormRadioEscapesLabelHtmlByDefault(): void
    {
        $radio = new Radio('how');
        $radio->setAttributes(['name' => 'how']);
        $radio->setValueOptions([
            'jointly' => ['label' => '<strong>Jointly</strong>', 'value' => 'jointly'],
        ]);

        $html = $this->extension->formRadio($radio);

        // HTML tags must be escaped when disable_html_escape is not set
        $this->assertStringContainsString('&lt;strong&gt;Jointly&lt;/strong&gt;', $html);
        $this->assertStringNotContainsString('<strong>Jointly</strong>', $html);
    }

    public function testFormRadioRendersLabelHtmlWhenDisableHtmlEscapeSetOnElement(): void
    {
        $radio = new Radio('how');
        $radio->setAttributes(['name' => 'how']);
        $radio->setValueOptions([
            'jointly' => ['label' => '<strong>Jointly</strong>', 'value' => 'jointly'],
            'depends' => ['label' => '<em>Jointly for some</em>', 'value' => 'depends'],
        ]);
        $radio->setLabelOptions(['disable_html_escape' => true]);

        $html = $this->extension->formRadio($radio);

        // HTML tags must be rendered raw when disable_html_escape is true
        $this->assertStringContainsString('<strong>Jointly</strong>', $html);
        $this->assertStringContainsString('<em>Jointly for some</em>', $html);
        $this->assertStringNotContainsString('&lt;strong&gt;', $html);
    }

    public function testFormRadioRendersLabelHtmlWhenDisableHtmlEscapeSetPerOption(): void
    {
        $radio = new Radio('how');
        $radio->setAttributes(['name' => 'how']);
        $radio->setValueOptions([
            'jointly' => [
                'label'              => '<strong>Jointly</strong>',
                'value'              => 'jointly',
                'disable_html_escape' => true,
            ],
            'severally' => ['label' => '<em>Severally</em>', 'value' => 'severally'],
        ]);

        $html = $this->extension->formRadio($radio);

        // Only the option with disable_html_escape=true renders raw HTML
        $this->assertStringContainsString('<strong>Jointly</strong>', $html);
        // The other option is still escaped
        $this->assertStringContainsString('&lt;em&gt;Severally&lt;/em&gt;', $html);
    }

    public function testFormRadioUsesGovukStyleWhenElementClassIsGovukRadiosInput(): void
    {
        // When class="govuk-radios__input" is set at element level (e.g. via PHP form spec),
        // formRadio should detect govuk style and use govuk-radios__item / govuk-radios__label defaults.
        $radio = new Radio('whoIsRegistering');
        $radio->setAttributes([
            'name'           => 'whoIsRegistering',
            'class'          => 'govuk-radios__input',
            'div-attributes' => ['class' => 'govuk-radios__item'],
        ]);
        $radio->setLabelAttributes(['class' => 'govuk-label govuk-radios__label']);

        // Laminas\Form\Element\Radio's declared value-options shape does not include 'hint',
        // even though MultiCheckbox (which Radio extends) supports it formRadio() reads
        // it directly from the option array.
        /** @psalm-suppress InvalidArgument */
        $radio->setValueOptions([
            ['label' => 'The donor', 'value' => 'donor'],
            ['label' => 'The attorneys', 'value' => '1,2', 'hint' => 'A hint'],
        ]);

        $html = $this->extension->formRadio($radio);

        // Wrapper div uses govuk-radios__item (from element-level div-attributes fallback)
        $this->assertStringContainsString('class="govuk-radios__item"', $html);
        // Input carries element-level class
        $this->assertStringContainsString('class="govuk-radios__input"', $html);
        // Label uses govuk-radios__label (from getLabelAttributes())
        $this->assertStringContainsString('class="govuk-label govuk-radios__label"', $html);
        // No legacy classes
        $this->assertStringNotContainsString('multiple-choice', $html);
        $this->assertStringNotContainsString('block-label', $html);
        $this->assertStringContainsString('<div id="whoIsRegistering-1,2-hint" class="govuk-hint govuk-radios__hint">A hint</div>', $html);
    }

    public function testFormRadioElementLevelClassDetectionTakesPriorityOverPerOptionDetection(): void
    {
        // Element-level class detection runs before per-option scan.
        $radio = new Radio('when');
        $radio->setAttributes(['name' => 'when', 'class' => 'govuk-radios__input']);
        $radio->setValueOptions([
            'now' => [
                'label'      => 'Now',
                'value'      => 'now',
                'attributes' => ['class' => 'govuk-radios__input', 'data-aria-controls' => 'conditional-when-now'],
                'div-attributes' => ['class' => 'govuk-radios__item'],
            ],
        ]);

        $html = $this->extension->formRadio($radio);

        // Regardless of which detection path fires, result is govuk style
        $this->assertStringNotContainsString('multiple-choice', $html);
        $this->assertStringContainsString('govuk-radios__item', $html);
    }

    public function testFormRadioElementLevelLabelAttributesApplyToAllOptions(): void
    {
        // getLabelAttributes() should be used as the element-level default for all options.
        $radio = new Radio('whoIsRegistering');
        $radio->setAttributes(['name' => 'whoIsRegistering', 'class' => 'govuk-radios__input']);
        $radio->setLabelAttributes(['class' => 'govuk-label govuk-radios__label']);
        $radio->setValueOptions([
            'donor'    => ['label' => 'The donor',     'value' => 'donor'],
            'attorney' => [
                'label'      => 'The attorneys',
                'value'      => '1,2',
                'attributes' => ['data-aria-controls' => 'conditional-whoIsRegistering-attorney'],
            ],
        ]);

        $html = $this->extension->formRadio($radio);

        // Both options should use the element-level label class
        $this->assertSame(2, substr_count($html, 'class="govuk-label govuk-radios__label"'));
        // Attorney input should carry the per-option data-aria-controls alongside element-level class
        $this->assertStringContainsString('data-aria-controls="conditional-whoIsRegistering-attorney"', $html);
        $this->assertStringContainsString('class="govuk-radios__input"', $html);
    }

    // -------------------------------------------------------------------------
    // formRadioOption
    // -------------------------------------------------------------------------

    public function testFormRadioOptionRendersOnlyTheRequestedOption(): void
    {
        $radio = new Radio('contactInWelsh');
        $radio->setAttributes(['name' => 'contactInWelsh']);
        $radio->setValueOptions([
            'english' => ['label' => 'English', 'value' => 'false'],
            'welsh'   => ['label' => 'Welsh',   'value' => 'true'],
        ]);

        $html = $this->extension->formRadioOption($radio, 'english');

        $this->assertSame(1, substr_count($html, 'type="radio"'));
        $this->assertStringContainsString('value="false"', $html);
        $this->assertStringContainsString('>English<', $html);
        $this->assertStringNotContainsString('>Welsh<', $html); // Welsh label absent; 'contactInWelsh' name is fine
    }

    public function testFormRadioOptionDoesNotMutateOriginalElement(): void
    {
        $radio = new Radio('when');
        $radio->setAttributes(['name' => 'when']);
        $radio->setValueOptions([
            'now'         => ['label' => 'Now',         'value' => 'now'],
            'no-capacity' => ['label' => 'No capacity', 'value' => 'no-capacity'],
        ]);

        $this->extension->formRadioOption($radio, 'now');

        // Original element still has both options
        $this->assertCount(2, $radio->getValueOptions());
    }

    public function testFormRadioOptionReturnsEmptyStringForUnknownKey(): void
    {
        $radio = new Radio('when');
        $radio->setAttributes(['name' => 'when']);
        $radio->setValueOptions([
            'now' => ['label' => 'Now', 'value' => 'now'],
        ]);

        $this->assertSame('', $this->extension->formRadioOption($radio, 'nonexistent'));
    }

    public function testFormRadioOptionMarksCheckedWhenValueMatches(): void
    {
        $radio = new Radio('contactInWelsh');
        $radio->setAttributes(['name' => 'contactInWelsh']);
        $radio->setValueOptions([
            'english' => ['label' => 'English', 'value' => 'false'],
            'welsh'   => ['label' => 'Welsh',   'value' => 'true'],
        ]);
        $radio->setValue('true'); // Welsh selected

        $htmlWelsh   = $this->extension->formRadioOption($radio, 'welsh');
        $htmlEnglish = $this->extension->formRadioOption($radio, 'english');

        $this->assertStringContainsString('checked', $htmlWelsh);
        $this->assertStringNotContainsString('checked', $htmlEnglish);
    }

    // -------------------------------------------------------------------------
    // formElement dispatch
    // -------------------------------------------------------------------------

    public function testFormElementDispatchesToFormCheckboxForCheckbox(): void
    {
        $checkbox = new Checkbox('terms');
        $checkbox->setAttributes(['id' => 'terms', 'name' => 'terms']);

        $html = $this->extension->formElement($checkbox);

        $this->assertStringContainsString('type="checkbox"', $html);
    }

    public function testFormElementDispatchesToFormRadioForRadio(): void
    {
        $radio = new Radio('type');
        $radio->setAttributes(['name' => 'type', 'id' => 'type']);
        $radio->setValueOptions(['a' => 'A']);

        $html = $this->extension->formElement($radio);

        $this->assertStringContainsString('type="radio"', $html);
    }

    public function testFormElementRendersHiddenForHiddenType(): void
    {
        $el = new Element\Hidden('token');
        $el->setValue('abc123');

        $html = $this->extension->formElement($el);

        $this->assertStringContainsString('type="hidden"', $html);
        $this->assertStringContainsString('value="abc123"', $html);
    }

    public function testFormHiddenRendersElementAttributes(): void
    {
        $el = new Element\Hidden('skip_confirm_password');
        $el->setAttributes(['name' => 'skip_confirm_password', 'id' => 'js-skipConfirmPassword']);
        $el->setValue('1');

        $html = $this->extension->formHidden($el);

        $this->assertStringContainsString('id="js-skipConfirmPassword"', $html);
        $this->assertStringContainsString('type="hidden"', $html);
        $this->assertStringContainsString('name="skip_confirm_password"', $html);
        $this->assertStringContainsString('value="1"', $html);
    }

    public function testFormHiddenAlwaysRendersTypeHidden(): void
    {
        $el = new Element\Text('company');
        $el->setAttributes(['name' => 'company', 'id' => 'company-name', 'type' => 'text']);
        $el->setValue('A Trust Corporation');

        $html = $this->extension->formHidden($el);

        $this->assertStringContainsString('type="hidden"', $html);
        $this->assertStringNotContainsString('type="text"', $html);
        $this->assertStringContainsString('value="A Trust Corporation"', $html);
    }

    public function testFormHiddenFallsBackToElementNameWhenNoNameAttribute(): void
    {
        $el = new Element\Hidden('token');
        $el->setValue('abc123');

        $html = $this->extension->formHidden($el);

        $this->assertStringContainsString('name="token"', $html);
    }

    public function testFormHiddenEscapesAttributeValues(): void
    {
        $el = new Element\Hidden('token');
        $el->setAttributes(['name' => 'token', 'id' => 'tok"><script>alert(1)</script>']);
        $el->setValue('"><script>alert(2)</script>');

        $html = $this->extension->formHidden($el);

        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
    }

    public function testFormElementReturnsEmptyStringForNull(): void
    {
        $this->assertSame('', $this->extension->formElement(null));
    }

    public function testFormElementRendersTextInput(): void
    {
        $el = new Element\Text('email');
        $el->setAttributes(['id' => 'email', 'name' => 'email']);
        $el->setValue('test@example.com');

        $html = $this->extension->formElement($el);

        $this->assertStringContainsString('type="text"', $html);
        $this->assertStringContainsString('value="test@example.com"', $html);
    }

    public function testFormElementDispatchesToFormTextareaForTextarea(): void
    {
        $el = new Element\Textarea('instruction');
        $el->setAttributes(['id' => 'instruction', 'name' => 'instruction', 'rows' => '10']);
        $el->setValue('Some instructions');

        $html = $this->extension->formElement($el);

        // Must render as <textarea>, not <input>
        $this->assertStringContainsString('<textarea', $html);
        $this->assertStringContainsString('</textarea>', $html);
        $this->assertStringNotContainsString('<input', $html);
        // Value must appear as text content, not as an attribute
        $this->assertStringContainsString('Some instructions', $html);
        $this->assertStringNotContainsString('value=', $html);
    }

    public function testFormTextareaRendersValueAsTextContent(): void
    {
        $el = new Element\Textarea('preference');
        $el->setAttributes(['id' => 'preference', 'name' => 'preference', 'rows' => '5']);
        $el->setValue('<b>Bold</b> text');

        $html = $this->extension->formTextarea($el);

        $this->assertStringContainsString('<textarea', $html);
        $this->assertStringContainsString('</textarea>', $html);
        // Value must be HTML-escaped in text content
        $this->assertStringContainsString('&lt;b&gt;Bold&lt;/b&gt; text', $html);
    }

    public function testFormTextareaWithEmptyValueRendersEmptyContent(): void
    {
        $el = new Element\Textarea('notes');
        $el->setAttributes(['id' => 'notes', 'name' => 'notes']);

        $html = $this->extension->formTextarea($el);

        $this->assertStringContainsString('<textarea', $html);
        $this->assertStringContainsString('</textarea>', $html);
    }

    // -------------------------------------------------------------------------
    // formInput / buildInputAttributes
    // -------------------------------------------------------------------------

    public function testFormInputAddsErrorClassWhenElementHasMessages(): void
    {
        $el = new Element\Text('email');
        $el->setAttributes(['id' => 'email', 'name' => 'email']);
        $el->setMessages(['isEmpty' => 'Required']);

        $html = $this->extension->formInput($el);

        $this->assertStringContainsString('govuk-input--error', $html);
    }

    public function testFormInputDoesNotDuplicateErrorClassWhenAlreadyPresent(): void
    {
        $el = new Element\Text('email');
        $el->setAttributes(['id' => 'email', 'name' => 'email', 'class' => 'govuk-input govuk-input--error']);
        $el->setMessages(['isEmpty' => 'Required']);

        $html = $this->extension->formInput($el);

        $this->assertSame(1, substr_count($html, 'govuk-input--error'));
    }

    public function testFormInputRendersValueWhenPresent(): void
    {
        $el = new Element\Text('name');
        $el->setAttributes(['id' => 'name', 'name' => 'name']);
        $el->setValue('John');

        $html = $this->extension->formInput($el);

        $this->assertStringContainsString('value="John"', $html);
    }

    public function testFormInputOmitsValueAttributeWhenNull(): void
    {
        $el = new Element\Text('name');
        $el->setAttributes(['id' => 'name', 'name' => 'name']);
        // Value is null by default

        $html = $this->extension->formInput($el);

        $this->assertStringNotContainsString('value=', $html);
    }

    public function testFormInputOmitsValueAttributeWhenEmptyString(): void
    {
        $el = new Element\Text('name');
        $el->setAttributes(['id' => 'name', 'name' => 'name']);
        $el->setValue('');

        $html = $this->extension->formInput($el);

        $this->assertStringNotContainsString('value=', $html);
    }

    public function testFormInputRendersValueZeroString(): void
    {
        $el = new Element\Text('quantity');
        $el->setAttributes(['id' => 'quantity', 'name' => 'quantity']);
        $el->setValue('0');

        $html = $this->extension->formInput($el);

        $this->assertStringContainsString('value="0"', $html);
    }

    public function testFormInputUsesDefaultTypeAndClass(): void
    {
        $el = new Element\Text('field');
        $el->setAttributes(['id' => 'field', 'name' => 'field']);

        $html = $this->extension->formInput($el);

        $this->assertStringContainsString('type="text"', $html);
        $this->assertStringContainsString('class="govuk-input"', $html);
    }

    public function testFormInputRespectsCustomTypeAndClass(): void
    {
        $el = new Element\Text('email');
        $el->setAttributes(['id' => 'email', 'name' => 'email', 'type' => 'email', 'class' => 'custom-class']);

        $html = $this->extension->formInput($el);

        $this->assertStringContainsString('type="email"', $html);
        $this->assertStringContainsString('class="custom-class"', $html);
        $this->assertStringNotContainsString('govuk-input', $html);
    }

    // -------------------------------------------------------------------------
    // applicantNames
    // -------------------------------------------------------------------------

    public function testApplicantNamesReturnsDonorWhenWhoIsRegisteringIsDonor(): void
    {
        $lpa = new Lpa((string) file_get_contents(__DIR__ . '/../../fixtures/hw.json'));
        $lpa->document->whoIsRegistering = 'donor';

        $this->assertSame('the donor', $this->extension->applicantNames($lpa));
    }

    public function testApplicantNamesReturnsConcatenatedNamesWhenAttorneysRegister(): void
    {
        $lpa = new Lpa((string) file_get_contents(__DIR__ . '/../../fixtures/hw.json'));

        $whoIsRegistering = array_map(fn($a) => $a->id, $lpa->document->primaryAttorneys);
        $lpa->document->whoIsRegistering = $whoIsRegistering;

        $result = $this->extension->applicantNames($lpa);

        $this->assertNotNull($result);
        $this->assertStringContainsString('and', $result);
    }

    public function testApplicantNamesReturnsNullWhenNotSet(): void
    {
        $lpa = new Lpa((string) file_get_contents(__DIR__ . '/../../fixtures/hw.json'));
        $lpa->document->whoIsRegistering = null;

        $this->assertNull($this->extension->applicantNames($lpa));
    }

    // -------------------------------------------------------------------------
    // finalCheckAccessible
    // -------------------------------------------------------------------------

    public function testFinalCheckAccessibleDelegatesToFormFlowChecker(): void
    {
        $lpa = new Lpa((string) file_get_contents(__DIR__ . '/../../fixtures/hw.json'));

        $this->assertSame(
            FormFlowChecker::isFinalCheckAccessible($lpa),
            $this->extension->finalCheckAccessible($lpa),
        );
    }

    // -------------------------------------------------------------------------
    // serverUrl
    // -------------------------------------------------------------------------

    public function testServerUrlReturnsSchemeAndHost(): void
    {
        $_SERVER['HTTP_HOST'] = 'localhost';
        unset($_SERVER['HTTPS']);

        $result = $this->extension->serverUrl();

        $this->assertStringStartsWith('http://', $result);
        $this->assertStringContainsString('localhost', $result);
    }

    public function testServerUrlWithRequestUriAppendspath(): void
    {
        $_SERVER['HTTP_HOST']   = 'localhost';
        $_SERVER['REQUEST_URI'] = '/some/path';
        unset($_SERVER['HTTPS']);

        $result = $this->extension->serverUrl(true);

        $this->assertStringContainsString('/some/path', $result);
    }

    // -------------------------------------------------------------------------
    // routeName
    // -------------------------------------------------------------------------

    public function testRouteNameReturnsBothCurrentAndPreviousAsNull(): void
    {
        $details = new PersistentSessionDetails();

        $ext = new LegacyCompatExtension(
            [],
            $this->formLinkedErrors,
            $details,
            $this->accordionService,
            $this->sessionStorage,
            $this->userDetailsHolder,
            $this->urlHelper,
            $this->flashMessagesHolder,
            $this->systemMessage,
            new OneLoginSessionManager($this->createStub(SignedOutSubjects::class), new NullLogger()),
        );

        $functions = $ext->getFunctions();
        $routeNameFn = null;
        foreach ($functions as $fn) {
            if ($fn->getName() === 'routeName') {
                $routeNameFn = $fn->getCallable();
            }
        }

        $result = $routeNameFn();

        $this->assertArrayHasKey('current', $result);
        $this->assertArrayHasKey('previous', $result);
        $this->assertSame('', $result['current']);
        $this->assertSame('home', $result['previous']);
    }
}
