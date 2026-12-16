<?php

namespace Drutiny\Audit\Filesystem;

use Drutiny\Attribute\Parameter;
use Drutiny\Audit;
use Drutiny\Sandbox\Sandbox;
use Drutiny\AuditResponse\AuditResponse;
use Symfony\Component\Process\Process;
use Drutiny\Attribute\AuditDoc;

/**
 * Scan files in a directory for matching criteria.
 * @Token(
 *   name = "results",
 *   description = "An array of results matching the scan criteria. Each match is an assoc array with the following keys: filepath, line, code, basename.",
 *   type = "array",
 *   default = {}
 * )
 */
#[AuditDoc(
    description: 'Scans files in a directory for patterns.',
    group: 'Filesystem, Unix and Git',
    tokens: ['results'],
)]
class CodeScan extends Audit
{

    public function configure():void
    {
        $this->addParameter(
            'directory',
            Parameter::OPTIONAL,
            'Absolute filepath to directory to scan',
            '%root'
        );
        $this->addParameter(
            'exclude',
            Parameter::OPTIONAL,
            'Absolute filepaths to directories omit from scanning',
        );
        $this->addParameter(
            'filetypes',
            Parameter::OPTIONAL,
            'file extensions to include in the scan',
        );
        $this->addParameter(
            'patterns',
            Parameter::OPTIONAL,
            'patterns to run over each matching file.',
        );
        $this->addParameter(
            'allowlist',
            Parameter::OPTIONAL,
            'Patterns which the \'patterns\' parameter may yield false positives from',
        );
        $this->addParameter(
            'maxdepth',
            Parameter::OPTIONAL,
            'An optional max depth for the scan.'
        );
    }


  /**
   * @inheritdoc
   */
    public function audit(Sandbox $sandbox)
    {
        $directory = $this->getParameter('directory', '%root');
        $stat = $this->target->getService('drush')->status(['format' => 'json'])->run(fn ($output) => json_decode($output, true));

        // Backwards compatibility. %paths is no longer present since Drush 8.
        if (!isset($stat['%paths'])) {
            foreach ($stat as $key => $value) {
                $stat['%paths']['%'.$key] = $value;
            }
        }

        $directory =  strtr($directory, $stat['%paths']);

        $command = ['find', $directory, '-type f'];

        // Add maxdepth to command if applicable.
        $maxdepth = $this->getParameter('maxdepth', null);
        if (is_int($maxdepth) && $maxdepth >= 0) {
            $command[] = '-maxdepth ' . $maxdepth;
        }

        $types = $this->getParameter('filetypes', []);

        if (!empty($types)) {
            $conditions = [];
            foreach ($types as $type) {
                $conditions[] = '-iname "*.' . $type . '"';
            }
            $command[] = '\( ' . implode(' -or ', $conditions) . ' \)';
        }

        foreach ($this->getParameter('exclude', []) as $filepath) {
            $filepath = strtr($filepath, $stat['%paths']);
            $command[] = "! -path '$filepath'";
        }

        $command[] = '| (xargs grep -nEH';
        $command[] = '"' . implode('|', $this->getParameter('patterns', [])) . '" || exit 0)';

        $allowlist = $this->getParameter('allowlist', []);
        if (!empty($allowlist)) {
            $command[] = "| (grep -vE '" . implode('|', $allowlist) . "' || exit 0)";
        }


        $command = implode(' ', $command);
        $this->logger->info('[' . __CLASS__ . '] ' . $command);
        $output = $this->target->execute(Process::fromShellCommandline($command));

        if (empty($output)) {
            return true;
        }

        $matches = array_filter(explode(PHP_EOL, $output));
        $matches = array_map(function ($line) {
            list($filepath, $line_number, $code) = explode(':', $line, 3);
            return [
            'file' => $filepath,
            'line' => $line_number,
            'code' => trim($code),
            'basename' => basename($filepath)
            ];
        }, $matches);

        $results = [
        'found' => count($matches),
        'findings' => $matches,
        'filepaths' => array_values(array_unique(array_map(function ($match) use ($stat) {
            return str_replace($stat['%paths']['%root'], '', $match['file']);
        }, $matches)))
        ];

        $this->set('results', $results);

        return empty($matches);
    }
}
