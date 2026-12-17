<?php

namespace Drutiny\Audit\Composer;

use Drutiny\Attribute\DataProvider;
use Drutiny\Attribute\Parameter;
use Drutiny\Attribute\Type;
use Drutiny\Audit\AbstractAnalysis;
use Drutiny\Audit\DynamicParameterType;
use Psr\Cache\CacheItemInterface;
use Symfony\Component\Process\Process;
use Drutiny\Attribute\AuditDoc;

/**
 * Audit a target's Composer dependencies for known security advisories.
 *
 * This runs `composer audit` (which queries the Packagist security advisory
 * database against the project's composer.lock) on the target and exposes the
 * reported advisories and abandoned packages to the policy for evaluation.
 *
 * It replaces the former drutiny/local-php-security-checker plugin, which
 * shelled out to the now-deprecated fabpot/local-php-security-checker binary;
 * `composer audit` is built into Composer 2.4+ and requires no extra tooling.
 */
#[Parameter(
    name: 'directory',
    description: 'The working directory to run `composer audit` in (where composer.json/composer.lock live). Supports target property replacement, e.g. %root%.',
    type: Type::STRING,
    preprocess: DynamicParameterType::REPLACE,
    default: '.',
)]
#[Parameter(
    name: 'composer_bin',
    description: 'The composer executable to invoke on the target.',
    type: Type::STRING,
    default: 'composer',
)]
#[Parameter(
    name: 'abandoned',
    description: 'How to treat abandoned packages: "report" (include in data, default), "fail" (treat as an advisory) or "ignore".',
    type: Type::STRING,
    default: 'report',
)]
#[AuditDoc(
    description: 'Runs `composer audit --format=json --locked` on the target and exposes the advisories, '
        . 'abandoned packages and severity counts. Used by the bundled `Composer:SecurityAudit` policy.',
    group: 'Composer',
    tokens: ['abandoned', 'abandoned_count', 'advisories', 'advisories_by_package', 'advisory_count', 'error', 'severity_counts'],
)]
class SecurityAudit extends AbstractAnalysis
{
    #[DataProvider]
    protected function auditDependencies(): void
    {
        $dir = $this->getParameter('directory', '.');
        $bin = $this->getParameter('composer_bin', 'composer');
        $abandoned = $this->getParameter('abandoned', 'report');

        $args = [
            $bin,
            'audit',
            '--format=json',
            '--no-interaction',
            '--working-dir=' . $dir,
            '--locked',
        ];
        if ($abandoned === 'ignore') {
            $args[] = '--abandoned=ignore';
        } elseif ($abandoned === 'fail') {
            $args[] = '--abandoned=fail';
        } else {
            $args[] = '--abandoned=report';
        }

        $command = Process::fromShellCommandline(implode(' ', $args));

        // `composer audit` exits non-zero when it finds advisories (or, with
        // --abandoned=fail, abandoned packages). That is the normal signal, not
        // a transport failure, so the JSON is parsed regardless of exit code.
        $report = $this->target->execute($command, function (Process $process, CacheItemInterface $cache) {
            // Don't cache a run that produced no parseable output (e.g. composer
            // missing, or no composer.lock) so a fixed environment re-audits.
            $output = trim($process->getOutput());
            $data = json_decode($output, true);
            if (!is_array($data)) {
                $cache->expiresAfter(0);
                return [
                    'error' => $process->getErrorOutput() ?: $output ?: 'composer audit produced no output',
                    'advisories' => [],
                    'abandoned' => [],
                ];
            }
            return $data;
        });

        $advisories = $report['advisories'] ?? [];
        $abandonedPackages = $report['abandoned'] ?? [];

        // Flatten advisories (keyed by package => list) into a single list that
        // is easy to iterate and tabulate in a policy.
        $flat = [];
        $severityCounts = ['critical' => 0, 'high' => 0, 'medium' => 0, 'low' => 0, 'unknown' => 0];
        foreach ($advisories as $packageName => $packageAdvisories) {
            foreach ($packageAdvisories as $advisory) {
                $severity = strtolower((string) ($advisory['severity'] ?? 'unknown')) ?: 'unknown';
                if (!isset($severityCounts[$severity])) {
                    $severity = 'unknown';
                }
                $severityCounts[$severity]++;
                $flat[] = [
                    'package' => $advisory['packageName'] ?? $packageName,
                    'advisoryId' => $advisory['advisoryId'] ?? null,
                    'cve' => $advisory['cve'] ?? null,
                    'title' => $advisory['title'] ?? null,
                    'link' => $advisory['link'] ?? null,
                    'affectedVersions' => $advisory['affectedVersions'] ?? null,
                    'severity' => $severity,
                    'reportedAt' => $advisory['reportedAt'] ?? null,
                ];
            }
        }

        if (isset($report['error'])) {
            $this->set('error', $report['error']);
        }
        $this->set('advisories', $flat);
        $this->set('advisories_by_package', $advisories);
        $this->set('abandoned', $abandonedPackages);
        $this->set('advisory_count', count($flat));
        $this->set('abandoned_count', count($abandonedPackages));
        $this->set('severity_counts', $severityCounts);
    }
}
