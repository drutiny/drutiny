<?php

namespace DrutinyTests;

use Drutiny\Report\Format\TerminalMarkdownRenderer;
use PHPUnit\Framework\TestCase;

class TerminalMarkdownRendererTest extends TestCase
{
    public function testRendersMarkdownStyles(): void
    {
        $rendered = TerminalMarkdownRenderer::render("# Heading\n\nA **bold** phrase.");

        $this->assertSame(
            '<options=bold;fg=yellow># Heading</>' . PHP_EOL . PHP_EOL . 'A <options=bold>bold</> phrase.',
            $rendered
        );
    }

    public function testRendersCodeFencesAndContentInCyan(): void
    {
        $rendered = TerminalMarkdownRenderer::render("```php\n<?php echo 'hello';\n```");

        $this->assertSame(
            "<fg=cyan>```php</>" . PHP_EOL . "<fg=cyan><?php echo 'hello';</>" . PHP_EOL . '<fg=cyan>```</>',
            $rendered
        );
    }
}
