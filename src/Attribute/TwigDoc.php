<?php

namespace Drutiny\Attribute;

use Attribute;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;

/**
 * Documents a method registered with #[AsTwigFilter], #[AsTwigFunction] or
 * #[AsTwigTest].
 *
 * The same keys are used for helpers declared in twig.drutiny.yml. The
 * documentation is shown by expression:reference, the MCP expressionReference
 * tool and the generated sections of docs/Develop/Policy/TwigExtensions.md.
 */
#[Attribute(Attribute::TARGET_METHOD)]
#[Autoconfigure(autowire: false)]
class TwigDoc
{
    /**
     * @param string $description One sentence describing the helper.
     * @param string|null $signature How the helper is used, e.g. "value|extract('/regex/', group = 0)".
     *   Derived from the method's parameters when omitted.
     * @param string|null $details Further Markdown documentation.
     * @param array $examples Examples, each a string of YAML or a map with "code" and an optional "lang".
     * @param string|null $deprecated Why the helper is deprecated and what to use instead.
     */
    public function __construct(
        public readonly string $description,
        public readonly ?string $signature = null,
        public readonly ?string $details = null,
        public readonly array $examples = [],
        public readonly ?string $deprecated = null,
    ) {
    }
}
