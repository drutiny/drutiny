<?php

namespace DrutinyTests;

use Drutiny\Report\Format\Markdown;
use Drutiny\Report\Format\Terminal;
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

    public function testTerminalDecodesHtmlEntitiesBeforeAligningTables(): void
    {
        $terminal = (new \ReflectionClass(Terminal::class))->newInstanceWithoutConstructor();
        $prepare = new \ReflectionMethod(Terminal::class, 'prepareMarkdown');

        $markdown = "| Title | Affected |\n| --- | --- |\n| Don&#039;t | &gt;=1.0,&lt;2.0 |\n| x | y |\n";
        $lines = explode(PHP_EOL, Markdown::formatTables($prepare->invoke($terminal, $markdown)));

        $this->assertSame("| Don't | >=1.0,<2.0 |", trim($lines[2]));
        $this->assertSame(strpos($lines[0], '| Affected'), strpos($lines[2], '| >=1.0'));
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
