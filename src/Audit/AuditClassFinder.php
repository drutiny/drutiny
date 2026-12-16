<?php

namespace Drutiny\Audit;

use Drutiny\Attribute\RenamedFrom;
use Phar;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use Symfony\Component\Finder\Finder;

/**
 * Discover audit classes in extension "Audit" directories.
 *
 * Used at runtime by AuditFactory and at compile time by
 * AuditServiceLocatorPass so both see the same audit classes.
 */
final class AuditClassFinder
{
    /**
     * @param string[] $dirs Extension directories to search.
     * @return array<string, class-string<AuditInterface>> Audit classes keyed by class name and any #[RenamedFrom] names.
     */
    public static function find(array $dirs, ?LoggerInterface $logger = null): array
    {
        $files = (new Finder)->in($dirs)
            ->path('Audit')
            ->name('*.php');

        $registry = [];
        foreach ($files as $file) {
            // In Phar contexts, getRealPath() can return false. This is not supported.
            if ($file->getRealPath() === false && Phar::running() !== '') {
                $logger?->warning("Cannot extract class name from file: {$file->getFilename()}. Phar context not supported.");
                continue;
            }
            $class_name = self::extractClassNameFromFile($file->getRealPath());
            if (!$class_name) {
                continue;
            }
            try {
                $reflection = new ReflectionClass($class_name);
                if (!$reflection->implementsInterface(AuditInterface::class)) {
                    continue;
                }
                $registry[$class_name] = $class_name;
                foreach ($reflection->getAttributes(RenamedFrom::class) as $attribute) {
                    $registry[$attribute->newInstance()->oldName] = $class_name;
                }
            } catch (\Error $e) {
                // When running --no-dev, tests will be missing PHPUnit classes.
                if (!str_contains($e->getMessage(), 'PHPUnit')) {
                    $logger?->warning("Error processing audit class $class_name: " . $e->getMessage());
                }
            }
        }
        return $registry;
    }

    /**
     * Extract the fully qualified class name from a PHP file.
     * Excludes abstract classes, interfaces, traits, and classes that don't follow PSR-4 naming.
     */
    private static function extractClassNameFromFile(string $filePath): ?string
    {
        $content = file_get_contents($filePath);
        if ($content === false) {
            return null;
        }

        // Get the expected class name from the filename (PSR-4 standard)
        $expectedClassName = pathinfo($filePath, PATHINFO_FILENAME);

        $namespace = null;
        if (preg_match('/^namespace\s+([^;]+);/m', $content, $matches)) {
            $namespace = trim($matches[1]);
        }

        // Check for abstract classes, interfaces, or traits - exclude them
        if (preg_match('/^(?:abstract\s+class|interface|trait)\s+/m', $content)) {
            return null;
        }

        $className = null;
        if (preg_match('/^class\s+([a-zA-Z_\x7f-\xff][a-zA-Z0-9_\x7f-\xff]*)/m', $content, $matches)) {
            $className = trim($matches[1]);
        }

        // Ensure PSR-4 compliance: class name must match filename
        if (!$className || $className !== $expectedClassName) {
            return null;
        }

        return $namespace ? $namespace . '\\' . $className : $className;
    }
}
