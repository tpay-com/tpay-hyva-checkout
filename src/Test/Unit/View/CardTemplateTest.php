<?php

namespace Tpay\Magento\Hyva\Test\Unit\View;

use PHPUnit\Framework\TestCase;
use Tpay\Magento\Hyva\Payment\Method\TpayCard;

class CardTemplateTest extends TestCase
{
    use TemplateRenderingTrait;

    public function testSavedCardsAndMagewireStateAreEscaped(): void
    {
        $magewire = $this->getMockBuilder(TpayCard::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['canSaveCC', 'getTokens', 'getTerms', 'getRegulations'])
            ->getMock();
        $magewire->method('canSaveCC')->willReturn(true);
        $magewire->method('getTokens')->willReturn([
            ['id' => '1" onclick="alert(3)', 'vendor' => 'visa" onmouseover="alert(4)', 'cardShortCode' => self::payload()],
        ]);
        $magewire->method('getTerms')->willReturn('https://example.com/terms');
        $magewire->method('getRegulations')->willReturn('https://example.com/regulations');
        $magewire->saved = 'new_card';
        $magewire->suffix = self::payload();
        $magewire->type = 'x" onmouseover="alert(5)';

        $html = $this->render('tpay_card.phtml', ['magewire' => $magewire, 'block' => $this->createBlock([])]);
        $xpath = $this->parse($html);

        $this->assertNoInjectedNodes($xpath);
        self::assertSame(0, $xpath->query('//*[@onclick or @onmouseover]')->length);
        $label = $xpath->query('//label[starts-with(@for, "cardN")]')->item(0);
        self::assertNotNull($label);
        self::assertSame('-visa" onmouseover="alert(4)', $label->getAttribute('name'));
        self::assertStringContainsString(self::payload(), $label->textContent);
        self::assertStringContainsString('&lt;script&gt;', $html);
    }
}
