<?php

namespace DrutinyTests;

use Drutiny\Kernel;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Extension discovery when drutiny/drutiny is a Composer dependency.
 */
class KernelExtensionDiscoveryTest extends TestCase
{
    private string $projectDir;

    protected function setUp(): void
    {
        $this->projectDir = sys_get_temp_dir() . '/drutiny-kernel-' . bin2hex(random_bytes(4));
        $fs = new Filesystem();
        $vendor = $this->projectDir . '/vendor';
        $fs->dumpFile("$vendor/drutiny/drutiny/drutiny.yml", "parameters: {}\n");
        $fs->dumpFile("$vendor/drutiny/drutiny/packages/gated/drutiny.yml", "parameters: { gated: true }\n");
        $fs->dumpFile("$vendor/drutiny/drutiny/packages/gated/package.yml", "requires:\n  - acme/not-installed\n");
        $fs->dumpFile("$vendor/drutiny/drutiny/packages/ungated/drutiny.yml", "parameters: { ungated: true }\n");
        $fs->dumpFile("$vendor/acme/extension/drutiny.yml", "parameters: { acme: true }\n");
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->projectDir);
    }

    private function findFiles(): array
    {
        $kernel = new class ('production', 'test', $this->projectDir) extends Kernel {
            public function __construct(string $environment, string $version, private string $dir)
            {
                parent::__construct($environment, $version);
            }
            public function getProjectDir(): string
            {
                return $this->dir;
            }
            protected function getWorkingDirectory(): string
            {
                return $this->dir;
            }
            protected function getHomeDirectory(): string
            {
                return $this->dir . '/home';
            }
            protected function getPackagesDirectory(): string
            {
                return $this->dir . '/vendor/drutiny/drutiny/packages';
            }
            public function files(): array
            {
                return array_values($this->findExtensionConfigFiles());
            }
        };
        return $kernel->files();
    }

    public function testPharProjectUsesWritableCacheDir(): void
    {
        $kernel = new class ('production', 'test') extends Kernel {
            public function getProjectDir(): string
            {
                return 'phar:///nonexistent/drutiny.phar';
            }
        };
        $dir = $kernel->getCacheDir();
        $this->assertStringStartsWith(sys_get_temp_dir() . '/drutiny-', $dir);
        $this->assertNotSame($dir, (new class ('production', 'test') extends Kernel {
            public function getProjectDir(): string
            {
                return 'phar:///nonexistent/other.phar';
            }
        })->getCacheDir());
    }

    public function testBundledPackagesInVendorAreGated(): void
    {
        $vendor = $this->projectDir . '/vendor';
        foreach ([$this->findFiles(), $this->findFiles()] as $files) {
            $this->assertContains("$vendor/drutiny/drutiny/drutiny.yml", $files);
            $this->assertContains("$vendor/acme/extension/drutiny.yml", $files);
            $this->assertContains("$vendor/drutiny/drutiny/packages/ungated/drutiny.yml", $files);
            $this->assertNotContains("$vendor/drutiny/drutiny/packages/gated/drutiny.yml", $files);
            $this->assertCount(1, array_keys($files, "$vendor/drutiny/drutiny/packages/ungated/drutiny.yml"));
        }
    }
}
