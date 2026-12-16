<?php

namespace Drutiny\PolicySource;

use Drutiny\Attribute\AsSource;
use Drutiny\LanguageManager;
use Drutiny\Settings;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Symfony\Component\Finder\Finder;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;
use Symfony\Contracts\Cache\CacheInterface;

/**
 * Policies created and managed through the Drutiny MCP server.
 *
 * The directory is kept apart from localfs so the MCP server can only change
 * the policies it owns. Its weight is below localfs so a localfs policy with
 * the same name takes precedence.
 */
#[AsSource(name: 'mcp', weight: -20, cacheable: false)]
#[Autoconfigure(tags: ['policy.source'])]
class McpPolicySource extends AbstractPolicySource
{
    public function __construct(
        protected Settings $settings,
        protected LoggerInterface $logger,
        CacheInterface $cache,
        AsSource $source
    ) {
        parent::__construct(cache: $cache, source: $source);
    }

    public function getDirectory(): string
    {
        return $this->settings->get('policy.library.mcp');
    }

    /**
     * {@inheritdoc}
     */
    protected function doGetList(LanguageManager $languageManager): array
    {
        $directory = $this->getDirectory();
        if (!is_dir($directory)) {
            return [];
        }

        $list = [];
        // A new Finder each time so policies written since the last call are found.
        foreach ((new Finder())->files()->depth(0)->in($directory)->name('*.policy.yml') as $file) {
            try {
                $policy = Yaml::parse($file->getContents());
            } catch (ParseException $e) {
                $this->logger->error("YAML Parse error in " . $file . ": " . $e->getMessage());
                continue;
            }
            if (!is_array($policy) || !isset($policy['name'])) {
                continue;
            }
            $policy['uuid'] = md5($file->getPathname());
            $policy['uri'] = (string) $file;
            $policy['language'] ??= $languageManager->getDefaultLanguage();

            if ($policy['language'] != $languageManager->getCurrentLanguage()) {
                continue;
            }
            $list[$policy['name']] = $policy;
        }
        return $list;
    }
}
