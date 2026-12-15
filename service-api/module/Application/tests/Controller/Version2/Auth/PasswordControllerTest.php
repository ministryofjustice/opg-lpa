<?php

namespace ApplicationTest\Controller\Version2\Auth;

use Application\Controller\Version2\Auth\PasswordController;
use Application\Library\ApiProblem\ApiProblem;
use Application\Model\Service\Password\Service as PasswordService;
use Application\Library\Http\Response\Json;
use Application\Model\Service\Password\Service;
use Mockery;

class PasswordControllerTest extends AbstractAuthControllerTestCase
{
    public function setUp(): void
    {
        $this->service = Mockery::mock(Service::class);

        parent::setUp();
    }

    private function getPasswordController(array $requestContent = []): PasswordController
    {
        return $this->dispatchController(
            new PasswordController($this->service, $this->metrics, $this->logger),
            $requestContent,
        );
    }

    public function testChangeActionFailedNoNewPassword()
    {

        /** @var PasswordController $controller */
        $controller = $this->getPasswordController();

        /** @var ApiProblem $result */
        $result = $controller->changeAction();

        $this->assertInstanceOf(ApiProblem::class, $result);

        $data = $result->toArray();

        $this->assertEquals(400, $data['status']);
        $this->assertEquals('Missing New Password', $data['detail']);
    }

    public function testChangeActionWithToken()
    {
        $newPassword = 'NewP@55word';
        $passwordToken = 'qwertyuiopoiuytrewq';

        $this->service->shouldReceive('updatePasswordUsingToken')
            ->with($passwordToken, $newPassword)
            ->andReturnNull()
            ->once();

        $this->metrics->shouldReceive('userResetLegacyAccountPassword')->once();

        /** @var PasswordController $controller */
        $controller = $this->getPasswordController([
            'newPassword'     => $newPassword,
            'passwordToken'   => $passwordToken,
        ]);

        $result = $controller->changeAction();

        $this->assertInstanceOf(Json::class, $result);
    }

    public function testChangeActionWithTokenFailedNoPasswordToken()
    {
        $newPassword = 'P@55word';

        /** @var PasswordController $controller */
        $controller = $this->getPasswordController([
            'newPassword'     => $newPassword,
        ]);

        /** @var ApiProblem $result */
        $result = $controller->changeAction();

        $this->assertInstanceOf(ApiProblem::class, $result);

        $data = $result->toArray();

        $this->assertEquals(400, $data['status']);
        $this->assertEquals('token required', $data['detail']);
    }

    public function testChangeActionWithTokenFailedInvalidPasswordToken()
    {
        $newPassword = 'P@55word';
        $passwordToken = 'invalidPswdTok';

        $this->service->shouldReceive('updatePasswordUsingToken')
            ->with($passwordToken, $newPassword)
            ->andReturn('invalid-token')
            ->once();

        /** @var PasswordController $controller */
        $controller = $this->getPasswordController([
            'newPassword'     => $newPassword,
            'passwordToken'   => $passwordToken,
        ]);

        /** @var ApiProblem $result */
        $result = $controller->changeAction();

        $this->assertInstanceOf(ApiProblem::class, $result);

        $data = $result->toArray();

        $this->assertEquals(400, $data['status']);
        $this->assertEquals('Invalid passwordToken', $data['detail']);
    }

    public function testChangeActionWithTokenFailedInvalidPassword()
    {
        $newPassword = 'InvalidP@55word';
        $passwordToken = 'qwertyuiopoiuytrewq';

        $this->service->shouldReceive('updatePasswordUsingToken')
            ->with($passwordToken, $newPassword)
            ->andReturn('invalid-password')
            ->once();

        /** @var PasswordController $controller */
        $controller = $this->getPasswordController([
            'newPassword'     => $newPassword,
            'passwordToken'   => $passwordToken,
        ]);

        /** @var ApiProblem $result */
        $result = $controller->changeAction();

        $this->assertInstanceOf(ApiProblem::class, $result);

        $data = $result->toArray();

        $this->assertEquals(400, $data['status']);
        $this->assertEquals('Invalid password', $data['detail']);
    }

