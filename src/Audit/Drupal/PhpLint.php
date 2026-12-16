<?php

namespace Drutiny\Audit\Drupal;

use Drutiny\Audit;
use Drutiny\Sandbox\Sandbox;
use Drutiny\Annotation\Param;
use Drutiny\Annotation\Token;
use Symfony\Component\Process\Process;
use Drutiny\Attribute\AuditDoc;

/**
 * Run PHP lint over PHP files in a directory.
 *
 * @Param(
 *  name = "path",
 *  description = "The path where to lint PHP files.",
 *  type = "string",
 *  default = "%root"
 * )
 * @Token(
 *  name = "errors",
 *  description = "An array of parse errors found.",
 *  type = "array",
 *  default = {}
 * )
 */
#[AuditDoc(
    description: 'Runs `php -l` over the PHP files in the site.',
    group: 'Drupal',
)]
class PhpLint extends Audit
{

  /**
   * @inheritdoc
   */
    public function audit(Sandbox $sandbox)
    {
      // find src/ -name \*.php -exec php -l {} \; 2>&1 | grep 'PHP Parse error:'
        $path = $sandbox->getParameter('path', '%root');
        $stat = $this->target->getService('drush')->status(['format' => 'json'])->run(fn ($output) => json_decode($output, true));

        $path = strtr($path, $stat['%paths']);

        $errors = $this->target->execute(Process::fromShellCommandline("find $path -name \*.php -exec php -l {} \; 2>&1 | grep 'PHP Parse error:' || true"));
        $errors = array_filter(explode(PHP_EOL, $errors));
        $sandbox->setParameter('errors', $errors);
        return count($errors) == 0;
    }
}
