<?php

namespace Tpay\Magento\Hyva\Test\Unit\View;

use DOMDocument;
use DOMXPath;
use Magento\Framework\Escaper;
use Magento\Framework\Translate\InlineInterface;
use Magento\Framework\ZendEscaper;
use ReflectionProperty;

trait TemplateRenderingTrait
{
    private static function payload(): string
    {
        return '"><img src=x onerror=alert(1)><script>alert(2)</script>\'';
    }

    private function render(string $template, array $vars): string
    {
        $vars['escaper'] = $this->createEscaper();

        return (static function (string $__file, array $__vars): string {
            extract($__vars);
            ob_start();
            include $__file;

            return (string) ob_get_clean();
        })(__DIR__.'/../../../view/frontend/templates/component/payment/method/'.$template, $vars);
    }

    private function createBlock(array $data): object
    {
        $block = new class () {
            public array $data = [];

            public function getData(string $key)
            {
                return $this->data[$key] ?? null;
            }
        };
        $block->data = $data;

        return $block;
    }

    private function createEscaper(): Escaper
    {
        $escaper = new Escaper();
        $inline = $this->createMock(InlineInterface::class);
        $inline->method('isAllowed')->willReturn(false);
        foreach (['escaper' => new ZendEscaper(), 'translateInline' => $inline] as $name => $value) {
            $property = new ReflectionProperty(Escaper::class, $name);
            $property->setAccessible(true);
            $property->setValue($escaper, $value);
        }

        return $escaper;
    }

    private function parse(string $html): DOMXPath
    {
        $dom = new DOMDocument();
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8"><html><body>'.$html.'</body></html>');
        libxml_clear_errors();

        return new DOMXPath($dom);
    }

    private function assertNoInjectedNodes(DOMXPath $xpath): void
    {
        self::assertSame(0, $xpath->query('//script | //img | //*[@onerror]')->length, 'Injected markup found in rendered template');
    }
}