    public function testChangeActionWithTokenFailedUnknownError()
    {
        $newPassword = 'NewP@55word';
        $passwordToken = 'qwertyuiopoiuytrewq';

        $this->service->shouldReceive('updatePasswordUsingToken')
            ->with($passwordToken, $newPassword)
            ->andReturn('Big error')
            ->once();

        /** @var PasswordController $controller */
        $controller = $this->getPasswordController([
            'newPassword'     => $newPassword,
            'passwordToken'   => $passwordToken,
        ]);

        /** @var ApiProblem $result */
        $result = $controller->changeAction();

        $this->assertInstanceOf(ApiProblem::class, $result);

        $data = $result->toArray();

        $this->assertEquals(400, $data['status']);
        $this->assertEquals('Unknown error: Big error', $data['detail']);
    }

    public function testResetActionActivationToken()
    {
        $username = 'user@name.com';
        $resetToken = 'resetTok';

        $resetReturnData = [
            'activation_token' => $resetToken
        ];

        $this->service->shouldReceive('generateToken')
            ->with($username)
            ->andReturn($resetReturnData)
            ->once();

        $this->logger->shouldReceive('info')
            ->with('Password reset token requested', [
                'username' => $username
            ]);

        /** @var PasswordController $controller */
        $controller = $this->getPasswordController([
            'username' => $username,
        ]);

        $result = $controller->resetAction();

        $this->assertInstanceOf(Json::class, $result);
    }

    public function testResetActionNormalToken()
    {
        $username = 'user@name.com';

        $resetToken = 'resetTok';

        $resetReturnData = [
            'token' => $resetToken
        ];

        $this->service->shouldReceive('generateToken')
            ->with($username)
            ->andReturn($resetReturnData)
            ->once();

        $this->logger->shouldReceive('info')
            ->with('Password reset token requested', [
                'username' => $username
            ]);

        /** @var PasswordController $controller */
        $controller = $this->getPasswordController([
            'username' => $username,
        ]);

        $result = $controller->resetAction();

        $this->assertInstanceOf(Json::class, $result);
    }

    public function testResetActionFailedNoUsername()
    {
        /** @var PasswordController $controller */
        $controller = $this->getPasswordController();

        /** @var ApiProblem $result */
        $result = $controller->resetAction();

        $this->assertInstanceOf(ApiProblem::class, $result);

        $data = $result->toArray();

        $this->assertEquals(400, $data['status']);
        $this->assertEquals('username must be passed', $data['detail']);
    }

    public function testResetActionReturns403ForAOneLoginAccount()
    {
        $username = 'linked@name.com';

        $this->service->shouldReceive('generateToken')
            ->with($username)
            ->andReturn(PasswordService::ACCOUNT_USES_ONE_LOGIN)
            ->once();

        $this->metrics->shouldReceive('userRefusedPasswordReset')->once();

        /** @var PasswordController $controller */
        $controller = $this->getPasswordController([
            'username' => $username,
        ]);

        $result = $controller->resetAction();

        $this->assertInstanceOf(ApiProblem::class, $result);
        $this->assertEquals(403, $result->toArray()['status']);
    }

    public function testResetActionFailedUserNotFound()
    {
        $username = 'user@name.com';

        $this->service->shouldReceive('generateToken')
            ->with($username)
            ->andReturn('user-not-found')
            ->once();

        $this->logger->shouldReceive('warning')
            ->with('Password reset request for unknown user', [
                'username' => $username
            ]);

        /** @var PasswordController $controller */
        $controller = $this->getPasswordController([
            'username' => $username,
        ]);

        /** @var ApiProblem $result */
        $result = $controller->resetAction();

        $this->assertInstanceOf(ApiProblem::class, $result);

        $data = $result->toArray();

        $this->assertEquals(404, $data['status']);
        $this->assertEquals('User not found', $data['detail']);
    }
}
