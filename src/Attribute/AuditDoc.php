<?php

namespace Drutiny\Attribute;

use Attribute;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;

/**
 * Documents an audit class for policy authors.
 *
 * Parameters, version, parent class, dependencies and deprecation are read
 * from the class itself. This attribute adds what the code can't say. The
 * documentation is shown by audit:info, the MCP auditInfo tool and audit://
 * resources, and the generated docs/Develop/Audit/Reference.md.
 */
#[Attribute(Attribute::TARGET_CLASS)]
#[Autoconfigure(autowire: false)]
class AuditDoc
{
    /**
     * @param string $description One or two sentences describing what the audit gathers or checks.
     * @param string|null $group The section of the audit reference to list the class under, e.g. "Drupal".
     *   Derived from the class namespace when omitted.
     * @param string|null $details Further Markdown documentation, e.g. requirements or how to use the tokens.
     * @param array<int|string, string> $tokens The main tokens the audit sets for use in expressions and
     *   messages. A list of names, or descriptions keyed by name.
     * @param array $examples Example policy YAML, each a string or a map with "code" and an optional "lang".
     * @param string|null $knownIssue A known problem that stops the audit from working as expected.
     */
    public function __construct(
        public readonly string $description,
        public readonly ?string $group = null,
        public readonly ?string $details = null,
        public readonly array $tokens = [],
        public readonly array $examples = [],
        public readonly ?string $knownIssue = null,
    ) {
    }
}
