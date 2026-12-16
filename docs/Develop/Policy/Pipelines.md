# Pipelines

A pipeline gathers data from several audit classes in one policy. Use the
`Drutiny\Audit\AuditAnalysisPipeline` class and list the stages in the
`pipeline` parameter. Each stage runs an analysis class, and its tokens are
stored under the stage's name.

## Example

This policy requests the site's home page, then looks up the domain's DNS
`TXT` records, and fails if the verification code isn't in the DNS records.

````yaml
title: Domain verification record exists
name: Acme:DomainVerification
class: Drutiny\Audit\AuditAnalysisPipeline
description: Our CDN requires a DNS TXT record to verify the domain.
build_parameters:
  verification_code: "'acme-verify=12345'"
  host: domain
parameters:
  pipeline:
    http:
      class: Drutiny\Http\Audit\HttpAnalysis
      parameters:
        ^url: https://{domain}/
      continueIf: http.status_code == 200
    dns:
      class: Drutiny\Audit\DNS\DnsAnalysis
      parameters:
        type: TXT
        ^zone: '{domain}'
        variables:
          verified: dns is not empty and verification_code in dns|json_encode
  failIf: dns.verified is defined and not dns.verified
success: The domain verification record exists.
failure: |
  The domain isn't verified. Add this DNS record:

  ```
  {{ host }} 3600 IN TXT "{{ verification_code }}"
  ```
````

How it works:

1. `build_parameters` sets `verification_code` and `host` tokens that the
   rest of the policy can use. Messages can only use tokens, so `host` copies
   the target's `domain` property into a token.
2. `pipeline` lists the stages in order. The key of each stage is its name.
   You can also write the stages as a list, with a `name` on each.
3. Each stage has:
    - `class`: an audit class that extends `AbstractAnalysis`.
    - `parameters` (optional): the stage's parameters. These can use
      [dynamic parameters](DynamicParameters.md), and `variables` to process
      the stage's results.
    - `continueIf` (optional): a Twig expression. If it is false, the
      pipeline stops after this stage.
4. Each stage's tokens are stored under its name, so the `http` stage's
   `status_code` token is `http.status_code`. Later stages, the policy's own
   `variables` and `failIf`, and the messages can all use them.
5. Stages can use tokens from earlier stages and the target's properties,
   such as `domain`.

Stages only gather data. The pipeline policy's own parameters, such as
`failIf` and `expression`, decide the outcome.
