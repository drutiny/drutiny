<?php

namespace Drutiny\Report\Format;

use Drutiny\Attribute\AsFormat;
use Drutiny\Report\RenderedReport;
use Drutiny\Report\Report;

#[AsFormat(
    name: 'terminal',
    extension: 'md'
)]
class Terminal extends Markdown
{
    /**
     * Change the report template to use a profile dependency report format.
     */
    public function setDependencyReport()
    {
        $this->definition = $this->definition->with(content: $this->loadTwigTemplate('report/dependency'));
    }

    /**
     * Twig autoescapes variables for HTML, which is safe for markdown and HTML
     * but leaves entities like &gt; and &#039; in terminal output. Decode them
     * before tables are aligned so column widths match what is displayed.
     */
    protected function prepareMarkdown(string $markdown): string
    {
        return html_entity_decode($markdown, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /**
     * {@inheritdoc}
     */
    public function render(Report $report):RenderedReport
    {
        parent::render($report);
        $this->buffer->write(TerminalMarkdownRenderer::render($this->buffer->fetch()));
        return new RenderedReport('terminal', $this->buffer);
    }
}
