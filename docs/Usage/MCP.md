# MCP server

Drutiny can run as a [Model Context Protocol](https://modelcontextprotocol.io)
(MCP) server. This lets AI assistants find policies, audit targets and write
policies for you.

```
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
| `policy://<policy_uuid>` | A policy definition. The UUID is URL encoded. You can also use the policy name. |
| `profile://<profile_uuid>` | A profile and the policies it includes. The UUID is URL encoded (local profiles use their file path). You can also use the profile name. |
| `audit://<audit_class>` | An audit class, the parameters it accepts and the policies that use it. Use `/` between namespace parts, e.g. `audit://Drutiny/Audit/AbstractAnalysis`, or URL encode the class name, e.g. `audit://Drutiny%5CAudit%5CAbstractAnalysis`. |

The resource list shows every policy, profile and audit class, a page at a
time. After you create or delete a policy, list the resources again to see
the change. Clients on revision `2026-07-28` are told when the list changes.

## Tools

| Tool | Description |
| ---- | ----------- |
| `policySearch(keyword)` | Finds policies whose title, name or tag matches the keyword. Returns links to `policy://` resources. |
| `policyInfo(policy_name)` | Returns a policy definition and the profiles that include it. |
| `policyCreate(policy)` | Creates a policy in the `localfs` source (`~/.drutiny/policy`). |
| `policyUpdate(policy_name, changes)` | Changes a `localfs` policy. The fields you give replace the old ones. A `null` value removes a field. You can't rename a policy. |
| `policyDelete(policy_name)` | Deletes a `localfs` policy. |
| `policyAudit(policy_name, target)` | Audits one policy against a target. |
| `profileInfo(profile_name)` | Returns a profile and the policies it includes. |
| `profileRun(profile_name, target)` | Runs a profile against a target. |
| `targetTest(target)` | Checks that a target reference is valid and the target loads. |
| `targetInfo(target)` | Returns the target's properties. |
| `runtimePolicyAudit(audit_uri, policy_definition, target)` | Audits a policy definition against a target without saving it. |

The tools that take a target also accept an optional `uri`. The audit tools
also accept `reporting_period_start`, `reporting_period_end` and
`reporting_timezone`.

Audit results include each policy's outcome, its success or failure message
(with tokens filled in), the remediation for failures and the raw audit
tokens.

`profileRun` reports progress after each policy if the client asks for it.

The server runs one tool call or resource read at a time. If a request comes
in while `profileRun` is still running, the server answers that Drutiny is
busy. Wait for the run to finish, then send the request again.

!!! note
    `policyUpdate` and `policyDelete` only work on `localfs` policies. They
    can't change policies from Composer packages (in `vendor/`). When
    `policyUpdate` saves a file, it drops the comments in it.

## Writing a policy with an assistant

1. Read `meta://policy_schema` and the `audit://` resource for the audit class
   you want to use.
2. Run `runtimePolicyAudit` against a target and change the definition until
   the result is what you expect.
3. Save the policy with `policyCreate`.
