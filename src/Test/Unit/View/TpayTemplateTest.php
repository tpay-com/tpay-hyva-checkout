<?php

namespace Tpay\Magento\Hyva\Test\Unit\View;

use PHPUnit\Framework\TestCase;
use Tpay\Magento\Hyva\Payment\Method\Tpay;

class TpayTemplateTest extends TestCase
{
    use TemplateRenderingTrait;

    public function testBankGroupsAreEscaped(): void
    {
        $html = $this->renderWithGroups([
            ['id' => '1" onclick="alert(1)', 'name' => self::payload(), 'img' => 'x" onerror="alert(3)'],
            ['id' => self::payload(), 'name' => '</button><svg onload=alert(5)>', 'img' => 'javascript:alert(4)'],
        ]);
        $xpath = $this->parse($html);

        self::assertSame(0, $xpath->query('//script | //svg | //*[@onclick or @onerror or @onload or @onmouseover]')->length, 'Injected markup found in rendered template');
        self::assertSame(3, $xpath->query('//img')->length);
        $buttons = $xpath->query('//button[@data-group-id]');
        self::assertSame(2, $buttons->length);
        self::assertSame('1" onclick="alert(1)', $buttons->item(0)->getAttribute('data-group-id'));
        self::assertSame('bank-1" onclick="alert(1)', $buttons->item(0)->getAttribute('id'));
        self::assertSame(self::payload(), $buttons->item(1)->getAttribute('data-group-id'));
        self::assertStringContainsString(self::payload(), $buttons->item(0)->textContent);
        self::assertStringContainsString('</button><svg onload=alert(5)>', $buttons->item(1)->textContent);

        $logos = $xpath->query('//img[contains(@class, "tpay-group-logo")]');
        self::assertSame(self::payload(), $logos->item(0)->getAttribute('alt'));
        self::assertStringNotContainsString('javascript:', $logos->item(1)->getAttribute('src'));
    }

    public function testRegularBankGroupIsRenderedUnchanged(): void
    {
        $xpath = $this->parse($this->renderWithGroups([
            ['id' => '150', 'name' => 'BLIK & Co', 'img' => 'https://secure.tpay.com/_/g/150.png?x=1&y=2'],
        ]));

        $button = $xpath->query('//button[@data-group-id]')->item(0);
        self::assertSame('150', $button->getAttribute('data-group-id'));
        self::assertSame('bank-150', $button->getAttribute('id'));
        self::assertStringContainsString('BLIK & Co', $button->textContent);
        $logo = $xpath->query('//img[contains(@class, "tpay-group-logo")]')->item(0);
        self::assertSame('https://secure.tpay.com/_/g/150.png?x=1&y=2', $logo->getAttribute('src'));
        self::assertSame('BLIK & Co', $logo->getAttribute('alt'));
    }

    private function renderWithGroups(array $groups): string
    {
        $magewire = $this->getMockBuilder(Tpay::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getGroups', 'getTerms', 'getRegulations', 'canUseBlikAlias', 'getUseBlik'])
            ->getMock();
        $magewire->method('getGroups')->willReturn($groups);
        $magewire->method('getTerms')->willReturn('https://example.com/terms');
        $magewire->method('getRegulations')->willReturn('https://example.com/regulations');
        $magewire->method('canUseBlikAlias')->willReturn(false);
        $magewire->method('getUseBlik')->willReturn(true);

        return $this->render('tpay.phtml', ['magewire' => $magewire, 'block' => $this->createBlock([])]);
    }
}
