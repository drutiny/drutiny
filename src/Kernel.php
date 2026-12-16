<?php

namespace Drutiny;

use Composer\InstalledVersions;
use Drutiny\Attribute\CompilerPass;
use Drutiny\Console\Application;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\Config\Loader\DelegatingLoader;
use Symfony\Component\Config\Loader\LoaderResolver;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Loader\PhpFileLoader;
use Symfony\Component\DependencyInjection\Loader\YamlFileLoader;
use Symfony\Component\EventDispatcher\GenericEvent;
use ProjectServiceContainer;
use Psr\EventDispatcher\StoppableEventInterface;
use ReflectionClass;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\Dumper\PhpDumper;
use Symfony\Component\Finder\Finder;
use Symfony\Component\Yaml\Yaml;
use Twig\Error\RuntimeError;

class Kernel
{
    private const CONFIG_EXTS = '.{php,yaml,yml}';
    private const CONTAINER_SUFFIX = '.container.php';
    public const CONTAINER_EXTENSIONS = '.container-extensions.json';
    private ContainerInterface $container;
    private bool $initialized = false;
    private array $compilers = [];
    private string $containerFilepath;
    private array $extensionFilepaths = [];

    public function __construct(private string $environment, private string $version)
    {
    }

    /**
     * Add a compiler pass to the container.
     */
    public function addCompilerPass(CompilerPassInterface $compiler, string $type = PassConfig::TYPE_BEFORE_OPTIMIZATION, int $priority = 0):self
    {
        if (isset($this->container)) {
            throw new \Exception("Cannot add compiler pass. Container already initialized.");
        }
        $this->compilers[] = [$compiler, $type, $priority];
        return $this;
    }

    /**
     * Get the dependency injection container.
     */
    public function getContainer():ContainerInterface
    {
        if (!isset($this->container)) {
            $this->container = $this->initializeContainer($this->environment != 'production');
        }
        return $this->container;
    }

    public function getApplication():Application
    {
        return $this->getContainer()->get(Application::class);
    }

    /**
     * Get the project directory of the drutiny project.
     */
    public function getProjectDir(): string
    {
        return DRUTINY_LIB;
    }

    /**
     * Get the directory where the compiled container is cached.
     *
     * Uses the project's .cache directory when writable, otherwise (e.g. when
     * running from inside a read-only phar) a per-project temp directory.
     */
    public function getCacheDir(): string
    {
        $project_dir = $this->getProjectDir();
        $dir = "$project_dir/.cache";
        if (is_dir($dir) ? $this->isWritableDir($dir) : $this->isWritableDir($project_dir)) {
            return $dir;
        }
        return sys_get_temp_dir() . '/drutiny-' . hash('md5', $project_dir);
    }

    private function isWritableDir(string $dir): bool
    {
        return !str_starts_with($dir, 'phar://') && is_writable($dir);
    }

    /**
     * Get the location of the extension discovery cache file.
     *
     * A file shipped in the project (e.g. inside a phar) is preferred, then
     * the project directory if writable, then the cache directory.
     */
    protected function getExtensionsCacheFile(): string
    {
        $file = $this->getProjectDir() . '/' . self::CONTAINER_EXTENSIONS;
        if (file_exists($file) || $this->isWritableDir($this->getProjectDir())) {
            return $file;
        }
        return $this->getCacheDir() . '/' . self::CONTAINER_EXTENSIONS;
    }

    /**
     * Initializes the service container.
     *
     * The cached version of the service container is used when fresh, otherwise the
     * container is built.
     */
    protected function initializeContainer($rebuild = false):ContainerInterface
    {
        // Any change to the config files will generate a new container build.
        $config_files = $this->findExtensionConfigFiles();
        $id = hash('md5', implode('-', array_keys($config_files)));

        $this->containerFilepath = $this->getCacheDir() . '/' . $id . self::CONTAINER_SUFFIX;
        is_dir(dirname($this->containerFilepath)) || mkdir(dirname($this->containerFilepath), 0777, true);

        if (file_exists($this->containerFilepath) && !$rebuild) {
            require_once $this->containerFilepath;
            $this->container = new ProjectServiceContainer();
        } else {
            $this->container = $this->buildContainer($config_files);
            $this->container->setParameter('environment', $this->environment);
            $this->container->setParameter('version', $this->version);
            $this->container->compile();

            $this->writePhpContainer();
        }
        $this->initialized = true;
        $this->cleanOldContainers();

        return $this->container;
    }

