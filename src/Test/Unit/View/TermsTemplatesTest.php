<?php

namespace Tpay\Magento\Hyva\Test\Unit\View;

use PHPUnit\Framework\TestCase;
use Tpay\Magento\Hyva\Payment\Method\Tpay;
use Tpay\Magento\Hyva\Payment\Method\TpayCard;
use Tpay\Magento\Hyva\Payment\Method\TpayGeneric;
use Tpay\Magento\Hyva\ViewModel\TpayCards;

class TermsTemplatesTest extends TestCase
{
    use TemplateRenderingTrait;

    public function testTermsCheckboxIdsAreUniqueOnTheCheckoutPage(): void
    {
        $html = $this->renderTpay().$this->renderCard().$this->renderGeneric('checkout.payment.method.generic-12').$this->renderGeneric('checkout.payment.method.generic-34');
        $xpath = $this->parse('<div>'.$html.'</div>');

        $ids = [];
        foreach ($xpath->query('//input[@name="accept_tos"]') as $input) {
            $ids[] = $input->getAttribute('id');
            self::assertSame(1, $xpath->query('//label[@for="'.$input->getAttribute('id').'"]')->length);
        }
        self::assertCount(4, $ids);
        self::assertSame($ids, array_unique($ids));
    }

    public function testExternalLinksDoNotGetTheOpener(): void
    {
        $xpath = $this->parse('<div>'.$this->renderTpay().$this->renderCard().$this->renderGeneric('generic').'</div>');

        $links = $xpath->query('//a[@target="_blank"]');
        self::assertSame(6, $links->length);
        foreach ($links as $link) {
            self::assertSame('noopener noreferrer', $link->getAttribute('rel'));
        }
    }

    public function testCardFormAcceptsFourDigitCvcAndReadsTheCheckboxState(): void
    {
        $viewModel = $this->createMock(TpayCards::class);
        $viewModel->method('getPublicKey')->willReturn('a2V5');
        $viewModel->method('canSaveCC')->willReturn(true);
        $xpath = $this->parse($this->render('tpay_card_form.phtml', ['block' => $this->createBlock(['viewModel' => $viewModel])]));

        self::assertSame('4', $xpath->query('//input[@id="cvc"]')->item(0)->getAttribute('maxlength'));
        $checkbox = $xpath->query('//input[@id="card_save"]')->item(0);
        self::assertFalse($checkbox->hasAttribute(':value'), 'the value attribute is not the checkbox state');

        $script = (string) file_get_contents(__DIR__.'/../../../view/frontend/templates/component/payment/method/tpay-csp-js.phtml');
        self::assertStringContainsString("this.save = this.\$el.checked ? 'on' : false;", $script);
        foreach (['amex', 'jcb', 'dinersclub'] as $vendor) {
            self::assertStringContainsString("return '".$vendor."';", $script, 'vendor accepted by the base module');
        }
    }

    private function renderTpay(): string
    {
        $magewire = $this->getMockBuilder(Tpay::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getGroups', 'getTerms', 'getRegulations', 'canUseBlikAlias', 'getUseBlik'])
            ->getMock();
        $magewire->method('getGroups')->willReturn([]);
        $magewire->method('getTerms')->willReturn('https://example.com/terms');
        $magewire->method('getRegulations')->willReturn('https://example.com/regulations');

        return $this->render('tpay.phtml', ['magewire' => $magewire, 'block' => $this->createBlock([])]);
    }

    private function renderCard(): string
    {
        $magewire = $this->getMockBuilder(TpayCard::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['canSaveCC', 'getTokens', 'getTerms', 'getRegulations'])
            ->getMock();
        $magewire->method('getTerms')->willReturn('https://example.com/terms');
        $magewire->method('getRegulations')->willReturn('https://example.com/regulations');

        return $this->render('tpay_card.phtml', ['magewire' => $magewire, 'block' => $this->createBlock([])]);
    }

    private function renderGeneric(string $nameInLayout): string
    {
        $magewire = $this->getMockBuilder(TpayGeneric::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getTerms', 'getRegulations'])
            ->getMock();
        $magewire->method('getTerms')->willReturn('https://example.com/terms');
        $magewire->method('getRegulations')->willReturn('https://example.com/regulations');

        $block = new class ($nameInLayout) {
            public function __construct(
                private string $name
                // phpcs:ignore Squiz.WhiteSpace.ScopeClosingBrace.ContentBefore
            ) {}

            public function getNameInLayout(): string
            {
                return $this->name;
            }
        };

        return $this->render('tpay_generic.phtml', ['magewire' => $magewire, 'block' => $block]);
    }
}
