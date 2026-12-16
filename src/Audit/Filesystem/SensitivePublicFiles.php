<?php

namespace Drutiny\Audit\Filesystem;

use Drutiny\Attribute\Parameter;
use Drutiny\Audit;
use Drutiny\Sandbox\Sandbox;
use Drutiny\AuditResponse\AuditResponse;
use Symfony\Component\Process\Process;
use Drutiny\Attribute\AuditDoc;

/**
 * Sensitive public files
 *
 * @Token(
 *  name = "issues",
 *  description = "A list of files that reach the max file size.",
 *  type = "array"
 * )
 * @Token(
 *  name = "plural",
 *  description = "This variable will contain an 's' if there is more than one issue found.",
 *  type = "string",
 *  default = ""
 * )
 */
#[AuditDoc(
    description: 'Finds public files with sensitive extensions.',
    group: 'Filesystem, Unix and Git',
    tokens: ['issues', 'plural'],
)]
class SensitivePublicFiles extends Audit
{

    public function configure():void
    {
           $this->addParameter(
               'extensions',
               Parameter::OPTIONAL,
               'The sensitive file extensions to look for.',
           );
    }


  /**
   * @inheritdoc
   */
    public function audit(Sandbox $sandbox)
    {
        $extensions = $this->getParameter('extensions');
        $extensions = array_map('trim', explode(',', $extensions));

      // Output is in the format:
      //
      // 7048 ./iStock_000017426795Large-2.jpg
      // 6370 ./portrait-small-1.png
      //
      // Note, the size is in KB in the response, we convert to MB later on in
      // this check.

        $command = "cd @location ; find . -type f \( @name-lookups \) -printf '@print-format'";
        $command .= " | grep -v -E '/js/js_|/css/css_|/php/twig/|/php/html_purifier_serializer/' | sort -nr";
        $command = strtr($command, [
        '@location' => "\$DRUSH_ROOT/\$DRUSH_FILES/",
        '@name-lookups' => "-name '*." . implode("' -o -name '*.", $extensions) . "'",
        '@print-format' => '%k\t%p\n',
        ]);

        $output = $this->target->execute(Process::fromShellCommandline($command));

        if (empty($output)) {
            return Audit::SUCCESS;
        }

      // Output from find is a giant string with newlines to separate the files.
        $rows = array_map(function ($line) {
            $parts = array_map('trim', explode("\t", $line));
            $size = number_format((float) $parts[0] / 1024, 2);
            $filename = trim($parts[1]);
            return "{$filename} [{$size} MB]";
        },
        array_filter(explode("\n", $output)));

        $this->set('issues', $rows);
        $this->set('plural', count($rows) > 1 ? 's' : '');

        return Audit::FAIL;
    }
}
