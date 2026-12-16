<?php

namespace Drutiny\Twig;

use Drutiny\Helper\GeneratedMarkdown;

/**
 * Renders an expression reference (Drutiny\Mcp\ExpressionReference::build())
 * as Markdown and updates the generated regions of a Markdown file.
 *
 * @see GeneratedMarkdown
 */
class ReferenceMarkdown
{
    public const REGIONS = ['twig-extensions', 'twig-helpers', 'expression-functions'];
    public const COMMAND = 'drutiny expression:reference --update';

    /**
     * @return array<string, string> Markdown keyed by region name.
     */
    public function render(array $reference): array
    {
        return [
            'twig-extensions' => $this->renderExtensions($reference),
            'twig-helpers' => $this->renderHelpers($reference),
            'expression-functions' => $this->renderExpressionFunctions($reference),
        ];
    }

    /**
     * Replace the generated regions in some Markdown.
     *
     * @param array<string, string> $regions
     */
    public function update(string $markdown, array $regions): string
    {
        return GeneratedMarkdown::update($markdown, $regions, self::COMMAND);
    }

    protected function renderExtensions(array $reference): string
    {
        $md = [];
        if (!empty($reference['twig_extensions'])) {
            $md[] = $this->table(['Extension', 'Adds'], array_map(
                fn ($e) => ['`' . substr(strrchr('\\' . $e['service'], '\\'), 1) . '`', $e['description']],
                $reference['twig_extensions']
            ));
        }
        if (!empty($reference['twig_globals'])) {
            $md[] = 'Templates also have these global variables:';
            $md[] = $this->table(['Variable', 'Description'], array_map(
                fn ($g) => ['`' . $g['name'] . '`', $g['description']],
                $reference['twig_globals']
            ));
        }
        return implode("\n\n", $md);
    }

    protected function renderHelpers(array $reference): string
    {
        $md = [];
        foreach (HelperType::cases() as $type) {
            $helpers = $reference['drutiny_' . $type->value] ?? [];
            if (empty($helpers)) {
                continue;
            }
            $md[] = '## ' . $type->label();
            foreach ($helpers as $helper) {
                $md[] = '### ' . $helper['name'] . (isset($helper['deprecated']) ? ' (deprecated)' : '');
                $md[] = '`' . $helper['signature'] . '`';
                $md[] = $helper['description'];
                if (isset($helper['deprecated'])) {
                    $md[] = '**Deprecated:** ' . $helper['deprecated'];
                }
                if (isset($helper['details'])) {
                    $md[] = $helper['details'];
                }
                foreach ($helper['examples'] ?? [] as $example) {
                    $md[] = $this->codeBlock($example['code'], $example['lang']);
                }
            }
        }
        return implode("\n\n", $md);
    }

    protected function renderExpressionFunctions(array $reference): string
    {
        return $this->table(['Function', 'Returns', 'Description'], array_map(
            fn ($f) => ['`' . $f['signature'] . '`', $f['return'], $f['description']],
            $reference['expression_functions'] ?? []
        ));
    }

    protected function table(array $headers, array $rows): string
    {
        return GeneratedMarkdown::table($headers, $rows);
    }

    protected function codeBlock(string $code, string $lang): string
    {
        return GeneratedMarkdown::codeBlock($code, $lang);
    }
}
