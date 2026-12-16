# Bundled audit classes

This page lists the audit classes that ship with Drutiny 4, including the
[bundled packages](../../Usage/Packages.md). Use the class name in a policy's
`class` field.

For the current parameters of any audit class, including ones from other
extensions, run:

```
drutiny audit:list
drutiny audit:info 'Drutiny\Audit\Drupal\ModuleAnalysis'
```

Classes that extend `AbstractAnalysis` also accept its
[analysis parameters](../Policy/GettingStarted.md#parameters-for-abstractanalysis)
(`variables`, `failIf`, `expression` and so on). These are listed once, under
`AbstractAnalysis`, and left out of the other tables.

The tokens listed for each class are the main ones it sets. To see every
token an audit sets, run the policy with `-vvv` or render a `json` report.

## Analysis and utilities

### AbstractAnalysis

`Drutiny\Audit\AbstractAnalysis`

The base analysis class. Gathers nothing itself: policies use `variables`, `failIf`, `expression` and the other parameters below to evaluate target properties and other tokens. Most audits extend it.

- Version 2.1.

Parameter | Type | Default | Description
--------- | ---- | ------- | -----------
`expression` | string | `"true"` | Twig syntax to evaluate audit data into an outcome.
`variables` | hash | `[]` | A keyed array of expressions to set variables before evaluating the passing expression.
`syntax` | string | `"expression_language"` | Which syntax to use. Options: twig or expression_language. One of: `twig`, `expression_language`.
`not_applicable` | string | `"false"` | An expression that if returns true, will render the policy as not applicable.
`fail_on_error` | boolean | `false` | Set to true if you want an error during data gathering to result in a failure.
`omitIf` | string |  | Omit policy if twig expression returns true after data is gathered but before the variables parameter is rendered.
`failIf` | string |  | Fail policy if twig expression returns true.
`warningIf` | string |  | Add warning to outcome if expression return true.
`severityCriticalIf` | string |  | Change the policy severity to Critical if policy outcome is a failure and this expression is true.
`severityHighIf` | string |  | Change the policy severity to High if policy outcome is a failure and this expression is true. Cannot lower severity if severity is higher.
`severityNormalIf` | string |  | Change the policy severity to Normal if policy outcome is a failure and this expression is true. Cannot lower severity if severity is higher.

Tokens: `exception`, `exception_type`.

### AuditAnalysisPipeline

`Drutiny\Audit\AuditAnalysisPipeline`

Gathers data from several analysis classes in turn. See [Pipelines](../Policy/Pipelines.md).

- Extends `Drutiny\Audit\AbstractAnalysis`.

Parameter | Type | Default | Description
--------- | ---- | ------- | -----------
`pipeline` | hash |  | The stages to run, in order. Each stage has a `class`, optional `parameters`, an optional `continueIf` expression and a `name` (or uses its key as the name). **Required.**

### AuditResponseAnalysis

`Drutiny\Audit\AuditResponseAnalysis`

Audits the target against another policy and exposes its `AuditResponse` as the `response` token. Used by the `Policy.*` expression functions.

- Extends `Drutiny\Audit\AbstractAnalysis`.

Parameter | Type | Default | Description
--------- | ---- | ------- | -----------
`policy` |  |  | The name of the policy to evaluate. **Required.**

Tokens: `response`.

### RuntimeAnalysis

`Drutiny\Audit\RuntimeAnalysis`

Loads services tagged `audit.runtime` into tokens so policies can call them. See [The service container](../Extending/Container.md#service-tags).

- Extends `Drutiny\Audit\AbstractAnalysis`.

Parameter | Type | Default | Description
--------- | ---- | ------- | -----------
`services` | hash | `[]` | A keyed list of service IDs to load into the policy runtime. Only services tagged "audit.runtime" can be loaded.

## Composer

### SecurityAudit

`Drutiny\Audit\Composer\SecurityAudit`

Runs `composer audit --format=json --locked` on the target and exposes the advisories, abandoned packages and severity counts. Used by the bundled `Composer:SecurityAudit` policy.

- Extends `Drutiny\Audit\AbstractAnalysis`.

Parameter | Type | Default | Description
--------- | ---- | ------- | -----------
`directory` | string | `"."` | The working directory to run `composer audit` in (where composer.json/composer.lock live). Supports target property replacement, e.g. %root%. Processed with `^` by default.
`composer_bin` | string | `"composer"` | The composer executable to invoke on the target.
`abandoned` | string | `"report"` | How to treat abandoned packages: "report" (include in data, default), "fail" (treat as an advisory) or "ignore".

Tokens: `abandoned`, `abandoned_count`, `advisories`, `advisories_by_package`, `advisory_count`, `error`, `severity_counts`.

## Drupal

### DatabaseSize

`Drutiny\Audit\Database\DatabaseSize`

Checks the size of the Drupal database.

Parameter | Type | Default | Description
--------- | ---- | ------- | -----------
`max_size` |  |  | Fail the audit if the database size is greater than this value.
`warning_size` |  |  | Issue a warning if the database size is greater than this value.

Tokens: `db`, `size`.

### ComposerAnalysis

`Drutiny\Audit\Drupal\ComposerAnalysis`

Reads the site's `composer.lock` file into tokens.

- Extends `Drutiny\Audit\AbstractAnalysis`.

Tokens: `has_composer_lock`.

### ComposerModuleAnalysis

`Drutiny\Audit\Drupal\ComposerModuleAnalysis`

Lists Drupal modules with their Composer package information.

- Extends `Drutiny\Audit\AbstractAnalysis`.

Tokens: `modules`.

### ContainerParameterAnalysis

`Drutiny\Audit\Drupal\ContainerParameterAnalysis`

Reads the Drupal service container parameters.

- Extends `Drutiny\Audit\AbstractAnalysis`.

Tokens: `params`.

### IniGet

`Drutiny\Audit\Drupal\IniGet`

Compares a PHP ini setting with a value.

- **Deprecated.** Prefer an analysis class with a policy expression.
- Extends `Drutiny\Audit\AbstractComparison`.

Parameter | Type | Default | Description
--------- | ---- | ------- | -----------
`setting` |  |  | The name of the ini setting to check.
`value` |  |  | The local value of the ini setting to compare for.
`comp_type` |  |  | The comparison operator to use for the comparison.

Tokens: `local_value`.

### LargeDrupalFiles

`Drutiny\Audit\Drupal\LargeDrupalFiles`

Finds managed files larger than a size.

- **Known issue:** calls Drush commands that the `drush` service doesn't support, so it currently errors.

### ModuleAnalysis

`Drutiny\Audit\Drupal\ModuleAnalysis`

Lists the site's modules and their status from `drush pm:list` as the `modules` token.

- Extends `Drutiny\Audit\AbstractAnalysis`.
- Depends on: `Drupal.isBootstrapped`.

Tokens: `modules`.

### ModuleEnabled

`Drutiny\Audit\Drupal\ModuleEnabled`

Checks a module is enabled.

- **Deprecated.** Prefer an analysis class with a policy expression.

Parameter | Type | Default | Description
--------- | ---- | ------- | -----------
`module` |  |  | The module to check is enabled.

### ModuleUpdateAnalysis

`Drutiny\Audit\Drupal\ModuleUpdateAnalysis`

Extends `ModuleAnalysis` with the latest available releases for core and each module.

- Extends `Drutiny\Audit\Drupal\ModuleAnalysis`.

Tokens: `core`, `modules`.

### ModuleUpdateStatus

`Drutiny\Audit\Drupal\ModuleUpdateStatus`

Looks for modules with available updates.

- **Known issue:** calls Drush commands that the `drush` service doesn't support, so it currently errors.

### ModuleVersion

`Drutiny\Audit\Drupal\ModuleVersion`

Checks the version of a Drupal project.

- **Deprecated.** Prefer an analysis class with a policy expression.

### PhpEnvironmentVariableAnalysis

`Drutiny\Audit\Drupal\PhpEnvironmentVariableAnalysis`

Reads the PHP environment variables on the target.

- Extends `Drutiny\Audit\AbstractAnalysis`.

Tokens: `environment_variables`.

### PhpExtensionAnalysis

`Drutiny\Audit\Drupal\PhpExtensionAnalysis`

Lists the PHP extensions loaded on the target.

- Extends `Drutiny\Audit\AbstractAnalysis`.

Tokens: `phpextensions`.

### PhpIniAnalysis

`Drutiny\Audit\Drupal\PhpIniAnalysis`

Reads the PHP ini settings on the target.

- Extends `Drutiny\Audit\AbstractAnalysis`.

Tokens: `phpini`.

### PhpLint

`Drutiny\Audit\Drupal\PhpLint`

Runs `php -l` over the PHP files in the site.

### PurgeDiagnosticsAnalysis

`Drutiny\Audit\Drupal\PurgeDiagnosticsAnalysis`

Reads the Purge module's diagnostics.

- Extends `Drutiny\Audit\AbstractAnalysis`.
- Depends on: `Drupal.moduleIsEnabled("purge_drush")`.

Tokens: `diagnostics`.

### RequirementsAnalysis

`Drutiny\Audit\Drupal\RequirementsAnalysis`

Reads Drupal's status report requirements from `drush core:requirements`.

- Extends `Drutiny\Audit\AbstractAnalysis`.
- Depends on: `Drupal.isBootstrapped`.

Tokens: `requirements`.

### SqlResultAudit

`Drutiny\Audit\Drupal\SqlResultAudit`

Runs a SQL query with `drush sqlq` and exposes the results.

- Extends `Drutiny\Audit\AbstractAnalysis`.

Parameter | Type | Default | Description
--------- | ---- | ------- | -----------
`query` | string |  | The SQL query to run. Can use the audit context for variable replace. E.g. {drush.db-name}. **Required.**
`db_level_query` | boolean | `false` | When true, this will cause an error if the SQL query cannot successfully extract field names from the SELECT query.
`ttl` | int | `3600` | Cache time-to-live where other policies may reuse the result.

Tokens: `count`, `first_row`, `results`.

### StateAnalysis

`Drutiny\Audit\Drupal\StateAnalysis`

Reads a value from the Drupal state API.

- Extends `Drutiny\Audit\AbstractAnalysis`.
- Depends on: `Drupal.isVersion8orLater`.

Parameter | Type | Default | Description
--------- | ---- | ------- | -----------
`state` | string |  | The name of the state to fetch. **Required.**

Tokens: `value`.

### StatusInformation

`Drutiny\Audit\Drupal\StatusInformation`

Reports `drush status` information.

- **Deprecated.** Prefer an analysis class with a policy expression.

### UpdateDBStatus

`Drutiny\Audit\Drupal\UpdateDBStatus`

Lists pending database updates.

- Extends `Drutiny\Audit\AbstractAnalysis`.
- Version 2.0.

Tokens: `updates`.

## Drupal 8 and later

### ConfigAnalysis

`Drutiny\Plugin\Drupal8\Audit\ConfigAnalysis`

Check a configuration is set correctly.

- Extends `Drutiny\Audit\AbstractAnalysis`.

Parameter | Type | Default | Description
--------- | ---- | ------- | -----------
`collection` | string |  | The collection the config belongs to. **Required.**

Tokens: `config`.

### ConfigCheck

`Drutiny\Plugin\Drupal8\Audit\ConfigCheck`

Check a configuration is set correctly.

- **Deprecated.** Prefer an analysis class with a policy expression.
- Extends `Drutiny\Audit\AbstractComparison`.

Parameter | Type | Default | Description
--------- | ---- | ------- | -----------
`collection` |  |  | The collection the config belongs to.
`key` |  |  | The key the config belongs to.
`value` |  |  | The value to compare against the retrived value.
`comp_type` |  |  | The type of comparison to conduct. Defaults to equals. See Drutiny\Audit\AbstractComparison.

Tokens: `reading`.

### CronHasRun

`Drutiny\Plugin\Drupal8\Audit\CronHasRun`

Cron last run.

Parameter | Type | Default | Description
--------- | ---- | ------- | -----------
`cron_max_interval` |  |  | The maximum interval between.

Tokens: `cron_last`.

### CronLast

`Drutiny\Plugin\Drupal8\Audit\CronLast`

Check a configuration is set correctly.

Tokens: `cron_last`.

### DatabaseConnectionAnalysis

`Drutiny\Plugin\Drupal8\Audit\Database\DatabaseConnectionAnalysis`

Provides all database connection information.

- Extends `Drutiny\Audit\AbstractAnalysis`.

Tokens: `database_connections`.

### DuplicateModules

`Drutiny\Plugin\Drupal8\Audit\DuplicateModules`

Duplicate modules.

- Depends on: `Drupal.isVersion8orLater`.

Tokens: `duplicate_modules`.

### ModuleDisabled

`Drutiny\Plugin\Drupal8\Audit\ModuleDisabled`

Generic module is disabled check.

- **Deprecated.** Prefer an analysis class with a policy expression.

Parameter | Type | Default | Description
--------- | ---- | ------- | -----------
`module` |  |  | The module to check is enabled.

### NoExperimentalCore

`Drutiny\Plugin\Drupal8\Audit\NoExperimentalCore`

Generic module is disabled check.

Tokens: `modules`.

### PurgePluginExists

`Drutiny\Plugin\Drupal8\Audit\PurgePluginExists`

Check a purge plugin exists.

Parameter | Type | Default | Description
--------- | ---- | ------- | -----------
`plugin` |  |  | The plugins to check exists.

### PurgePluginNotExists

`Drutiny\Plugin\Drupal8\Audit\PurgePluginNotExists`

Check a purge plugin exists.

- Extends `Drutiny\Plugin\Drupal8\Audit\PurgePluginExists`.

Parameter | Type | Default | Description
--------- | ---- | ------- | -----------
`plugin` |  |  | The plugins to check exists.

### SettingAnalysis

`Drutiny\Plugin\Drupal8\Audit\SettingAnalysis`

Retrieve all Drupal settings. Settings can be set in settings.php in the $settings array.

- Extends `Drutiny\Audit\AbstractAnalysis`.

Tokens: `settings`.

### SettingCompare

`Drutiny\Plugin\Drupal8\Audit\SettingCompare`

Check a configuration is set correctly.

- Extends `Drutiny\Audit\AbstractComparison`.

Parameter | Type | Default | Description
--------- | ---- | ------- | -----------
`key` |  | `""` | The settings key to evauate.
`value` |  | `""` | The value of the key you want to compare against.
`conditional_expression` |  | `"true"` | The expression language to evaludate. See https://symfony.com/doc/current/components/expression_language/syntax.html.

Tokens: `reading`.

### UntrustedRoles

`Drutiny\Plugin\Drupal8\Audit\UntrustedRoles`

User #1.

Parameter | Type | Default | Description
--------- | ---- | ------- | -----------
`untrusted_roles` |  |  | 

Tokens: `rows`.

### UnusedModules

`Drutiny\Plugin\Drupal8\Audit\UnusedModules`

Cron last run.

Tokens: `enabled_paths`, `unused_modules`, `unused_modules_info`.

### User1

`Drutiny\Plugin\Drupal8\Audit\User1`

User #1.

- **Deprecated.** Prefer an analysis class with a policy expression.

Parameter | Type | Default | Description
--------- | ---- | ------- | -----------
`email` |  |  | The email the user account should be.
`blacklist` |  |  | List of usernames that are not acceptable.
`status` |  |  | Whether the account should be enabled or disabled.

Tokens: `blacklist_fail`, `email_fail`, `errors`, `status_fail`, `user`, `username`.

## Drupal 7

### BlacklistPermissions

`Drutiny\Plugin\Drupal7\Audit\BlacklistPermissions`

BlackList Permissions.

- **Known issue:** calls Drush commands that the `drush` service doesn't support, so it currently errors.

### CronLast

`Drutiny\Plugin\Drupal7\Audit\CronLast`

Check a configuration is set correctly.

Tokens: `cron_last`.

### DatabaseConnectionAnalysis

`Drutiny\Plugin\Drupal7\Audit\Database\DatabaseConnectionAnalysis`

Provides all database connection information.

- Extends `Drutiny\Audit\AbstractAnalysis`.

Tokens: `database_connections`.

### DuplicateModules

`Drutiny\Plugin\Drupal7\Audit\DuplicateModules`

Duplicate modules.

- Depends on: `Drupal.isVersion7`.

Tokens: `modules`.

### EntityReferenceAutocomplete

`Drutiny\Plugin\Drupal7\Audit\EntityReferenceAutocomplete`

Entity reference autocomplete.

- **Known issue:** calls Drush commands that the `drush` service doesn't support, so it currently errors.

### FieldTypeAnalysis

`Drutiny\Plugin\Drupal7\Audit\FieldTypeAnalysis`

Views Analysis.

- Extends `Drutiny\Audit\AbstractAnalysis`.

Tokens: `field_types`.

### MissingModules

`Drutiny\Plugin\Drupal7\Audit\MissingModules`

Missing modules.

Tokens: `messages`.

### ModuleDisabled

`Drutiny\Plugin\Drupal7\Audit\ModuleDisabled`

Generic module is disabled check.

### ModulesEnabled

`Drutiny\Plugin\Drupal7\Audit\ModulesEnabled`

Generic modules are enabled check.

- **Deprecated.** Prefer an analysis class with a policy expression.
- **Known issue:** calls Drush commands that the `drush` service doesn't support, so it currently errors.

### NoAdministrators

`Drutiny\Plugin\Drupal7\Audit\NoAdministrators`

- **Known issue:** calls Drush commands that the `drush` service doesn't support, so it currently errors.

### SearchApiDb

`Drutiny\Plugin\Drupal7\Audit\SearchApiDb`

Search API Database.

- **Known issue:** calls Drush commands that the `drush` service doesn't support, so it currently errors.

### WebformPSA_2016_003

`Drutiny\Plugin\Drupal7\Audit\Security\WebformPSA_2016_003`

- **Deprecated.** Prefer an analysis class with a policy expression.
- Extends `Drutiny\Audit\Drupal\ModuleEnabled`.

Parameter | Type | Default | Description
--------- | ---- | ------- | -----------
`module` |  |  | The module to check is enabled.

### SettingAnalysis

`Drutiny\Plugin\Drupal7\Audit\SettingAnalysis`

Retrieve all Drupal settings. Settings can be set in settings.php in the $settings array.

- Extends `Drutiny\Audit\AbstractAnalysis`.

Tokens: `settings`.

### UntrustedRoles

`Drutiny\Plugin\Drupal7\Audit\UntrustedRoles`

Check untrusted roles for administrative permissions.

- **Known issue:** calls Drush commands that the `drush` service doesn't support, so it currently errors.

### User1

`Drutiny\Plugin\Drupal7\Audit\User1`

User #1 Locked Down.

- **Deprecated.** Prefer an analysis class with a policy expression.

### VariableAnalysis

`Drutiny\Plugin\Drupal7\Audit\VariableAnalysis`

Check a configuration is set correctly.

- Extends `Drutiny\Audit\AbstractAnalysis`.
- Depends on: `Drupal.isVersion7`.

Parameter | Type | Default | Description
--------- | ---- | ------- | -----------
`key` | string |  | The name of the variable to get. **Required.**

### VariableCompare

`Drutiny\Plugin\Drupal7\Audit\VariableCompare`

Check a configuration is set correctly.

### ViewsAnalysis

`Drutiny\Plugin\Drupal7\Audit\ViewsAnalysis`

Views Analysis.

- Extends `Drutiny\Audit\AbstractAnalysis`.

Tokens: `views`.

### ViewsCache

`Drutiny\Plugin\Drupal7\Audit\ViewsCache`

Views Cache.

- **Known issue:** calls Drush commands that the `drush` service doesn't support, so it currently errors.

### ViewsPagination

`Drutiny\Plugin\Drupal7\Audit\ViewsPagination`

Views Pagination.

- **Known issue:** calls Drush commands that the `drush` service doesn't support, so it currently errors.

### ZenRebuildRegistry

`Drutiny\Plugin\Drupal7\Audit\ZenRebuildRegistry`

- **Known issue:** calls Drush commands that the `drush` service doesn't support, so it currently errors.

## HTTP and HTML

### XPathAnalysis

`Drutiny\Audit\Html\XPathAnalysis`

Requests a URL and evaluates an XPath query against the HTML.

- Extends `Drutiny\Audit\AbstractAnalysis`.

Parameter | Type | Default | Description
--------- | ---- | ------- | -----------
`url` | string |  | Path to local command. Absolute or in user PATH. **Required.**
`xpath` | string |  | An XPath query to run against the downloaded HTML document. **Required.**

Tokens: `html`, `text`.

### HttpAnalysis

`Drutiny\Http\Audit\HttpAnalysis`

Requests a URL and exposes the status code and headers.

- Extends `Drutiny\Audit\AbstractAnalysis`.

Parameter | Type | Default | Description
--------- | ---- | ------- | -----------
`url` | string | `"{uri}"` | The url to request. Processed with `^` by default.
`send_warming_request` | boolean | `false` | Send a warming request and store headers into cold_headers parameter.
`use_cache` | boolean | `false` | Indicator if Guzzle client should use cache middleware.
`options` | hash | `[]` | An options array passed to the Guzzle client request method.
`force_ssl` | boolean | `true` | Whether to force SSL.
`method` | string | `"GET"` | Which method to use.

Tokens: `cold_headers`, `headers`, `req_headers`, `res_headers`, `status_code`, `url`.

### HttpHeaderExists

`Drutiny\Http\Audit\HttpHeaderExists`

Checks a response header exists.

- Extends `Drutiny\Http\Audit\Http`.

Parameter | Type | Default | Description
--------- | ---- | ------- | -----------
`header` |  |  | The HTTP header to check the value of.
`use_cache` |  |  | Indicator if Guzzle client should use cache middleware.
`options` |  |  | An options array passed to the Guzzle client request method.
`force_ssl` |  | `true` | Whether to force SSL.
`method` |  | `"GET"` | Which method to use.

Tokens: `header`, `header_value`, `request_error`.

### HttpHeaderMatch

`Drutiny\Http\Audit\HttpHeaderMatch`

Checks a response header has a value.

- Extends `Drutiny\Http\Audit\Http`.

Parameter | Type | Default | Description
--------- | ---- | ------- | -----------
`header` |  |  | The HTTP header to check the value of. **Required.**
`header_value` |  |  | The value to check against. **Required.**
`use_cache` |  |  | Indicator if Guzzle client should use cache middleware.
`options` |  |  | An options array passed to the Guzzle client request method.
`force_ssl` |  | `true` | Whether to force SSL.
`method` |  | `"GET"` | Which method to use.

### HttpHeaderNotExists

`Drutiny\Http\Audit\HttpHeaderNotExists`

Checks a response header doesn't exist.

- Extends `Drutiny\Http\Audit\HttpHeaderExists`.

Parameter | Type | Default | Description
--------- | ---- | ------- | -----------
`header` |  |  | The HTTP header to check the value of.
`use_cache` |  |  | Indicator if Guzzle client should use cache middleware.
`options` |  |  | An options array passed to the Guzzle client request method.
`force_ssl` |  | `true` | Whether to force SSL.
`method` |  | `"GET"` | Which method to use.

### HttpHeaderRegex

`Drutiny\Http\Audit\HttpHeaderRegex`

Checks a response header matches a regular expression.

- Extends `Drutiny\Http\Audit\Http`.

Parameter | Type | Default | Description
--------- | ---- | ------- | -----------
`header` |  |  | The HTTP header to check the value of.
`regex` |  |  | A regular expressions to validate the header value against.
`use_cache` |  |  | Indicator if Guzzle client should use cache middleware.
`options` |  |  | An options array passed to the Guzzle client request method.
`force_ssl` |  | `true` | Whether to force SSL.
`method` |  | `"GET"` | Which method to use.

### HttpStatusCode

`Drutiny\Http\Audit\HttpStatusCode`

Checks the response status code.

- Extends `Drutiny\Http\Audit\Http`.

Parameter | Type | Default | Description
--------- | ---- | ------- | -----------
`status_code` |  |  | The desired value of the HTTP status code.
`use_cache` |  |  | Indicator if Guzzle client should use cache middleware.
`options` |  |  | An options array passed to the Guzzle client request method.
`force_ssl` |  | `true` | Whether to force SSL.
`method` |  | `"GET"` | Which method to use.

### HttpsRedirect

`Drutiny\Http\Audit\HttpsRedirect`

Checks HTTP requests redirect to HTTPS.

- Extends `Drutiny\Http\Audit\Http`.

Parameter | Type | Default | Description
--------- | ---- | ------- | -----------
`use_cache` |  |  | Indicator if Guzzle client should use cache middleware.
`options` |  |  | An options array passed to the Guzzle client request method.
`force_ssl` |  | `true` | Whether to force SSL.
`method` |  | `"GET"` | Which method to use.

### SslCertificateAnalysis

`Drutiny\Http\Audit\SslCertificateAnalysis`

Reads the TLS certificate for a domain.

- Extends `Drutiny\Audit\AbstractAnalysis`.

Parameter | Type | Default | Description
--------- | ---- | ------- | -----------
`domain` |  |  | A domain to gather SSL information from. **Required.**
`servers` |  | `[]` | An array of hosts to attempt to retrieve SSL information on a given domain from.

Tokens: `certificate`, `dns`, `valid_from`, `valid_till`.

## DNS

### DnsAnalysis

`Drutiny\Audit\DNS\DnsAnalysis`

Looks up a DNS record for a zone.

- Extends `Drutiny\Audit\AbstractAnalysis`.

Parameter | Type | Default | Description
--------- | ---- | ------- | -----------
`type` |  | `"A"` | The type of DNS record to lookup. One of: `A`, `CNAME`, `MX`, `TXT`.
`zone` |  |  | The DNS zone to look up.

Tokens: `dns`, `zone`.

### DnsAuthority

`Drutiny\Audit\DNS\DnsAuthority`

Finds the authoritative name servers for a zone.

- Extends `Drutiny\Audit\AbstractAnalysis`.

Parameter | Type | Default | Description
--------- | ---- | ------- | -----------
`zone` |  |  | 

Tokens: `dns`, `ns_host`, `ns_records`, `zone`.

### SPF

`Drutiny\Audit\DNS\SPF`

Checks a zone's SPF record contains a value.

- **Known issue:** uses the removed `local` target service, so it currently errors.

Parameter | Type | Default | Description
--------- | ---- | ------- | -----------
`type` |  | `"A"` | The type of DNS record to lookup.
`zone` |  |  | 
`matching_value` |  |  | A value that should be present in the queried DNS record. **Required.**

Tokens: `zone`.

## Filesystem, Unix and Git

### HtaccessRedirects

`Drutiny\Audit\Apache\HtaccessRedirects`

Counts the redirect rules in the site's `.htaccess` file.

Parameter | Type | Default | Description
--------- | ---- | ------- | -----------
`max_redirects` |  |  | The maximum number of redirects to allow.

Tokens: `total_redirects`.

### CodeScan

`Drutiny\Audit\Filesystem\CodeScan`

Scans files in a directory for patterns.

Parameter | Type | Default | Description
--------- | ---- | ------- | -----------
`directory` |  | `"%root"` | Absolute filepath to directory to scan.
`exclude` |  |  | Absolute filepaths to directories omit from scanning.
`filetypes` |  |  | file extensions to include in the scan.
`patterns` |  |  | patterns to run over each matching file.
`allowlist` |  |  | Patterns which the 'patterns' parameter may yield false positives from.
`maxdepth` |  |  | An optional max depth for the scan.

Tokens: `results`.

### CodeScanAnalysis

`Drutiny\Audit\Filesystem\CodeScanAnalysis`

Scans files in a directory for patterns and exposes the matches.

- Extends `Drutiny\Audit\AbstractAnalysis`.

Parameter | Type | Default | Description
--------- | ---- | ------- | -----------
`directory` |  | `"%root"` | Absolute filepath to directory to scan.
`exclude` |  |  | Absolute filepaths to directories omit from scanning.
`filetypes` |  |  | file extensions to include in the scan.
`patterns` |  |  | patterns to run over each matching file.
`allowlist` |  |  | Patterns which the 'patterns' parameter may yield false positives from.
`maxdepth` |  |  | An optional max depth for the scan.

Tokens: `has_results`, `results`.

### DirectoryAnalysis

`Drutiny\Audit\Filesystem\DirectoryAnalysis`

Reports disk usage of a directory.

- Extends `Drutiny\Audit\AbstractAnalysis`.

Parameter | Type | Default | Description
--------- | ---- | ------- | -----------
`directory` |  |  | the directory to analyze. **Required.**
`unit` |  | `"G"` | the unit of measurement to describe the volume usage in. E.g. B,M,G,T.

Tokens: `filesystem`.

### FileContentsAnalysis

`Drutiny\Audit\Filesystem\FileContentsAnalysis`

Reads the contents of a file, optionally parsing it.

- Extends `Drutiny\Audit\AbstractAnalysis`.
- Depends on: `Target.typeOf('Drutiny\Target\FilesystemInterface')`.

Parameter | Type | Default | Description
--------- | ---- | ------- | -----------
`filepath` | string |  | specify the explicit filepath to get contents from. **Required.**
`format` | string | `"raw"` | A format to parse the output through. One of: `raw`, `json`, `yaml`.

Tokens: `contents`.

### FileListAnalysis

`Drutiny\Audit\Filesystem\FileListAnalysis`

Lists files in a directory.

- Extends `Drutiny\Audit\AbstractAnalysis`.

Parameter | Type | Default | Description
--------- | ---- | ------- | -----------
`directory` |  | `"%root"` | Absolute filepath to directory to scan.
`filetypes` |  |  | File extensions to include in the scan.
`sortbytime` |  |  | Sort listing by created timestamp.
`limit` |  |  | Limit listing result to specific count.

Tokens: `has_results`, `results`.

### FilesContentsAnalysis

`Drutiny\Audit\Filesystem\FilesContentsAnalysis`

Finds files and reads their contents.

- Extends `Drutiny\Audit\Filesystem\FilesExistenceAnalysis`.
- Depends on: `Target.typeOf('Drutiny\Target\FilesystemInterface')`.

Parameter | Type | Default | Description
--------- | ---- | ------- | -----------
`contents_index` | int | `0` | The index in the search results to retrieve file contents from. Default 0.
`filepath` | string |  | If a search isn't required, you can specify the explicit filepath to get contents from.
`filenames` | array | `[]` | File names to include in the scan.
`types` | array | `["f"]` | File type as per file system. Allowed values are b for block special, c for character special, d for directory, f for regular file, l for symbolic link, p for FIFO and s for socket files.
`groups` | array | `[]` | File owned group.
`users` | array | `[]` | File owned user.
`smaller_than` | string |  | File size smaller than x size. Use k for Kilobytes, M Megabytes and G for Gigabytes. E.g. 100k or 100M or 1G.
`larger_than` | string |  | File size larger than x size. Use k for Kilobytes, M Megabytes and G for Gigabytes. E.g. 100k or 100M or 1G.
`exclude` | array | `[]` | Absolute file-paths to directories omit from scanning.
`maxdepth` | int |  | An optional max depth for the scan.

Tokens: `contents`.

### FilesExistenceAnalysis

`Drutiny\Audit\Filesystem\FilesExistenceAnalysis`

Finds files that match names, types, owners and sizes.

- Extends `Drutiny\Audit\AbstractAnalysis`.
- Depends on: `Target.typeOf("Drutiny\Target\FilesystemInterface")`.

Parameter | Type | Default | Description
--------- | ---- | ------- | -----------
`filenames` | array | `[]` | File names to include in the scan.
`types` | array | `["f"]` | File type as per file system. Allowed values are b for block special, c for character special, d for directory, f for regular file, l for symbolic link, p for FIFO and s for socket files.
`groups` | array | `[]` | File owned group.
`users` | array | `[]` | File owned user.
`smaller_than` | string |  | File size smaller than x size. Use k for Kilobytes, M Megabytes and G for Gigabytes. E.g. 100k or 100M or 1G.
`larger_than` | string |  | File size larger than x size. Use k for Kilobytes, M Megabytes and G for Gigabytes. E.g. 100k or 100M or 1G.
`exclude` | array | `[]` | Absolute file-paths to directories omit from scanning.
`maxdepth` | int |  | An optional max depth for the scan.

Tokens: `has_results`, `results`.

### FsSize

`Drutiny\Audit\Filesystem\FsSize`

Checks the size of a path.

Parameter | Type | Default | Description
--------- | ---- | ------- | -----------
`max_size` |  | `20` | The maximum size in MegaBytes a directory should be.
`path` |  |  | The path of the directory to check for size. **Required.**

Tokens: `output`, `path`, `size`.

### LargeFiles

`Drutiny\Audit\Filesystem\LargeFiles`

Finds public files larger than a size.

Parameter | Type | Default | Description
--------- | ---- | ------- | -----------
`max_size` |  |  | Report files larger than this value measured in megabytes.

Tokens: `files`, `issues`, `plural`.

### LocalCommandOutputAnalysis

`Drutiny\Audit\Filesystem\LocalCommandOutputAnalysis`

Runs commands locally and on the target and exposes their output.

- **Known issue:** uses the removed `local` target service, so it currently errors.
- Extends `Drutiny\Audit\AbstractAnalysis`.

Parameter | Type | Default | Description
--------- | ---- | ------- | -----------
`local_commands` |  |  | Path to local command. Absolute or in user PATH. **Required.**
`commands` |  |  | A keyed array of commands. Each key will become a variable in the subsequent commands. **Required.**
`transfer` |  |  | An array of files or directories to download locally from target before running command.

Tokens: `command_outputs`, `working_dir`.

### SensitivePublicFiles

`Drutiny\Audit\Filesystem\SensitivePublicFiles`

Finds public files with sensitive extensions.

Parameter | Type | Default | Description
--------- | ---- | ------- | -----------
`extensions` |  |  | The sensitive file extensions to look for.

Tokens: `issues`, `plural`.

### FindAnalysis

`Drutiny\Audit\Unix\FindAnalysis`

Runs `find` on the target.

- Extends `Drutiny\Audit\AbstractAnalysis`.

Parameter | Type | Default | Description
--------- | ---- | ------- | -----------
`search_directory` | string |  | The location where the find command conduct the search. **Required.** Processed with `^` by default.
`command` | string |  | The arguments and options passed through to the find command. **Required.** Processed with `^` by default.

Tokens: `results`.

### ProcessStatusAnalysis

`Drutiny\Audit\Unix\ProcessStatusAnalysis`

Lists running processes with `ps`.

- Extends `Drutiny\Audit\AbstractAnalysis`.

Tokens: `procs`.

### TimeCommandAnalysis

`Drutiny\Audit\Unix\TimeCommandAnalysis`

Times how long a command takes on the target.

- Extends `Drutiny\Audit\AbstractAnalysis`.

Parameter | Type | Default | Description
--------- | ---- | ------- | -----------
`command` | string |  | The unix command to time. **Required.**

Tokens: `command`, `timing`.

### CheckIgnoreAnalysis

`Drutiny\Audit\VCS\Git\CheckIgnoreAnalysis`

Runs `git check-ignore` to find files Git ignores.

- Extends `Drutiny\Audit\AbstractAnalysis`.

Tokens: `results`.

## Cloudflare

Requires the `cloudflare:api` plugin. See [Cloudflare](../../Usage/Packages.md#cloudflare).

### AccountMembersAnalysis

`Drutiny\Cloudflare\Audit\AccountMembersAnalysis`

- Extends `Drutiny\Audit\AbstractAnalysis`.

Parameter | Type | Default | Description
--------- | ---- | ------- | -----------
`zone` |  |  | The apex domain registered with Cloudflare.

Tokens: `accounts`, `host`, `zone`.

### AnalyticsAnalysis

`Drutiny\Cloudflare\Audit\AnalyticsAnalysis`

- Extends `Drutiny\Audit\AbstractAnalysis`.

Tokens: `host`, `zone`.

### DNSAnalysis

`Drutiny\Cloudflare\Audit\DNSAnalysis`

- Extends `Drutiny\Audit\AbstractAnalysis`.

Parameter | Type | Default | Description
--------- | ---- | ------- | -----------
`zone` |  |  | The apex domain registered with Cloudflare.

Tokens: `dns`, `host`, `zone`.

### FirewallAccessRulesAnalysis

`Drutiny\Cloudflare\Audit\FirewallAccessRulesAnalysis`

- Extends `Drutiny\Audit\AbstractAnalysis`.

Parameter | Type | Default | Description
--------- | ---- | ------- | -----------
`zone` |  |  | The apex domain registered with Cloudflare.

Tokens: `host`, `rules`, `zone`.

### FirewallRulesAnalysis

`Drutiny\Cloudflare\Audit\FirewallRulesAnalysis`

- Extends `Drutiny\Audit\AbstractAnalysis`.

Parameter | Type | Default | Description
--------- | ---- | ------- | -----------
`zone` |  |  | The apex domain registered with Cloudflare.

Tokens: `host`, `rules`, `zone`.

### PageRuleAnalysis

`Drutiny\Cloudflare\Audit\PageRuleAnalysis`

- Extends `Drutiny\Audit\AbstractAnalysis`.

Parameter | Type | Default | Description
--------- | ---- | ------- | -----------
`zone` |  |  | The apex domain registered with Cloudflare.
`rule` |  | `""` | The page rule pattern to look up.

Tokens: `host`, `rule`, `settings`, `zone`.

### PageRuleMatch

`Drutiny\Cloudflare\Audit\PageRuleMatch`

- Extends `Drutiny\Cloudflare\Audit\ApiEnabledAudit`.

Parameter | Type | Default | Description
--------- | ---- | ------- | -----------
`zone` |  |  | The apex domain registered with Cloudflare.
`rule` |  | `""` | The page rule pattern to look up.
`settings` |  | `""` | A keyed list of actions the page rule should action.

Tokens: `actions`, `extra_actions`, `host`, `invalid_actions`, `invalid_actions_array`, `rule`, `settings`, `settings_array`, `zone`.

### PageRulesAnalysis

`Drutiny\Cloudflare\Audit\PageRulesAnalysis`

- Extends `Drutiny\Audit\AbstractAnalysis`.

Parameter | Type | Default | Description
--------- | ---- | ------- | -----------
`zone` |  |  | The apex domain registered with Cloudflare.

Tokens: `host`, `pagerules`, `zone`.

### ZoneAnalysis

`Drutiny\Cloudflare\Audit\ZoneAnalysis`

- Extends `Drutiny\Audit\AbstractAnalysis`.

Tokens: `host`, `settings`, `zone`.

## Testing

### AlwaysError

`Drutiny\Audit\AlwaysError`

Always errors. For testing.

### AlwaysFail

`Drutiny\Audit\AlwaysFail`

Always fails. For testing.

- **Deprecated.** Prefer an analysis class with a policy expression.

### AlwaysNA

`Drutiny\Audit\AlwaysNA`

Always not applicable. For testing.

### AlwaysNotice

`Drutiny\Audit\AlwaysNotice`

Always returns a notice. For testing.

- **Deprecated.** Prefer an analysis class with a policy expression.

### AlwaysPass

`Drutiny\Audit\AlwaysPass`

Always passes. For testing.

- **Deprecated.** Prefer an analysis class with a policy expression.

### AlwaysWarn

`Drutiny\Audit\AlwaysWarn`

Always passes with a warning. For testing.

- **Deprecated.** Prefer an analysis class with a policy expression.
