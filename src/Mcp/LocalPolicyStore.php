<?php

namespace Drutiny\Mcp;

use Drutiny\Audit\AbstractAnalysis;
use Drutiny\AuditFactory;
use Drutiny\LanguageManager;
use Drutiny\Policy;
use Drutiny\PolicyFactory;
use Drutiny\Settings;
use InvalidArgumentException;
use ReflectionClass;
use RuntimeException;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Yaml\Yaml;
use Throwable;

/**
 * Writes policies to the localfs policy source.
 */
class LocalPolicyStore
{
    public const SOURCE = 'localfs';

    // Keys derived by the localfs source that should not be stored.
    private const DERIVED_KEYS = ['uuid', 'uri', 'source'];

    private const KEY_ORDER = [
        'title', 'name', 'class', 'description', 'language',
        'tags', 'severity', 'type',
        'depends', 'build_parameters', 'parameters',
        'success', 'failure', 'remediation', 'warning',
        'chart',
    ];

    public function __construct(
        protected PolicyFactory $policyFactory,
        protected AuditFactory $auditFactory,
        protected LanguageManager $languageManager,
        protected Settings $settings,
        protected Filesystem $filesystem,
    ) {
    }

    public function getDirectory(): string
    {
        $directory = (array) $this->settings->get('policy.library.fs');
        return array_shift($directory);
    }

    /**
     * The localfs source only scans directories that exist when it is built.
     */
    public function ensureDirectory(): void
    {
        $this->filesystem->mkdir($this->getDirectory());
    }

    /**
     * @return array{0: Policy, 1: string} The created policy and its filepath.
     */
    public function create(array $definition): array
    {
        $name = $definition['name'] ?? null;
        if (!is_string($name) || !preg_match('/^[A-Za-z0-9][A-Za-z0-9_:.\-]*$/', $name)) {
            throw new InvalidArgumentException('A policy name is required and may only contain letters, numbers, ":", "_", "." and "-".');
        }
        if ($existing = $this->policyFactory->getPolicyList(true)[$name] ?? null) {
            throw new InvalidArgumentException("Policy '$name' already exists in the '{$existing['source']}' source.");
        }

        $definition = $this->clean($definition);
        // The policy list requires the class to be declared to check availability.
        $definition['class'] ??= AbstractAnalysis::class;
        $this->validate($definition);

        $this->ensureDirectory();
        $filepath = $this->getDirectory() . DIRECTORY_SEPARATOR . str_replace(':', '-', $name) . '.policy.yml';
        if (file_exists($filepath)) {
            throw new InvalidArgumentException("$filepath already exists.");
        }
        $this->write($filepath, $definition);

        return [$this->reload($name), $filepath];
    }

    /**
     * Merge changes into an existing local policy. Null values remove a key.
     *
     * @return array{0: Policy, 1: string} The updated policy and its filepath.
     */
    public function update(string $name, array $changes): array
    {
        $filepath = $this->getFilepath($name);
        if (isset($changes['name']) && $changes['name'] !== $name) {
            throw new InvalidArgumentException('Policies cannot be renamed. Create a new policy and delete this one instead.');
        }

        $definition = Yaml::parseFile($filepath);
        foreach ($changes as $key => $value) {
            if ($value === null) {
                unset($definition[$key]);
                continue;
            }
            $definition[$key] = $value;
        }

        $definition = $this->clean($definition);
        $this->validate($definition);
        $this->write($filepath, $definition);

        return [$this->reload($name), $filepath];
    }

    /**
     * @return string The deleted filepath.
     */
    public function delete(string $name): string
    {
        $filepath = $this->getFilepath($name);
        $this->filesystem->remove($filepath);
        $this->policyFactory->resetPolicyList();
        return $filepath;
    }

    private function getFilepath(string $name): string
    {
        $list = $this->policyFactory->getSourcePolicyList(self::SOURCE);
        if (!isset($list[$name])) {
            $source = $this->policyFactory->getPolicyList(true)[$name]['source'] ?? null;
            throw new InvalidArgumentException($source === null
                ? "Policy '$name' does not exist."
                : "Policy '$name' is provided by the '$source' source. Only localfs policies can be modified.");
        }
        $filepath = $list[$name]['uri'];
        // Policies shipped by Composer packages would be overwritten on update.
        if (str_contains(strtr($filepath, '\\', '/'), '/vendor/')) {
            throw new InvalidArgumentException("Policy '$name' is provided by an installed package ($filepath) and cannot be modified. Use policyCreate to create a new local policy instead.");
        }
        if (!is_file($filepath) || !is_writable($filepath)) {
            throw new RuntimeException("Policy file $filepath is not writable.");
        }
        return $filepath;
    }

    private function clean(array $definition): array
    {
        foreach (self::DERIVED_KEYS as $key) {
            unset($definition[$key]);
        }
        $allowed = array_map(
            fn ($p) => $p->getName(),
            (new ReflectionClass(Policy::class))->getConstructor()->getParameters()
        );
        $unknown = array_diff(array_keys($definition), $allowed);
        if (!empty($unknown)) {
            throw new InvalidArgumentException('Unknown policy fields: ' . implode(', ', $unknown) . '. See ' . Resources::POLICY_SCHEMA . '.');
        }
        return $definition;
    }

    /**
     * Ensure the definition can be instantiated as a policy.
     */
    private function validate(array $definition): void
    {
        foreach (['title', 'name', 'description'] as $key) {
            if (!isset($definition[$key]) || !is_string($definition[$key]) || trim($definition[$key]) === '') {
                throw new InvalidArgumentException("Policy field '$key' is required.");
            }
        }
        $class = $definition['class'] ?? null;
        if ($class !== null && !$this->auditFactory->has($class)) {
            throw new InvalidArgumentException("Audit class '$class' is not available.");
        }
        try {
            new Policy(...($definition + ['uuid' => 'validation', 'source' => self::SOURCE]));
        } catch (Throwable $e) {
            throw new InvalidArgumentException('Invalid policy definition: ' . $e->getMessage(), 0, $e);
        }
    }

    private function write(string $filepath, array $definition): void
    {
        $yaml = [];
        foreach (self::KEY_ORDER as $key) {
            if (array_key_exists($key, $definition)) {
                $yaml[$key] = $definition[$key];
            }
        }
        $yaml += $definition;
        $this->filesystem->dumpFile($filepath, Yaml::dump($yaml, 6, 2, Yaml::DUMP_MULTI_LINE_LITERAL_BLOCK));
        $this->policyFactory->resetPolicyList();
    }

    private function reload(string $name): Policy
    {
        $list = $this->policyFactory->getSourcePolicyList(self::SOURCE);
        if (!isset($list[$name])) {
            throw new RuntimeException("Policy '$name' was written but the localfs source did not load it. Check the policy language matches '{$this->languageManager->getCurrentLanguage()}'.");
        }
        return $this->policyFactory->getSource(self::SOURCE)->load($list[$name]);
    }
}
