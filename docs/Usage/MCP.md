# MCP server

Drutiny can run as a [Model Context Protocol](https://modelcontextprotocol.io)
(MCP) server. This lets AI assistants find policies, audit targets and write
policies for you.

```bash
drutiny mcp:serve
```

The server talks over stdio: it reads JSON-RPC messages from STDIN and writes
responses to STDOUT. Logs go to the Drutiny log file, and any other output
goes to STDERR.

The server is built with the [MCP PHP SDK](https://github.com/modelcontextprotocol/php-sdk).
It supports protocol revisions from `2024-11-05` to `2026-07-28`. Clients
using `2025-06-18` or later also get structured results and links to
resources.

## Client configuration

Add Drutiny to your MCP client's server list. For example:

```json
{
  "mcpServers": {
    "drutiny": {
      "command": "drutiny",
      "args": ["mcp:serve"]
    }
  }
}
```

Use an absolute path to the `drutiny` binary if it isn't on the client's
`PATH`. Use `--language` to set the language of the policies and profiles the
server loads.

## Resources

| URI | Description |
| --- | ----------- |
| `meta://policy_schema` | The JSON Schema for a policy definition. `policyCreate`, `policyUpdate` and `runtimePolicyAudit` use it. |
| `meta://expression_reference` | The functions, filters, tests and variables you can use in policy expressions and messages. The same as the `expressionReference` tool. |
| `policy://<policy_uuid>` | A policy definition. The UUID is URL encoded. You can also use the policy name. |
| `profile://<profile_uuid>` | A profile and the policies it includes. The UUID is URL encoded (local profiles use their file path). You can also use the profile name. |
| `audit://<audit_class>` | An audit class: what it does, the parameters it accepts, the tokens it sets and the policies that use it. The same as the `auditInfo` tool. Use `/` between namespace parts, e.g. `audit://Drutiny/Audit/AbstractAnalysis`, or URL encode the class name, e.g. `audit://Drutiny%5CAudit%5CAbstractAnalysis`. |

The resource list shows every policy, profile and audit class, a page at a
time. After you create or delete a policy, list the resources again to see
the change. Clients on revision `2026-07-28` are told when the list changes.

## Tools

| Tool | Description |
| ---- | ----------- |
| `policySearch(keyword)` | Finds policies whose title, name or tag matches the keyword. Returns links to `policy://` resources. |
| `policyInfo(policy_name)` | Returns a policy definition and the profiles that include it. |
| `policyCreate(policy)` | Creates a policy in the `mcp` source (`~/.drutiny/mcp/policy`). |
| `policyUpdate(policy_name, changes)` | Changes an `mcp` policy. The fields you give replace the old ones. A `null` value removes a field. You can't rename a policy. |
| `policyDelete(policy_name)` | Deletes an `mcp` policy. |
| `policyAudit(policy_name, target, parameters)` | Audits one policy against a target. `parameters` is optional and is merged into the policy's parameters, so you only need to give the ones you change. Keyed parameters, such as `variables`, are merged too. |
| `profileList()` | Lists all profiles with their title, description, source and number of policies. |
| `profileInfo(profile_name)` | Returns a profile and the policies it includes. |
| `profileRun(profile_name, target)` | Runs a profile against a target. |
| `targetTest(target)` | Checks that a target reference is valid and the target loads. |
| `targetInfo(target)` | Returns the target's properties. |
| `runtimePolicyAudit(audit_uri, policy_definition, target)` | Audits a policy definition against a target without saving it. |
| `getAuditResponseTokens(response_id, tokens)` | Returns the raw tokens of an audit result. `tokens` is an optional list of token names to return. |
| `expressionReference()` | Lists the functions, filters, tests and variables you can use in policy expressions and messages. |
| `auditList(keyword)` | Lists the audit classes with a description of each. `keyword` is optional and filters by class name, group or description. |
| `auditInfo(audit_class)` | Returns the documentation of an audit class: what it does, its parameters, the tokens it sets and the policies that use it. The same as the `audit://` resource and `drutiny audit:info`. |

The tools that take a target also accept an optional `uri`. The audit tools
also accept `reporting_period_start`, `reporting_period_end` and
`reporting_timezone`.

Audit results include each policy's outcome, its success or failure message
(with tokens filled in) and the remediation for failures. Errors include the
exception message but not a stack trace. Not applicable results include the
exception message or a `reason`. Twig syntax errors also include a
hint to check `expressionReference`.

To keep results small, they don't include the raw audit tokens. Each result
has a `response_id` and a list of `token_keys` instead. Pass the
`response_id` to `getAuditResponseTokens` to get the tokens. The server keeps
tokens in memory for 5 minutes, then you need to run the audit again.

`profileRun` reports progress after each policy if the client asks for it.

The server runs one tool call or resource read at a time. If a request comes
in while `profileRun` is still running, the server answers that Drutiny is
busy. Wait for the run to finish, then send the request again.

## The mcp policy source

Policies you create with `policyCreate` are saved in the `mcp` policy source,
in `~/.drutiny/mcp/policy` (the `policy.library.mcp` parameter). The CLI loads
them too, so you can run them with `drutiny policy:audit`.

`policyUpdate` and `policyDelete` only work on `mcp` policies. The server
can't change or delete policies from other sources, such as `localfs` or
Composer packages. To change one of those, create a new policy with a
different name. If a `localfs` policy has the same name as an `mcp` policy,
Drutiny uses the `localfs` policy.

When `policyUpdate` saves a file, it drops the comments in it.

`policyInfo` and `policy://` resources show the policy's `source` and its
`location`, such as the file it was loaded from.

## Writing a policy with an assistant

1. Read `meta://policy_schema`. Use `auditList` to find an audit class and
   `auditInfo` (or its `audit://` resource) for the parameters it accepts and
   the tokens it sets. Use `expressionReference` to find the functions you can
   use in expressions.
2. Run `runtimePolicyAudit` against a target and change the definition until
   the result is what you expect.
3. Save the policy with `policyCreate`.
