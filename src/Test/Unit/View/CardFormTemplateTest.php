<?php

namespace Tpay\Magento\Hyva\Test\Unit\View;

use PHPUnit\Framework\TestCase;
use Tpay\Magento\Hyva\ViewModel\TpayCards;

class CardFormTemplateTest extends TestCase
{
    use TemplateRenderingTrait;

    public function testCardFormEscapesRsaKey(): void
    {
        $viewModel = $this->createMock(TpayCards::class);
        $viewModel->method('getPublicKey')->willReturn(self::payload());
        $viewModel->method('canSaveCC')->willReturn(true);
        $block = $this->createBlock(['viewModel' => $viewModel]);

        $html = $this->render('tpay_card_form.phtml', ['block' => $block]);
        $xpath = $this->parse($html);

        $this->assertNoInjectedNodes($xpath);
        $form = $xpath->query('//div[@id="card_payment_form"]')->item(0);
        self::assertNotNull($form);
        self::assertSame(self::payload(), $form->getAttribute('data-rsa'));
        self::assertSame(1, $xpath->query('//input[@id="card_number"]')->length);
    }
}
