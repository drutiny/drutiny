# Version

Each audit class can be versioned so that policies can be built against 
a specific version of an audit.

Audit versions use semantic versioning and constraints as documented with
[Composer](https://getcomposer.org/doc/articles/versions.md).

## Add a version to your audit class

To add a version to your audit class, we use the `Drutiny\Attribute\Version` 
PHP attribute:

```php
<?php

use Drutiny\Audit\AbstractAnalysis;
use Drutiny\Attribute\Version;

#[Version('1.0')]
class MyAuditClass extends AbstractAnalysis {

}

```

When versioning your audit class, you should adhere to these principles of
semantic versioning:

1. Major increments (e.g. 1.0 --> 2.0) are non backwards compatible.
2. Minor increments (e.g. 1.0 --> 1.1) introduce new features and are backwards compatible.
3. Patch increments (e.g. 1.0.0 -> 1.0.1) are for bug fixes and are backwards compatible.

## Adding compatibility constraints
You can provide compatibility constraints to show that your audit class 
supports a variety of versions. Without one, the constraint is `^<version>`,
so `#[Version('1.4')]` supports policies built with `^1.4`.

### Examples

```php
#[Version('1.4', '^1.2')]
```
This means the audit class is at version 1.4 however, it will support policies
that were written in versions 1.2 or later.

```php
#[Version('2.3', '^1.3 || ^2.0')]
```
Version 2.3 supports policies using 2.0 or later or policies using version 
1.3 or later in the 1.x branch of releases.

## How versions are checked

When a policy runs, Drutiny compares the versions in the policy's
[`audit_build_info`](../Policy/GettingStarted.md#audit_build_info) with the
installed audit classes:

- If the policy was built with a newer version than the one installed, the
  policy errors and asks you to upgrade.
- If the installed class's compatibility constraint doesn't include the
  policy's version, the policy errors because it is too old.
- If the policy has no version information for a class, it isn't checked.

`drutiny audit:list` shows the version of each audit class.