    protected function writePhpContainer():void
    {
        // Ensure the Drutiny config directory is available.
        is_dir($this->container->getParameter('drutiny_config_dir')) or
        mkdir($this->container->getParameter('drutiny_config_dir'), 0744, true);

        if (is_writeable(dirname($this->containerFilepath))) {
            $dumper = new PhpDumper($this->container);
            file_put_contents($this->containerFilepath, $dumper->dump());
        }
    }

    /**
     * Clean up old generated containers.
     */
    protected function cleanOldContainers():void
    {
        $files = glob(dirname($this->containerFilepath) . '/*' . self::CONTAINER_SUFFIX) ?: [];
        foreach ($files as $file) {
            $age = time() - filemtime($file);
            // Delete files that are not the current container file and
            // are older than 30 days old.
            if ($file != $this->containerFilepath && $age > 2592000) {
                unlink($file);
            }
        }
    }

    /**
     * Clear the container and force a rebuild.
     */
    public function refresh():void
    {
        foreach ([$this->containerFilepath, $this->getExtensionsCacheFile()] as $file) {
            if (file_exists($file) && $this->isWritableDir(dirname($file))) {
                unlink($file);
            }
        }
        $this->initialized = false;
        unset($this->container);
    }

    /**
       * Builds the service container.
       *
       * @return ContainerBuilder The compiled service container
       *
       * @throws \RuntimeException
       */
    protected function buildContainer(array $config_files):ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->addObjectResource($this);

        $loader = $this->getContainerLoader($container);

        $dirs = $this->findExtensionDirectories();

        foreach ($dirs as $dir) {
            $filepath = $dir . '/compiler.drutiny.yml';
            if (!file_exists($filepath)) {
                continue;
            }
            $compiler = Yaml::parseFile($filepath);

            if (!is_array($compiler) || !isset($compiler['compiler_pass']) || !is_array($compiler['compiler_pass'])) {
                throw new RuntimeError("Invalid format for $filepath. Must contain compiler_pass declaration as an array.");
            }

            foreach ($compiler['compiler_pass'] as $index => $params) {
                if (is_string($params)) {
                    $params = ['class' => $params];
                }
                if (!is_array($params)) {
                    throw new RuntimeError("Invalid syntax in $filepath in compiler_pass at index $index: must be an object. " . ucfirst(gettype($params)) . ' given.');
                }
                $class_name = $params['class'] ?? throw new RuntimeError("No class parameter defined at index $index in $filepath.");
                $args = $params['args'] ?? [];

                if (!is_array($args)) {
                    throw new RuntimeError("Args must be an array at index $index in $filepath.");
                }
                
                $reflection = new ReflectionClass($class_name);
                $attributes = $reflection->getAttributes(CompilerPass::class);
                $attribute = isset($attributes[0]) ? $attributes[0]->newInstance() : new CompilerPass();
                $attribute->configure($container, $reflection->newInstance(...$args));
            }
        }

        foreach ($this->compilers as [$pass, $type, $priority]) {
            $container->addCompilerPass($pass, $type, $priority);
        }

        $container->setParameter('user_home_dir', getenv('HOME'));
        $container->setParameter('drutiny_core_dir', \dirname(__DIR__));
        $container->setParameter('project_dir', $this->getProjectDir());
        $container->setParameter('extension.files', $config_files);
        $container->setParameter('extension.dirs', $dirs);

        // Create config loader.
        foreach (array_reverse($config_files) as $config_file) {
            $loader->load($config_file);
        }

