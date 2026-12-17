<?php

namespace DrutinyTests\Console\Style;

use Drutiny\Console\Style\DrutinyStyle;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

class DrutinyStyleTest extends TestCase
{
    private string|false $columns;

    protected function setUp(): void
    {
        $this->columns = getenv('COLUMNS');
    }

    protected function tearDown(): void
    {
        putenv($this->columns === false ? 'COLUMNS' : 'COLUMNS=' . $this->columns);
    }

    public function testBlocksUseFullTerminalWidth(): void
    {
        putenv('COLUMNS=250');
        $message = str_repeat('word ', 35) . 'end';

        $output = new BufferedOutput();
        (new DrutinyStyle(new ArrayInput([]), $output))->error($message);
        $errorOutput = new BufferedOutput();
        (new DrutinyStyle(new ArrayInput([]), $errorOutput))->getErrorStyle()->error($message);

        $this->assertStringContainsString('[ERROR] ' . $message, $output->fetch());
        $this->assertStringContainsString('[ERROR] ' . $message, $errorOutput->fetch());
    }

    public function testBlocksStillWrapOnNarrowTerminals(): void
    {
        putenv('COLUMNS=80');
        $message = str_repeat('word ', 35) . 'end';

        $output = new BufferedOutput();
        (new DrutinyStyle(new ArrayInput([]), $output))->error($message);

        $this->assertStringNotContainsString($message, $output->fetch());
    }
}
