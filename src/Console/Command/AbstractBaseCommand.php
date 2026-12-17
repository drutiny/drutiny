<?php

namespace Drutiny\Console\Command;

use LogicException;
use Symfony\Component\Console\Command\Command;

/**
 * Removed: property-based service autoloading for commands.
 *
 * This class is kept only so that extensions still extending it fail with
 * migration instructions instead of a missing-class error.
 *
 * @deprecated since drutiny/drutiny 4.0. Extend Symfony's Command and use
 *   constructor injection instead.
 */
abstract class AbstractBaseCommand extends Command
{
    public function __construct(mixed ...$arguments)
    {
        throw new LogicException(sprintf(
            <<<'MESSAGE'
            %s extends %s, which was removed in drutiny/drutiny 4.0. To migrate:
              1. Extend %s instead.
              2. Inject services through the constructor instead of typed properties or #[Autoload].
                 Use #[Autowire(service: 'service.id')] for services that are not autowirable by type,
                 then call parent::__construct().
              3. Rename doExecute() to execute().
              4. If the command uses LanguageCommandTrait, inject LanguageManager $languageManager in the constructor
                 and call $this->initLanguage($input) at the start of execute().
              5. Optionally declare the name and description with #[AsCommand] so the command loads lazily.
            MESSAGE,
            static::class,
            self::class,
            Command::class,
        ));
    }
}
