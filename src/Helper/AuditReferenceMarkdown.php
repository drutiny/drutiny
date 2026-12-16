<?php

namespace Drutiny\Helper;

use Drutiny\Audit\AbstractAnalysis;

/**
 * Renders audit class descriptions (Drutiny\Mcp\AuditReference) as Markdown.
 *
 * Documentation pages use MkDocs conventions: headings with explicit ids
 * (attr_list), admonitions and collapsible examples (admonition and
 * pymdownx.details), and links between classes. audit:info uses plain
 * Markdown that reads well in a terminal.
 */
class AuditReferenceMarkdown
{
    public const REGIONS = ['audit-index', 'audit-classes'];
    public const NAV_REGION = 'audit-reference-nav';
    public const COMMAND = 'drutiny audit:reference';

    /**
     * Pages that classes are rendered on, keyed by class. An empty string is
     * the page being rendered.
     *
     * @var array<string, string>
     */
    private array $pageOf = [];
    private string $currentPage = '';
    private string $pageBase = '';

    /**
     * Render the reference as regions of a single Markdown file.
     *
     * @param array $reference From AuditReference::build().
     * @param string|null $pagesPath When the classes are on separate pages
     *   (see renderPages()), the path to them from this file, e.g.
     *   "Reference/". The audit-index region then links to them.
     * @return array<string, string> Markdown keyed by region name.
     */
    public function render(array $reference, ?string $pagesPath = null): array
    {
        $groups = $this->groups($reference);
        $this->pageOf = [];
        foreach ($groups as $group => $audits) {
            foreach ($audits as $audit) {
                $this->pageOf[$audit['class']] = $pagesPath === null ? '' : self::pageName($group);
            }
        }
        $this->currentPage = '';
        $this->pageBase = $pagesPath ?? '';

        $classes = [];
        foreach ($groups as $group => $audits) {
            $classes[] = GeneratedMarkdown::heading(2, $group);
            foreach ($audits as $audit) {
                $classes[] = $this->renderAudit($audit, 3);
            }
        }

        return [
            'audit-index' => $this->renderIndex($groups, $pagesPath !== null),
            'audit-classes' => implode("\n\n", $classes),
        ];
    }

    /**
     * Render a page for each group of audit classes.
     *
     * @return array<string, string> Markdown keyed by file name.
     */
    public function renderPages(array $reference): array
    {
        $groups = $this->groups($reference);
        $this->pageOf = [];
        foreach ($groups as $group => $audits) {
            foreach ($audits as $audit) {
                $this->pageOf[$audit['class']] = self::pageName($group);
            }
        }
        $this->pageBase = '';

        $pages = [];
        foreach ($groups as $group => $audits) {
            $this->currentPage = self::pageName($group);
            $md = [GeneratedMarkdown::heading(1, $group)];
            $md[] = $this->pageIntro($audits);
            foreach ($audits as $audit) {
                $md[] = $this->renderAudit($audit, 2);
            }
            $pages[$this->currentPage] = implode("\n\n", $md);
        }
        return $pages;
    }

