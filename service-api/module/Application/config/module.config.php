<?php

use Application\Handler;
use Application\Model\Service\OneLogin as OneLoginService;
use Aws\SecretsManager\SecretsManagerClient;
use Facile\OpenIDClient\Service\Builder\AuthorizationServiceBuilder;
use Facile\OpenIDClient\Service\Builder\UserInfoServiceBuilder;
use GuzzleHttp\Client as GuzzleClient;
use Http\Adapter\Guzzle7\Client as GuzzlePsr18;
use Laminas\Di\Container\ServiceManager\AutowireFactory;
use Laminas\Mvc\Middleware\PipeSpec;
use Laminas\ServiceManager\ServiceLocatorInterface;
use MakeShared\Factories\ListenerAbstractFactory;
use MakeShared\Handler\PingHandlerElb;
use MakeShared\Logging\LoggerFactory;
use Psr\Log\LoggerAwareInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Cache\Adapter\ApcuAdapter;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Psr16Cache;

$config = [

    'router' => [
        'routes' => [
            'home' => [
                'type' => 'Laminas\Router\Http\Literal',
                'options' => [
                    'route'    => '/',
                    'defaults' => [
                        'controller' => 'Application\Controller\Index',
                        'action'     => 'index',
                    ],
                ],
            ],

            'health-check' => [
                'type' => 'Laminas\Router\Http\Segment',
                'options' => [
                    'route' => '/health-check',
                    'defaults' => [
                        'controller' => PipeSpec::class,
                        'middleware' => PingHandlerElb::class,
                    ],
                ],
            ],

            'health-check-dependencies' => [
                'type' => 'Laminas\Router\Http\Segment',
                'options' => [
                    'route' => '/health-check/dependencies',
                    'defaults' => [
                        'controller' => PipeSpec::class,
                        'middleware' => Handler\HealthCheckDependenciesHandler::class,
                    ],
                ],
            ],

            'ping' => [
                'type' => 'Laminas\Router\Http\Segment',
                'options' => [
                    'route' => '/ping',
                    'defaults' => [
                        'controller' => PipeSpec::class,
                        'middleware' => Handler\PingHandler::class,
                    ],
                ],
            ],

            'elb-ping' => [
                'type' => 'Laminas\Router\Http\Segment',
                'options' => [
                    'route' => '/ping/elb',
                    'defaults' => [
                        'controller' => PipeSpec::class,
                        'middleware' => PingHandlerElb::class,
                    ],
                ],
            ],

            'stats' => [
                'type'    => 'Segment',
                'options' => [
                    'route'    => '/stats/:type',
                    'constraints' => [
                        'type' => '[a-z0-9][a-z0-9-]*',
                    ],
                    'defaults' => [
                        'controller' => 'Application\Controller\Stats',
                    ],
                ],
            ],

            'feedback' => [
                'type'    => 'Literal',
                'options' => [
                    'route'    => '/user-feedback',
                    'defaults' => [
                        'controller' => 'Application\Controller\Feedback',
                    ],
                ],
            ],

            'auth-routes' => [
                'type'    => 'Segment',
                'options' => [
                    'route'    => '/v2',
                    'defaults' => [
                        '__NAMESPACE__' => 'Application\Controller\Version2\Auth',
                    ],
                ],
                'child_routes' => [

                    'authenticate' => [
                        'type'    => 'Segment',
                        'options' => [
                            'route'    => '/authenticate',
                            'defaults' => [
                                'controller' => 'AuthenticateController',
                                'action'     => 'authenticate',
                            ],
                        ],
                    ],
                    'session-expiry' => [
                        'type'    => 'Segment',
                        'options' => [
                            'route'    => '/session-expiry',
                            'defaults' => [
                                'controller' => 'AuthenticateController',
                                'action'     => 'sessionExpiry',
                            ],
                        ],
                    ],
                    'session-set-expiry' => [
                        'type'    => 'Segment',
                        'options' => [
                            'route'    => '/session-set-expiry',
                            'defaults' => [
                                'controller' => 'AuthenticateController',
                                'action'     => 'setSessionExpiry',
                            ],
                        ],
                    ],

                    'onelogin-start' => [
                        'type'    => 'Segment',
                        'options' => [
                            'route'    => '/auth/onelogin/start',
                            'defaults' => [
                                'controller' => 'OneLoginController',
                                'action'     => 'start',
                            ],
                        ],
                    ],

                    'shared-space' => [
                        'type'    => 'Segment',
                        'options' => [
                            'route'    => '/shared-space',
                            'defaults' => [
                                'controller' => 'SharedSpaceController',
                            ],
                        ],
                        'may_terminate' => true,
                        'child_routes' => [
                            'create' => [
                                'type'    => 'Segment',
                                'options' => [
                                    'route'    => '/create',
                                    'defaults' => [
                                        'action' => 'create',
                                    ],
                                ],
                            ],
                            'lpas' => [
                                'type'    => 'Segment',
                                'options' => [
                                    'route'    => '/lpas',
                                    'defaults' => [
                                        'action' => 'lpas',
                                    ],
                                ],
                            ],
                            'members' => [
                                'type'    => 'Segment',
                                'options' => [
                                    'route' => '/members',
                                ],
                                'may_terminate' => false,
                                'child_routes' => [
                                    'add' => [
                                        'type'    => 'Method',
                                        'options' => [
                                            'verb'     => 'post',
                                            'defaults' => [
                                                'action' => 'addMember',
                                            ],
                                        ],
                                    ],
                                    'update' => [
                                        'type'    => 'Segment',
                                        'options' => [
                                            'route'       => '/:memberUserId',
                                            'constraints' => [
                                                'memberUserId' => '[a-zA-Z0-9]+',
                                            ],
                                        ],
                                        'may_terminate' => false,
                                        'child_routes'  => [
                                            'get' => [
                                                'type'    => 'Method',
                                                'options' => [
                                                    'verb'     => 'get',
                                                    'defaults' => [
                                                        'action' => 'member',
                                                    ],
                                                ],
                                            ],
                                            'patch' => [
                                                'type'    => 'Method',
                                                'options' => [
                                                    'verb'     => 'patch',
                                                    'defaults' => [
                                                        'action' => 'updateMember',
                                                    ],
                                                ],
                                            ],
                                            'delete' => [
                                                'type'    => 'Method',
                                                'options' => [
                                                    'verb'     => 'delete',
                                                    'defaults' => [
                                                        'action' => 'deleteMember',
                                                    ],
                                                ],
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                            'members-and-invites' => [
                                'type'    => 'Segment',
                                'options' => [
                                    'route'    => '/members-and-invites',
                                    'defaults' => [
                                        'action' => 'membersAndInvites',
                                    ],
                                ],
                            ],
                            'count-members' => [
                                'type'    => 'Segment',
                                'options' => [
                                    'route'    => '/count-members',
                                    'defaults' => [
                                        'action' => 'countMembers',
                                    ],
                                ],
                            ],
                            'invite' => [
                                'type' => 'Segment',
                                'options' => [
                                    'route'    => '/invite',
                                    'defaults' => [
                                        'action' => 'invite',
                                    ],
                                ],
                            ],
                            'invites' => [
                                'type'    => 'Segment',
                                'options' => [
                                    'route'       => '/invites/:memberInviteId',
                                    'constraints' => [
                                        'memberInviteId' => '[0-9]+',
                                    ],
                                ],
                                'may_terminate' => false,
                                'child_routes'  => [
                                    'get' => [
                                        'type'    => 'Method',
                                        'options' => [
                                            'verb'     => 'get',
                                            'defaults' => [
                                                'action' => 'memberInvite',
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                            'revoke-invite' => [
                                'type'    => 'Segment',
                                'options' => [
                                    'route'       => '/revoke-invite/:memberInviteId',
                                    'constraints' => [
                                        'memberInviteId' => '[0-9]+',
                                    ],
                                ],
                                'may_terminate' => false,
                                'child_routes'  => [
                                    'post' => [
                                        'type'    => 'Method',
                                        'options' => [
                                            'verb'     => 'post',
                                            'defaults' => [
                                                'action' => 'revokeInvite',
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                            'resend-invite' => [
                                'type'    => 'Segment',
                                'options' => [
                                    'route'       => '/resend-invite/:memberInviteId',
                                    'constraints' => [
                                        'memberInviteId' => '[0-9]+',
                                    ],
                                ],
                                'may_terminate' => false,
                                'child_routes'  => [
                                    'post' => [
                                        'type'    => 'Method',
                                        'options' => [
                                            'verb'     => 'post',
                                            'defaults' => [
                                                'action' => 'resendInvite',
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                            'join' => [
                                'type' => 'Segment',
                                'options' => [
                                    'route'    => '/join',
                                    'defaults' => [
                                        'action' => 'join',
                                    ],
                                ],
                            ],
                        ],
                    ],

                    'onelogin-callback' => [
                        'type'    => 'Segment',
                        'options' => [
                            'route'    => '/auth/onelogin/callback',
                            'defaults' => [
                                'controller' => 'OneLoginController',
                                'action'     => 'callback',
                            ],
                        ],
                    ],

                    'onelogin-link' => [
                        'type'    => 'Segment',
                        'options' => [
                            'route'    => '/auth/onelogin/link',
                            'defaults' => [
                                'controller' => 'OneLoginController',
                                'action'     => 'link',
                            ],
                        ],
                    ],

                    'onelogin-logout' => [
                        'type'    => 'Segment',
                        'options' => [
                            'route'    => '/auth/onelogin/logout',
                            'defaults' => [
                                'controller' => 'OneLoginController',
                                'action'     => 'logout',
                            ],
                        ],
                    ],

                    'onelogin-backchannel-logout' => [
                        'type'    => 'Segment',
                        'options' => [
                            'route'    => '/auth/onelogin/backchannel-logout',
                            'defaults' => [
                                'controller' => 'OneLoginController',
                                'action'     => 'backChannelLogout',
                            ],
                        ],
                    ],

                    'onelogin-jwks' => [
                        'type'    => 'Segment',
                        'options' => [
                            'route'    => '/auth/onelogin/jwks',
                            'defaults' => [
                                'controller' => 'OneLoginController',
                                'action'     => 'jwks',
                            ],
                        ],
                    ],

                    'onelogin-create' => [
                        'type'    => 'Segment',
                        'options' => [
                            'route'    => '/auth/onelogin/create',
                            'defaults' => [
                                'controller' => 'OneLoginController',
                                'action'     => 'create',
                            ],
                        ],
                    ],

                    'admin' => [
                        'type'    => 'Segment',
                        'options' => [
                            'route'    => '/admin',
                            'defaults' => [
                                'controller' => 'AdminController',
                            ],
                        ],
                        'may_terminate' => true,
                        'child_routes' => [
                            'search-users' => [
                                'type'    => 'Segment',
                                'options' => [
                                    'route'    => '/search-users',
                                    'defaults' => [
                                        'action' => 'searchUsers',
                                    ],
                                ],
                            ],

                            'deletion-log' => [
                                'type'    => 'Segment',
                                'options' => [
                                    'route'    => '/deletion-log',
                                    'defaults' => [
                                        'action' => 'deleteDeletionLog',
                                    ],
                                ],
                            ],

                            'match-shared-spaces' => [
                                'type'    => 'Segment',
                                'options' => [
                                    'route'    => '/match-shared-spaces',
                                    'defaults' => [
                                        'action' => 'matchSharedSpaces',
                                    ],
                                ],
                            ],

                            'match-users' => [
                                'type'    => 'Segment',
                                'options' => [
                                    'route'    => '/match-users',
                                    'defaults' => [
                                        'action' => 'matchUsers',
                                    ],
                                ],
                            ],

                            'shared-space-lpas' => [
                                'type'    => 'Segment',
                                'options' => [
                                    'route'       => '/shared-space/:sharedSpaceId/lpas',
                                    'constraints' => [
                                        'sharedSpaceId'  => '[a-zA-Z0-9]+',
                                    ],
                                    'defaults' => [
                                        'action' => 'sharedSpaceLpas',
                                    ],
                                ],
                            ],

                            'shared-space-members' => [
                                'type'    => 'Segment',
                                'options' => [
                                    'route'       => '/shared-space/:sharedSpaceId/members',
                                    'constraints' => [
                                        'sharedSpaceId'  => '[a-zA-Z0-9]+',
                                    ],
                                    'defaults' => [
                                        'action' => 'sharedSpaceMembers',
                                    ],
                                ],
                            ],

                        ],
                    ],

                    'users' => [
                        'type'    => 'Segment',
                        'options' => [
                            'route'    => '/users',
                            'defaults' => [
                                'controller' => 'UsersController',
                            ],
                        ],
                        'may_terminate' => true,
                        'child_routes' => [
                            'email-change' => [
                                'type'    => 'Segment',
                                'options' => [
                                    'route'       => '/:userId/email',
                                    'constraints' => [
                                        'userId'  => '[a-zA-Z0-9]+',
                                    ],
                                    'defaults' => [
                                        'controller' => 'EmailController',
                                        'action'     => 'change',
                                    ],
                                ],
                            ],
                            'email-verify' => [
                                'type'    => 'Segment',
                                'options' => [
                                    'route'    => '/email',
                                    'defaults' => [
                                        'controller' => 'EmailController',
                                        'action'     => 'verify',
                                    ],
                                ],
                            ],
                            'password-change' => [
                                'type'    => 'Segment',
                                'options' => [
                                    'route'    => '[/:userId]/password',
                                    'constraints' => [
                                        'userId' => '[a-zA-Z0-9]+',
                                    ],
                                    'defaults' => [
                                        'controller' => 'PasswordController',
                                        'action'     => 'change',
                                    ],
                                ],
                            ],
                            'password-reset' => [
                                'type'    => 'Segment',
                                'options' => [
                                    'route'    => '/password-reset',
                                    'defaults' => [
                                        'controller' => 'PasswordController',
                                        'action'     => 'reset',
                                    ],
                                ],
                            ],
                            'delete' => [
                                'type'    => 'Segment',
                                'options' => [
                                    'route'       => '[/:userId]',
                                    'constraints' => [
                                        'userId' => '[a-f0-9]+',
                                    ],
                                ],
                            ],
                        ],
                    ],

                ],
            ],

            'api-routes' => [
                'type'    => 'Segment',
                'options' => [
                    'route'    => '/v2',
                    'defaults' => [
                        '__NAMESPACE__' => 'Application\Controller\Version2\Lpa',
                    ],
                ],
                'may_terminate' => true,
                'child_routes' => [
                    'user' => [
                        'type'    => 'Segment',
                        'options' => [
                            'route'       => '/user/:userId',
                            'constraints' => [
                                'userId'  => '[a-f0-9]+',
                            ],
                            'defaults' => [
                                'controller' => 'UserController',
                            ],
                        ],
                        'may_terminate' => true,
                        'child_routes' => [
                            'statuses' => [
                                'type'    => 'Segment',
                                'options' => [
                                    'route'    => '/statuses/:lpaIds',
                                    'constraints' => [
                                        'lpaIds' => '[0-9,]+',
                                    ],
                                    'defaults' => [
                                        '__NAMESPACE__' => '',
                                        'controller' => Application\Controller\StatusController::class,
                                    ],
                                ],
                            ],

                            'applications' => [
                                'type'    => 'Segment',
                                'options' => [
                                    'route'       => '/applications[/:lpaId]',
                                    'constraints' => [
                                        'lpaId'   => '[0-9]+',
                                    ],
                                    'defaults' => [
                                        'controller' => 'ApplicationController',
                                    ],
                                ],
                                'may_terminate' => true,
                                'child_routes' => [

                                    'certificate-provider' => [
                                        'type'    => 'Literal',
                                        'options' => [
                                            'route'       => '/certificate-provider',
                                            'defaults' => [
                                                'controller' => 'CertificateProviderController',
                                            ],
                                        ],
                                    ],
                                    'correspondent' => [
                                        'type'    => 'Literal',
                                        'options' => [
                                            'route'       => '/correspondent',
                                            'defaults' => [
                                                'controller' => 'CorrespondentController',
                                            ],
                                        ],
                                    ],
                                    'donor' => [
                                        'type'    => 'Literal',
                                        'options' => [
                                            'route'       => '/donor',
                                            'defaults' => [
                                                'controller' => 'DonorController',
                                            ],
                                        ],
                                    ],
                                    'instruction-preference' => [
                                        'type'    => 'Literal',
                                        'options' => [
                                            'route'       => '/instruction-preference',
                                            'defaults' => [
                                                'controller' => 'InstructionPreferenceController',
                                            ],
                                        ],
                                    ],
                                    'lock' => [
                                        'type'    => 'Literal',
                                        'options' => [
                                            'route'       => '/lock',
                                            'defaults' => [
                                                'controller' => 'LockController',
                                            ],
                                        ],
                                    ],
                                    'notified-people' => [
                                        'type'    => 'Segment',
                                        'options' => [
                                            'route'       => '/notified-people[/:notifiedPersonId]',
                                            'constraints' => [
                                                'notifiedPersonId' => '[0-9]+',
                                            ],
                                            'defaults' => [
                                                'controller' => 'NotifiedPeopleController',
                                            ],
                                        ],
                                    ],
                                    'payment' => [
                                        'type'    => 'Literal',
                                        'options' => [
                                            'route'    => '/payment',
                                            'defaults' => [
                                                'controller' => 'PaymentController',
                                            ],
                                        ],
                                    ],
                                    'pdfs' => [
                                        'type'    => 'Segment',
                                        'options' => [
                                            'route'       => '/pdfs/:pdfType',
                                            'constraints' => [
                                                'pdfType' => '[a-z0-9][a-z0-9.]*',
                                            ],
                                            'defaults' => [
                                                'controller' => 'PdfController',
                                            ],
                                        ],
                                    ],
                                    'primary-attorneys' => [
                                        'type'    => 'Segment',
                                        'options' => [
                                            'route'       => '/primary-attorneys[/:primaryAttorneyId]',
                                            'constraints' => [
                                                'primaryAttorneyId' => '[0-9]+',
                                            ],
                                            'defaults' => [
                                                'controller' => 'PrimaryAttorneyController',
                                            ],
                                        ],
                                    ],
                                    'primary-attorney-decisions' => [
                                        'type'    => 'Literal',
                                        'options' => [
                                            'route'       => '/primary-attorney-decisions',
                                            'defaults' => [
                                                'controller' => 'PrimaryAttorneyDecisionsController',
                                            ],
                                        ],
                                    ],
                                    'repeat-case-number' => [
                                        'type'    => 'Literal',
                                        'options' => [
                                            'route'       => '/repeat-case-number',
                                            'defaults' => [
                                                'controller' => 'RepeatCaseNumberController',
                                            ],
                                        ],
                                    ],
                                    'replacement-attorneys' => [
                                        'type'    => 'Segment',
                                        'options' => [
                                            'route'       => '/replacement-attorneys[/:replacementAttorneyId]',
                                            'constraints' => [
                                                'replacementAttorneyId' => '[0-9]+',
                                            ],
                                            'defaults' => [
                                                'controller' => 'ReplacementAttorneyController',
                                            ],
                                        ],
                                    ],
                                    'replacement-attorney-decisions' => [
                                        'type'    => 'Literal',
                                        'options' => [
                                            'route'       => '/replacement-attorney-decisions',
                                            'defaults' => [
                                                'controller' => 'ReplacementAttorneyDecisionsController',
                                            ],
                                        ],
                                    ],
                                    'seed' => [
                                        'type'    => 'Literal',
                                        'options' => [
                                            'route'       => '/seed',
                                            'defaults' => [
                                                'controller' => 'SeedController',
                                            ],
                                        ],
                                    ],
                                    'type' => [
                                        'type'    => 'Literal',
                                        'options' => [
                                            'route'       => '/type',
                                            'defaults' => [
                                                'controller' => 'TypeController',
                                            ],
                                        ],
                                    ],
                                    'who-are-you' => [
                                        'type'    => 'Literal',
                                        'options' => [
                                            'route'       => '/who-are-you',
                                            'defaults' => [
                                                'controller' => 'WhoAreYouController',
                                            ],
                                        ],
                                    ],
                                    'who-is-registering' => [
                                        'type'    => 'Literal',
                                        'options' => [
                                            'route'       => '/who-is-registering',
                                            'defaults' => [
                                                'controller' => 'WhoIsRegisteringController',
                                            ],
                                        ],
                                    ],
                                ],
                            ],

                        ],
                    ],

                ],
            ],
        ],
    ],

    'controllers' => [
        'aliases' => [
            //  The route configuration uses these short names; alias them to the
            //  real classes so they can be autowired.
            'Application\Controller\Stats' => Application\Controller\StatsController::class,
            'Application\Controller\Feedback' => Application\Controller\FeedbackController::class,
        ],
        'invokables' => [
            'Application\Controller\Index' => 'Application\Controller\IndexController'
        ],
        'factories' => [
            Application\Controller\StatusController::class =>
                Application\ControllerFactory\StatusControllerFactory::class,
        ],
        'abstract_factories' => [
            'Application\ControllerFactory\LpaControllerAbstractFactory',
            AutowireFactory::class,
        ],
    ], // controllers

    'service_manager' => [
        'abstract_factories' => [
            ListenerAbstractFactory::class,
            'Application\Model\Service\ServiceAbstractFactory',
            'Laminas\ServiceManager\AbstractFactory\ReflectionBasedAbstractFactory',
        ],
        'factories' => [
            'Application\Command\GenerateStatsCommand' => 'Application\Command\GenerateStatsCommand',
            'Application\Command\AccountCleanupCommand' => 'Application\Command\AccountCleanupCommand',
            'Application\Command\DeletionLogCleanupCommand' => 'Application\Command\DeletionLogCleanupCommand',
            'Application\Command\LockCommand' => 'Application\Command\LockCommand',
            Application\Model\Service\DeletionLogCleanupService::class =>
                Application\Model\Service\DeletionLogCleanupServiceFactory::class,
            LoggerInterface::class => LoggerFactory::class,
            Application\Model\Service\Users\Service::class =>
                Application\Model\Service\Users\ServiceFactory::class,
            OneLoginService\Service::class => OneLoginService\ServiceFactory::class,
            'OneLoginPsr16Cache' => static function (): Psr16Cache {
                if (ApcuAdapter::isSupported()) {
                    return new Psr16Cache(new ApcuAdapter('onelogin'));
                }

                return new Psr16Cache(new ArrayAdapter());
            },

            OneLoginService\KeyPairManager::class => static function (ServiceLocatorInterface $container): OneLoginService\KeyPairManager {
                return $container->get(OneLoginService\SigningKeySecret::class)->keyPairManager();
            },

            OneLoginService\SigningKeySecret::class => static function (ServiceLocatorInterface $container): OneLoginService\SigningKeySecret {
                $config = $container->get('config');

                $secretName = $config['onelogin']['signing_keys_secret_name'] ?? null;

                if (!is_string($secretName) || $secretName === '') {
                    throw new \RuntimeException('Missing required config: onelogin.signing_keys_secret_name');
                }

                return new OneLoginService\SigningKeySecret(
                    new SecretsManagerClient($config['onelogin']['secrets_manager']),
                    $container->get('OneLoginPsr16Cache'),
                    $secretName,
                );
            },

            OneLoginService\AuthorisationClientManager::class => static function (ServiceLocatorInterface $container): OneLoginService\AuthorisationClientManager {
                $config = $container->get('config');

                $clientId     = $config['onelogin']['client_id'] ?? null;
                $discoveryUrl = $config['onelogin']['discovery_url'] ?? null;

                if (!is_string($clientId) || $clientId === '') {
                    throw new \RuntimeException('Missing required config: onelogin.client_id');
                }

                if (!is_string($discoveryUrl) || $discoveryUrl === '') {
                    throw new \RuntimeException('Missing required config: onelogin.discovery_url');
                }

                return new OneLoginService\AuthorisationClientManager(
                    $clientId,
                    $discoveryUrl,
                    $container->get(OneLoginService\KeyPairManager::class),
                    new GuzzlePsr18(new GuzzleClient([
                        'headers' => ['User-Agent' => $config['onelogin']['user_agent']],
                    ])),
                    $container->get('OneLoginPsr16Cache'),
                );
            },

            OneLoginService\LogoutTokenVerifier::class => static function (
                ServiceLocatorInterface $container
            ): OneLoginService\LogoutTokenVerifier {
                return new OneLoginService\LogoutTokenVerifier(
                    $container->get(OneLoginService\AuthorisationClientManager::class)
                );
            },

            OneLoginService\FacileAuthorizationServiceAdapter::class => static function (
                ServiceLocatorInterface $container
            ): OneLoginService\FacileAuthorizationServiceAdapter {
                $config = $container->get('config');

                $httpClient = new GuzzlePsr18(new GuzzleClient([
                    'headers' => ['User-Agent' => $config['onelogin']['user_agent']],
                ]));

                $authBuilder = new AuthorizationServiceBuilder();
                $authBuilder->setHttpClient($httpClient);

                $userInfoBuilder = new UserInfoServiceBuilder();
                $userInfoBuilder->setHttpClient($httpClient);

                return new OneLoginService\FacileAuthorizationServiceAdapter(
                    $authBuilder->build(),
                    $userInfoBuilder->build(),
                );
            },
        ],
        'initializers' => [
            function (ServiceLocatorInterface $container, $instance) {
                if ($instance instanceof LoggerAwareInterface) {
                    $instance->setLogger($container->get(LoggerInterface::class));
                }
            },
        ]
    ], // service_manager

    'view_manager' => [
        'display_not_found_reason' => true,
        'display_exceptions'       => true,
        'doctype'                  => 'HTML5',
        'not_found_template'       => 'error/404',
        'exception_template'       => 'error/index',
        'template_map' => [
            'layout/layout'           => __DIR__ . '/../view/layout/layout.phtml',
            'application/index/index' => __DIR__ . '/../view/application/index/index.phtml',
            'error/404'               => __DIR__ . '/../view/error/404.phtml',
            'error/index'             => __DIR__ . '/../view/error/index.phtml',
        ],
        'template_path_stack' => [
            __DIR__ . '/../view',
        ],
        'strategies' => [
            'ViewJsonStrategy',
        ],
    ],

    'laminas-cli' => [
        'commands' => [
            'service-api:generate-stats' => Application\Command\GenerateStatsCommand::class,
            'service-api:account-cleanup' => Application\Command\AccountCleanupCommand::class,
            'service-api:deletion-log-cleanup' => Application\Command\DeletionLogCleanupCommand::class,
            'service-api:lock' => Application\Command\LockCommand::class,
        ],
    ],
];

if (getenv('FIXTURES_ENABLED') === '1' && getenv('OPG_LPA_STACK_ENVIRONMENT') !== 'production') {
    $config['controllers']['aliases']['Application\Controller\Fixture'] = Application\Controller\FixtureController::class;

    $config['router']['routes']['fixtures'] = [
        'type'    => 'Segment',
        'options' => [
            'route'    => '/fixtures',
            'defaults' => ['controller' => 'Application\Controller\Fixture'],
        ],
        'child_routes' => [
            'create-users' => [
                'type'    => 'Segment',
                'options' => [
                    'route'    => '/create-users',
                    'defaults' => [
                        'action' => 'createUsers',
                    ],
                ],
            ],
        ]
    ];
}

return $config;
