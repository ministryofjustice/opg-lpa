<?php

namespace MakeSharedTest\DataModel\Lpa\Payment;

use DateTime;
use MakeShared\DataModel\Common\EmailAddress;
use MakeShared\DataModel\Lpa\Payment\Payment;
use MakeSharedTest\DataModel\FixturesData;
use MakeSharedTest\DataModel\TestHelper;
use PHPUnit\Framework\TestCase;

class PaymentTest extends TestCase
{
    public function testMap()
    {
        $payment = FixturesData::getPayment();

        $this->assertEquals(82, $payment->get('amount'));
        $this->assertEquals(new \DateTime('2017-03-24T16:21:52.804000+0000'), $payment->get('date'));
        $this->assertEquals('test@payment.com', $payment->get('email'));
    }

    public function testValidation()
    {
        $payment = FixturesData::getPayment();

        $validatorResponse = $payment->validate();
        $this->assertFalse($validatorResponse->hasErrors());
    }

    public function testValidationFailed()
    {
        $payment = new Payment();
        $payment->set('method', 'Invalid');
        $payment->set('amount', -1);
        $payment->set('reference', FixturesData::generateRandomString(33));
        $payment->set('gatewayReference', FixturesData::generateRandomString(65));

        $validatorResponse = $payment->validate();
        $this->assertTrue($validatorResponse->hasErrors());
        $errors = $validatorResponse->getArrayCopy();
        $this->assertEquals(4, count($errors));
        TestHelper::assertNoDuplicateErrorMessages($errors, $this);
        $this->assertNotNull($errors['method']);
        $this->assertNotNull($errors['amount']);
        $this->assertNotNull($errors['reference']);
        $this->assertNotNull($errors['gatewayReference']);
    }

    public function testGetsAndSets()
    {
        $model = new Payment();

        $now = new DateTime();

        $model->setMethod(Payment::PAYMENT_TYPE_CARD)
            ->setEmail(new EmailAddress(['address' => 'test@test.com']))
            ->setAmount(123)
            ->setReference('REF123')
            ->setGatewayReference('GREF123')
            ->setDate($now)
            ->setReducedFeeReceivesBenefits(true)
            ->setReducedFeeAwardedDamages(true)
            ->setReducedFeeLowIncome(true)
            ->setReducedFeeUniversalCredit(true);

        $this->assertEquals(Payment::PAYMENT_TYPE_CARD, $model->getMethod());
        $this->assertEquals(new EmailAddress(['address' => 'test@test.com']), $model->getEmail());
        $this->assertEquals(123, $model->getAmount());
        $this->assertEquals('REF123', $model->getReference());
        $this->assertEquals('GREF123', $model->getGatewayReference());
        $this->assertEquals($now, $model->getDate());
        $this->assertEquals(true, $model->isReducedFeeReceivesBenefits());
        $this->assertEquals(true, $model->isReducedFeeAwardedDamages());
        $this->assertEquals(true, $model->isReducedFeeLowIncome());
        $this->assertEquals(true, $model->isReducedFeeUniversalCredit());
    }

    public function testAmountPaidMismatch()
    {
        $model = (new Payment())->setAmount(82)->setAmountPaid(8200);
        $this->assertFalse($model->amountPaidMismatch());

        $model->setAmountPaid(4100);
        $this->assertTrue($model->amountPaidMismatch());
    }

    public function testAmountPaidMismatchRoundsAmount()
    {
        $model = (new Payment())->setAmount(81.6)->setAmountPaid(8200);
        $this->assertFalse($model->amountPaidMismatch());
    }
}