    /**
     * MkDocs nav entries for the pages from renderPages().
     *
     * @param string $path The path to the pages from the docs directory.
     * @return string[] YAML lines.
     */
    public function nav(array $reference, string $path): array
    {
        $lines = [];
        foreach (array_keys($this->groups($reference)) as $group) {
            $lines[] = '- ' . json_encode($group, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . ': ' . $path . self::pageName($group);
        }
        return $lines;
    }

    /**
     * Render one audit class.
     *
     * @param array $audit From AuditReference::describe().
     * @param bool $standalone Render plain Markdown for reading on its own,
     *   e.g. in audit:info: includes the analysis parameters, policies and
     *   filename rather than leaving the shared analysis parameters to
     *   AbstractAnalysis.
     */
    public function renderAudit(array $audit, int $level = 3, bool $standalone = false): string
    {
        $md = [];
        $md[] = GeneratedMarkdown::heading($level, $audit['name'], $standalone ? null : self::anchor($audit['class']));
        $md[] = '`' . $audit['class'] . '`';
        if ($audit['description'] !== '') {
            $md[] = $audit['description'];
        }

        $deprecation = $audit['deprecation'] ?? 'Prefer an analysis class with a policy expression.';
        $warnings = array_filter([
            'Deprecated' => $audit['deprecated'] ? $deprecation : null,
            'Known issue' => $audit['known_issue'] ?? null,
            'Error' => $audit['error'] ?? null,
        ]);

        $facts = [];
        if ($standalone) {
            foreach ($warnings as $title => $text) {
                $facts[] = "**$title:** $text";
            }
        }
        if (isset($audit['extends']) && $audit['extends'] !== 'Drutiny\\Audit') {
            $facts[] = '**Extends:** ' . ($standalone ? '`' . $audit['extends'] . '`' : $this->link($audit['extends']));
        }
        if (isset($audit['version'])) {
            $facts[] = '**Version:** `' . $audit['version'] . '`' . (isset($audit['compatibility']) ? ', compatible with policies for `' . $audit['compatibility'] . '`' : '');
        }
        foreach ($audit['dependencies'] as $dependency) {
            $facts[] = '**Depends on:** `' . $dependency['expression'] . '`';
        }
        foreach ($audit['renamed_from'] as $name) {
            $facts[] = '**Renamed from:** `' . $name . '`';
        }

        if (!$standalone) {
            $types = ['Deprecated' => 'warning', 'Known issue' => 'bug', 'Error' => 'failure'];
            foreach ($warnings as $title => $text) {
                $md[] = GeneratedMarkdown::admonition($types[$title], $title, $text);
            }
        }
        if ($facts) {
            $md[] = '- ' . implode("\n- ", $facts);
        }

        if (isset($audit['details'])) {
            $md[] = trim($audit['details']);
        }

        $sub = $level + 1;
        [$own, $analysis] = $this->partitionParameters($audit);
        // Headings would crowd the table of contents of a documentation page,
        // so label sections in bold there.
        $label = fn (string $text) => $standalone ? GeneratedMarkdown::heading($sub, $text) : "**$text**";
        if ($own) {
            $md[] = $label('Parameters');
            $md[] = $this->parameterTable($own);
        }
        if ($analysis) {
            if ($standalone) {
                $md[] = GeneratedMarkdown::heading($sub, 'Analysis parameters');
                $md[] = 'Inherited from `' . AbstractAnalysis::class . '` to evaluate the gathered tokens.';
                $md[] = $this->parameterTable($analysis);
            } else {
                $md[] = 'Also accepts the ' . $this->link(AbstractAnalysis::class, 'analysis parameters') . ', such as `variables` and `failIf`.';
            }
        }

        if ($audit['tokens']) {
            $md[] = $this->tokens($audit['tokens'], $standalone ? $label('Tokens') : null);
        }

        foreach ($audit['examples'] as $i => $example) {
            $code = GeneratedMarkdown::codeBlock($example['code'], $example['lang']);
            $title = count($audit['examples']) > 1 ? 'Example policy ' . ($i + 1) : 'Example policy';
            $md[] = $standalone
                ? GeneratedMarkdown::heading($sub, $title) . "\n\n" . $code
                : GeneratedMarkdown::admonition('example', $title, $code, true);
        }

        if ($standalone) {
            if (isset($audit['policies'])) {
                $md[] = GeneratedMarkdown::heading($sub, 'Policies');
                $md[] = $audit['policies']
                    ? '- ' . implode("\n- ", array_map(fn ($p) => '`' . $p['name'] . '`' . (isset($p['title']) ? ': ' . $p['title'] : ''), $audit['policies']))
                    : 'No policies use this class.';
            }
            $md[] = 'Defined in `' . $audit['filename'] . '`.';
        }

        return implode("\n\n", $md);
    }

    /**
     * The id of a class's heading, e.g. "drutiny-audit-drupal-moduleanalysis".
     */
    public static function anchor(string $class): string
    {
        return GeneratedMarkdown::slug($class);
    }

    public static function pageName(string $group): string
    {
        return GeneratedMarkdown::slug($group) . '.md';
    }

    /**
     * Group audit classes by their group, with the group containing the base
     * analysis class, which documents the shared analysis parameters, first.
     *
     * @return array<string, array[]>
     */
    public function groups(array $reference): array
    {
        $groups = [];
        foreach ($reference['audits'] as $audit) {
            $groups[$audit['group']][] = $audit;
        }
        uksort($groups, fn ($a, $b) => ($this->hasAnalysisClass($groups[$b]) <=> $this->hasAnalysisClass($groups[$a])) ?: strcasecmp($a, $b));
        return $groups;
    }

    protected function renderIndex(array $groups, bool $pages): string
    {
        $row = fn ($audit) => [
            $this->link($audit['class'], $audit['name']),
            $audit['description'] . ($audit['deprecated'] ? ' *Deprecated.*' : ''),
        ];
        if (!$pages) {
            $rows = [];
            foreach ($groups as $group => $audits) {
                foreach ($audits as $audit) {
                    $rows[] = [$row($audit)[0], $group, $row($audit)[1]];
                }
            }
            return GeneratedMarkdown::table(['Class', 'Group', 'Description'], $rows);
        }
        $md = [];
        foreach ($groups as $group => $audits) {
            $md[] = GeneratedMarkdown::heading(2, "[$group]({$this->pageBase}" . self::pageName($group) . ')', GeneratedMarkdown::slug($group));
            $md[] = GeneratedMarkdown::table(['Class', 'Description'], array_map($row, $audits));
        }
        return implode("\n\n", $md);
    }

    protected function pageIntro(array $audits): string
    {
        if ($this->hasAnalysisClass($audits)) {
            return 'Analysis classes gather data into tokens for a policy to evaluate. Classes that extend '
                . $this->link(AbstractAnalysis::class) . ' accept its analysis parameters, such as `variables`, '
                . '`failIf` and `expression`, which are only listed under it.';
        }
        return 'Use the class name in a policy\'s `class` field. Parameters go in the policy\'s `parameters`, and '
            . 'tokens can be used in its expressions and messages. Run `drutiny audit:info \'<class>\'` for the same documentation.';
    }

    /**
     * Link to the documentation of a class if it is in the reference.
     */
    protected function link(string $class, ?string $text = null): string
    {
        $label = $text ?? '`' . substr(strrchr('\\' . $class, '\\'), 1) . '`';
        if (!isset($this->pageOf[$class])) {
            return $text ?? '`' . $class . '`';
        }
        $page = $this->pageOf[$class];
        $href = ($page === $this->currentPage ? '' : $this->pageBase . $page) . '#' . self::anchor($class);
        return "[$label]($href)";
    }

    /**
     * Split parameters into the class's own and the shared analysis
     * parameters from AbstractAnalysis.
     */
    protected function partitionParameters(array $audit): array
    {
        if ($audit['class'] === AbstractAnalysis::class) {
            return [$audit['parameters'], []];
        }
        $own = $analysis = [];
        foreach ($audit['parameters'] as $parameter) {
            if ($parameter['defined_by'] === AbstractAnalysis::class) {
                $analysis[] = $parameter;
            } else {
                $own[] = $parameter;
            }
        }
        return [$own, $analysis];
    }

    protected function parameterTable(array $parameters): string
    {
        return GeneratedMarkdown::table(['Parameter', 'Type', 'Default', 'Description'], array_map(fn ($p) => [
            '`' . $p['name'] . '`' . ($p['required'] ? ' *(required)*' : ''),
            $p['type'] ?? '',
            $p['default'] === null ? '' : '`' . json_encode($p['default'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . '`',
            $this->parameterDescription($p),
        ], $parameters));
    }

    protected function parameterDescription(array $parameter): string
    {
        $description = [];
        if ($text = trim($parameter['description'])) {
            $description[] = preg_match('/[.!?:]$/', $text) ? $text : "$text.";
        }
        if (!empty($parameter['enums'])) {
            $description[] = 'One of: `' . implode('`, `', $parameter['enums']) . '`.';
        }
        if (isset($parameter['preprocess'])) {
            $description[] = 'Processed with `' . $parameter['preprocess']['prefix'] . '` by default.';
        }
        return implode(' ', $description);
    }

    /**
     * @param string|null $heading A heading to list the tokens under, or
     *   null to label them in bold.
     */
    protected function tokens(array $tokens, ?string $heading): string
    {
        usort($tokens, fn ($a, $b) => strcmp($a['name'], $b['name']));
        $described = array_filter($tokens, fn ($t) => isset($t['description']));
        if ($heading !== null) {
            return $heading . "\n\n- " . implode("\n- ", array_map(
                fn ($t) => '`' . $t['name'] . '`' . (isset($t['description']) ? ': ' . $t['description'] : ''),
                $tokens
            ));
        }
        if (!$described) {
            return '**Tokens:** `' . implode('`, `', array_column($tokens, 'name')) . '`';
        }
        return "**Tokens**\n\n" . GeneratedMarkdown::table(['Token', 'Description'], array_map(
            fn ($t) => ['`' . $t['name'] . '`', $t['description'] ?? ''],
            $tokens
        ));
    }

    private function hasAnalysisClass(array $audits): bool
    {
        return in_array(AbstractAnalysis::class, array_column($audits, 'class'), true);
    }
}
