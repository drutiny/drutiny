# Drutiny 4.x consolidation — deferred TODO

The `4.x` branch folds the satellite plugins into the single `drutiny/drutiny`
package (history preserved under `packages/*`), moves their dependencies to
`suggest` with per-package dependency gating, and ports the plugin code to the
4.x core API. `bin/drutiny` boots as `4.x-dev` and core `phpunit` is green.

The following steps are intentionally **NOT done yet** and are tracked here.

## Scope reference

**Folded into `packages/*` (7):** aws, bulk, cloudflare, codeclimate, domo,
junit, pantheon. Packages declare optional dependencies in their `package.yml`
gate and the root `composer.json` `suggest` list; they have no `composer.json`
of their own.

**Removed after folding:** plugin-distro-common (not needed).

**Removed after folding (3):** acquia (closed-sourced/discontinued — should not
have been folded), page-speed-insights (empty 2.x stub, no code),
local-php-security-checker (replaced by the core `Composer:SecurityAudit` audit
using `composer audit`).

**Already in core `src/` — not re-folded, still to be archived/conflicted (3):**
http, plugin-drupal-7, plugin-drupal-8.

**Archive + conflict only, no code folded (2):** drutiny-legacy (clashing
`drutiny/drutiny` package name), project-dev (`type: project` scaffold).

**Excluded entirely — leave as their own repos, do NOT touch (3):**
drutiny/content (2.x-only, not 3.6.x compatible — legacy schema), sumologic,
drutiny.github.io.

## Deferred outward actions (need owner go-ahead; archiving touches 16 repos)

> **Note:** three of the repos below are no longer folded into 4.x (see the
> functional follow-ups): **plugin-acquia** is closed-source/discontinued (no
> public archiving/conflict needed), and **page-speed-insights** and
> **local-php-security-checker** were removed (the latter replaced by the core
> `Composer:SecurityAudit`). `drutiny/drutiny` no longer declares a `conflict`
> for any of the three, so step 2's `^4` conflict does not apply to them; you
> may still archive/abandon page-speed-insights and local-php-security-checker
> to signal discontinuation.

1. **Push `4.x`** to `origin` (no outward side effects; does not change the
   default branch).
2. **Conflict commits (before archiving — archived repos are read-only):** for
   each of the 16 repos below, add `"conflict": { "drutiny/drutiny": "^4" }` to
   `composer.json` on its default branch, commit, push. The constraint is `^4`
   only, so existing 3.x users are unaffected.
3. **Archive the 16 repos** (reversible via `gh api -X PATCH repos/drutiny/<r>
   -f archived=false`):
   `bulk, plugin-acquia, cloudflare, plugin-pantheon, aws, codeclimate, junit,
   local-php-security-checker, http, plugin-drupal-7, plugin-drupal-8,
   plugin-distro-common, domo, page-speed-insights, drutiny-legacy, project-dev`.
4. **Optional — Packagist `abandoned` markers:** mark each of the 16 as
   `abandoned` pointing to `drutiny/drutiny`. This is what actually tells
   downstream users to migrate (Composer prints an abandonment notice); GitHub
   archiving alone does not. Existing 3.x installs keep working either way.

### Archiving impact (for reference)
- Archiving is read-only, not deletion: all tags/releases/branches stay
  public and installable; Packagist keeps serving existing versions.
- `drutiny/drutiny` itself is NOT archived; `3.6.x` stays active and releasable.
- The `^4` conflict does not match `3.6.x`, so 3.x users installing the
  satellites alongside `drutiny/drutiny:^3` see no conflict.
- Trade-off: archived satellites can no longer cut new releases.

## Known functional follow-ups (code compiles/boots; not functionally verified)

- Plugin ports are signature/boot-correct but **not** functionally tested —
  cloudflare/pantheon/aws need live credentials + their gated dependencies
  installed to exercise real audits.
- ~~**acquia:** …port to the current transport API.~~ **Removed.** The acquia
  plugin was closed-sourced and discontinued and should never have been folded
  into 4.x. `packages/acquia` is deleted along with its composer.json autoload,
  autoload-dev, `conflict` and `suggest` entries (fiasco/cloud-api-sdk-php,
  zumba/amplitude-php, loophp/phposinfo) and the docs plugin link.
- ~~**page-speed-insights:** …Port or drop.~~ **Removed.** The package contained
  no source (a 2.x stub only). `packages/page-speed-insights` is deleted along
  with its `conflict` and `suggest` (dsentker/phpinsights) entries.
- ~~**local-php-security-checker:** …Needs rework if that functionality is still
  wanted.~~ **Replaced.** `composer audit` (built into Composer 2.4+) superseded
  the fabpot/local-php-security-checker binary. `packages/local-php-security-checker`
  is deleted and replaced by a core audit `Drutiny\Audit\Composer\SecurityAudit`
  (runs `composer audit --format=json --locked` on the target, exposes advisories
  /abandoned packages/severity counts) plus a shipped policy
  `Policies/ComposerSecurityAudit.policy.yml` (`Composer:SecurityAudit`, fails on
  any advisory, renders a severity breakdown + advisory table). Verified against
  a clean project (pass) and a deliberately vulnerable lock (fail, 11 advisories).
- ~~**bulk:** gate requires BOTH `php-amqplib/php-amqplib` and `aws/aws-sdk-php`
  (the SQS service type-hints `Aws\Sqs\SqsClient`). Consider splitting so the
  AMQP transport can activate without the AWS SDK.~~ **Done.** The two
  transports are now decoupled: `package.yml` uses a new `requires_any:` gate
  (added to `Kernel::findExtensionConfigFiles` — activates when *at least one*
  listed package is installed), and each transport's services are registered
  conditionally in `packages/bulk/drutiny.php` on `class_exists`. AMQP activates
  with just `php-amqplib`; SQS activates with just `aws/aws-sdk-php` (its
  previously-unautowirable `SqsClient` is now built from drutiny settings via
  `SqsClientFactory`). Verified booting all four install combinations; still
  needs a live queue to exercise end-to-end.
