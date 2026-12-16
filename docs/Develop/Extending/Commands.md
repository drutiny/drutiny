# Commands

Drutiny commands are [Symfony Console](https://symfony.com/doc/current/console.html)
commands. Extend `Symfony\Component\Console\Command\Command`, name it with
`#[AsCommand]`, and inject the services you need through the constructor:

```php
<?php

namespace Acme\SiteAudit\Command;

use Drutiny\PolicyFactory;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'acme:policy-count', description: 'Count the available policies.')]
class PolicyCountCommand extends Command
{
    public function __construct(protected PolicyFactory $policyFactory)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $output->writeln(count($this->policyFactory->getPolicyList()) . ' policies available.');
        return Command::SUCCESS;
    }
}
```

Register it with the `command` tag:

```yaml
services:
  _defaults:
    autowire: true
    autoconfigure: true

  Acme\SiteAudit\Command\PolicyCountCommand:
    tags: [command]
```

Commands with a name in `#[AsCommand]` are loaded lazily, so they are only
built when they run.

Useful services for commands:

Service | Use it to
------- | ---------
`Drutiny\PolicyFactory` | List and load policies.
`Drutiny\ProfileFactory` | List and load profiles.
`Drutiny\Target\TargetFactory` | Load targets from target references, with `create($reference, $uri)`.
`Drutiny\AuditFactory` | Create audit instances.
`Drutiny\Report\ReportFactory` | Run profiles against targets.
`Drutiny\Report\FormatFactory`, `Drutiny\Report\StoreFactory` | Render and store reports.
`Symfony\Component\Console\Helper\ProgressBar` | Show progress on standard error.
