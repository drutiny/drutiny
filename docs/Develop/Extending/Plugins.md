# Plugins

Plugins store configuration and credentials that users provide with
`plugin:setup`, such as API keys. Declare a plugin on a service class with
the `#[Plugin]` attribute and one `#[PluginField]` per value, then accept a
`Drutiny\Plugin` constructor argument named `$plugin`:

```php
<?php

namespace Acme\SiteAudit;

use Drutiny\Attribute\Plugin;
use Drutiny\Attribute\PluginField;
use Drutiny\Plugin as DrutinyPlugin;
use Drutiny\Plugin\FieldType;

#[Plugin(name: 'acme:statuspage')]
#[PluginField(
    name: 'endpoint',
    description: 'The status page API endpoint.',
    default: 'https://status.example.com/api'
)]
#[PluginField(
    name: 'api_key',
    description: 'Your status page API key.',
    type: FieldType::CREDENTIAL
)]
class StatusPageClient
{
    public function __construct(protected DrutinyPlugin $plugin)
    {
    }

    public function endpoint(): string
    {
        return $this->plugin->endpoint;
    }
}
```

Register the class as a service. No tag is needed:

```yaml
services:
  _defaults:
    autowire: true
    autoconfigure: true

  Acme\SiteAudit\StatusPageClient: ~
```

Users then set it up:

```bash
drutiny plugin:list
drutiny plugin:setup acme:statuspage
```

## Fields

`#[PluginField]` argument | Description
------------------------- | -----------
`name` | The field name. Read it as a property of the plugin: `$this->plugin->api_key`.
`description` | The prompt shown by `plugin:setup`.
`type` | Where the value is stored: `FieldType::CONFIG` (default) in `~/.drutiny/config.yml`, `FieldType::CREDENTIAL` in `~/.drutiny/.credentials.yml`, or `FieldType::STATE` in `~/.drutiny/state.yml`. Credentials are masked by `plugin:view`.
`default` | The value used if the user doesn't provide one.
`ask` | How to ask: a `Drutiny\Plugin\Question` case, such as `Question::CHOICE` with `choices`.
`choices` | Options for choice questions.

Reading a field before the plugin is set up throws
`Drutiny\Plugin\PluginRequiredException`, unless the field has a default.
Use `$this->plugin->isInstalled()` to check first.

## Plugin attribute options

`#[Plugin]` argument | Description
-------------------- | -----------
`name` | The plugin name used with `plugin:setup`.
`hidden` | Hide the plugin from `plugin:list`.
`as` | The constructor argument to inject the plugin into. Defaults to `$plugin`.
`collectionKey` | Make the plugin a collection of entries, keyed by this field. See below.

### Plugin collections

A collection stores many entries of the same fields, such as credentials
for several domains. Set `collectionKey` to the field that identifies each
entry, and accept a `Drutiny\Plugin\PluginCollection`:

```php
#[Plugin(name: 'acme:sites', collectionKey: 'domain', as: '$sites')]
#[PluginField(name: 'domain', description: 'The site domain.')]
#[PluginField(name: 'token', description: 'The API token.', type: FieldType::CREDENTIAL)]
class SiteTokens
{
    public function __construct(protected PluginCollection $sites) {}
}
```

Drutiny adds `acme:sites:add`, `acme:sites:list` and `acme:sites:delete`
commands for the collection. The core `http:authorization` plugin works
this way.

### Use another service's plugin

To inject a plugin declared on a different class, add
`#[UsePlugin(name: 'acme:statuspage')]` to your service class. Use `as` to
choose the constructor argument.
