<?php

namespace Drutiny\Report\Format;

final class TerminalMarkdownRenderer
{
    public static function render(string $markdown): string
    {
        $markdown = str_replace(["\r\n", "\r"], "\n", $markdown);
        $lines = explode("\n", $markdown);
        $inCodeBlock = false;

        foreach ($lines as &$line) {
            if (preg_match('/^```/', $line)) {
                $inCodeBlock = !$inCodeBlock;
                $line = '<fg=cyan>' . $line . '</>';
                continue;
            }

            if ($inCodeBlock) {
                $line = '<fg=cyan>' . $line . '</>';
                continue;
            }

            if (preg_match('/^#+.+$/', $line)) {
                $line = '<options=bold;fg=yellow>' . $line . '</>';
            }

            $line = preg_replace('/\*\*(.+?)\*\*/', '<options=bold>$1</>', $line);
        }
        unset($line);

        return implode(PHP_EOL, $lines);
    }
}