        return $container;
    }

    /**
     * Get the current working directory.
     */
    protected function getWorkingDirectory(): string
    {
        return getcwd();
    }

    protected function getHomeDirectory(): string
    {
        return getenv('HOME').'/.drutiny';
    }

    /**
     * Get the directory of the packages bundled with drutiny/drutiny.
     *
     * This is relative to the drutiny/drutiny install, which is in vendor/
     * when Drutiny is a Composer dependency of another project.
     */
    protected function getPackagesDirectory(): string
    {
        return \dirname(__DIR__) . '/packages';
    }

    /**
     * Locate where all drutiny extensions are in the project.
     */
    protected function findExtensionDirectories():array
    {
        return array_values(array_unique(array_map(fn ($f) => dirname($f), $this->findExtensionConfigFiles())));
    }

    protected function findExtensionConfigFiles(): array
    {
        if (!empty($this->extensionFilepaths)) {
            return $this->extensionFilepaths;
        }

        // Load environment files as priority followed by env agnostic configuration.
        $names = ['drutiny.' . $this->environment, 'drutiny'];
        $types = ['.yml', '.yaml', '.php'];
        $filenames = [];
        foreach ($names as $name) {
            foreach ($types as $type) {
                $filenames[] = $name . $type;
            }
        }

        // Load any drutiny config files from the working directory as highest priority, then the home directory.
        // These are not cached because they can change based on install environment. But the config file locations
        // are fast to check so caching wouldn't have a large impact anyway.
        $files = [];
        foreach ([$this->getWorkingDirectory(), $this->getHomeDirectory(), $this->getProjectDir()] as $directory) {
            $files = array_merge($files, array_filter(
                array_map(
                    fn ($filename) => "$directory/$filename",
                    $filenames
                ),
                'file_exists'
            ));
        }

        $cache_file = $this->getExtensionsCacheFile();
        if (file_exists($cache_file)) {
            $cache_files = json_decode(file_get_contents($cache_file), true);
        } else {
            $finder = new Finder;
            $finder->in($this->getProjectDir().'/vendor')->exclude('tests')->files()->name('drutiny'.self::CONFIG_EXTS);

            $cache_files = [];
            foreach ($finder as $file) {
                $cache_files[] = implode(DIRECTORY_SEPARATOR, array_filter([$file->getRelativePath(), $file->getFilename()]));
            }
            is_dir(dirname($cache_file)) || mkdir(dirname($cache_file), 0777, true);
            file_put_contents($cache_file, json_encode($cache_files));
        }
        // Bundled packages are discovered below so their package.yml gates
        // apply. Also filters lists cached before this exclusion existed.
        $cache_files = array_filter($cache_files, fn ($p) => !str_starts_with(strtr($p, '\\', '/'), 'drutiny/drutiny/packages/'));
        $files = array_merge($files, array_map(fn($p) => $this->getProjectDir() . "/vendor/$p", $cache_files));

        // Discover bundled monorepo packages under packages/*. Unlike vendor
        // extensions, these ship inside drutiny/drutiny but a plugin only
        // activates when its optional dependencies are installed. Each package
        // may declare a `requires:` list of Composer package names in its
        // package.yml; if any are missing the package stays dormant (its config
        // is not loaded) so the service container never references classes from
        // an uninstalled dependency. This set is recomputed on every build (not
        // cached) so toggling a dependency re-evaluates the gate; the container
        // id is derived from these files' contents, so adding/removing a gated
        // package automatically invalidates the compiled container.
        $packages_dir = $this->getPackagesDirectory();
        if (is_dir($packages_dir)) {
            foreach (new \DirectoryIterator($packages_dir) as $pkg) {
                if (!$pkg->isDir() || $pkg->isDot()) {
                    continue;
                }
                $pkg_path = $pkg->getPathname();

                $manifest = $pkg_path . '/package.yml';
                if (file_exists($manifest)) {
                    $meta = Yaml::parseFile($manifest) ?: [];

                    // `requires:` — ALL listed packages must be installed.
                    $requires = (array) ($meta['requires'] ?? []);
                    $missing = array_filter($requires, fn ($p) => !InstalledVersions::isInstalled($p));
                    if (!empty($missing)) {
                        continue;
                    }

                    // `requires_any:` — AT LEAST ONE listed package must be
                    // installed. Use this when a package offers several
                    // independent integrations (e.g. the bulk plugin's AMQP and
                    // AWS SQS transports) and should activate as soon as any one
                    // of them is available. The package's config is then
                    // responsible for registering only the services whose
                    // dependencies are actually present (see packages/bulk).
                    $requiresAny = (array) ($meta['requires_any'] ?? []);
                    if (!empty($requiresAny) && !array_filter($requiresAny, fn ($p) => InstalledVersions::isInstalled($p))) {
                        continue;
                    }
                }

                foreach ($filenames as $filename) {
                    $candidate = $pkg_path . '/' . $filename;
                    if (file_exists($candidate)) {
                        $files[] = $candidate;
                    }
                }
            }
        }

        $hashes = array_map(fn ($f) => substr(hash('md5', file_get_contents($f)), 0, 8), $files);
        
        // Ensure array_unqiue choses latest duplicate as order priority.
        $this->extensionFilepaths = array_combine($hashes, $files);

        return $this->extensionFilepaths;
    }

    /**
       * Returns a loader for the container.
       *
       * @return DelegatingLoader The loader
       */
    protected function getContainerLoader(ContainerInterface $container):LoaderInterface
    {
        $locator = new FileLocator([$this->getProjectDir()]);
        $resolver = new LoaderResolver([
            new YamlFileLoader($container, $locator),
            new PhpFileLoader($container, $locator),
        ]);

        return new DelegatingLoader($resolver);
    }

    /**
     * Use the EventDispatcher to dispatch an event.
     */
    public function dispatchEvent($subject = null, array $arguments = []):StoppableEventInterface
    {
        return $this->getContainer()
          ->get('event_dispatcher')
          ->dispatch(new GenericEvent($subject, $arguments), $subject);
    }
}
