# Drutiny 4.x consolidation — deferred TODO

The `4.x` branch folds the satellite plugins into the single `drutiny/drutiny`
package (history preserved under `packages/*`), moves their dependencies to
`suggest` with per-package dependency gating, and ports the plugin code to the
4.x core API. `bin/drutiny` boots as `4.x-dev` and core `phpunit` is green.

The following steps are intentionally **NOT done yet** and are tracked here.

## Scope reference

**Folded into `packages/*` (11):** acquia, aws, bulk, cloudflare, codeclimate,
domo, junit, local-php-security-checker, page-speed-insights, pantheon,
plugin-distro-common.

**Already in core `src/` — not re-folded, still to be archived/conflicted (3):**
http, plugin-drupal-7, plugin-drupal-8.

**Archive + conflict only, no code folded (2):** drutiny-legacy (clashing
`drutiny/drutiny` package name), project-dev (`type: project` scaffold).

**Excluded entirely — leave as their own repos, do NOT touch (3):**
drutiny/content (2.x-only, not 3.6.x compatible — legacy schema), sumologic,
drutiny.github.io.

## Deferred outward actions (need owner go-ahead; archiving touches 16 repos)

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
  acquia/cloudflare/pantheon/aws need live credentials + their gated
  dependencies installed to exercise real audits.
- **acquia:** the legacy expression-language function was removed (API no longer
  exists in core); `CloudBridge::loadRemoteBridge()` was neutralized to a no-op
  (core's `RemoteService` transport was removed — needs a port to the current
  transport API).
- **page-speed-insights:** legacy, no PSR-4 autoload and a `drutiny.config.yml`
  that the 4.x discovery glob doesn't pick up — effectively inert. Port or drop.
- **local-php-security-checker:** `type: composer-plugin` folded as a library;
  its Composer-plugin hook behavior is inactive in the monolith. Needs rework if
  that functionality is still wanted.
- **bulk:** gate requires BOTH `php-amqplib/php-amqplib` and `aws/aws-sdk-php`
  (the SQS service type-hints `Aws\Sqs\SqsClient`). Consider splitting so the
  AMQP transport can activate without the AWS SDK.
