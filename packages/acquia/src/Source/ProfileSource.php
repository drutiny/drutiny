<?php

namespace Drutiny\Acquia\Source;

use Drutiny\Acquia\Api\SourceApi;
use Drutiny\Attribute\AsSource;
use Drutiny\LanguageManager;
use Drutiny\Profile;
use Drutiny\ProfileFactory;
use Drutiny\ProfileSource\AbstractProfileSource;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Component\Yaml\Yaml;
use Symfony\Component\Yaml\Exception\ParseException;

/**
 * Load profiles from CSKB.
 */
#[AsSource(name: 'acquia', weight: -80)]
class ProfileSource extends AbstractProfileSource
{
    use SourceBase;

    public const API_ENDPOINT = 'jsonapi/node/profile';

    public function __construct(
        protected SourceApi $client,
        protected LanguageManager $languageManager,
        CacheInterface $cache,
        ProfileFactory $profileFactory,
        AsSource $source
    ) {
        parent::__construct(source: $source, cache: $cache, profileFactory: $profileFactory);
    }

    /**
     * {@inheritdoc}
     */
    protected function doGetList(LanguageManager $languageManager): array
    {
        $list = [];
        $query = $this->getRequestParams();
        $query['query']['fields[node--profile]'] = 'title,field_name';

        foreach ($this->client->getList($this->getApiPrefix().self::API_ENDPOINT, $query) as $item) {
            $list[$item['field_name']] = [
                'name' => $item['field_name'],
                'title' => $item['title'],
                'uuid' => $item['uuid'],
                'language' => $languageManager->getCurrentLanguage(),
            ];
        }
        return $list;
    }

    /**
     * {@inheritdoc}
     */
    protected function doLoad(array $definition): Profile
    {
        $query = $this->getRequestParams();
        $endpoint = $this->getApiPrefix().self::API_ENDPOINT.'/'.$definition['uuid'];
        $response = $this->client->get($endpoint, $query);

        $fields = $response['data']['attributes'];
        $policies = $this->normaliseSeverity(Yaml::parse($fields['field_policies']));

        $profile = [
          'title' => $fields['title'],
          'name' => $fields['field_name'],
          'uuid' => $definition['uuid'],
          'description' => $fields['field_description'],
          'policies' => $policies,
          'include' => $fields['field_include'],
          'format' => [
            'html' => [
              'template' => $fields['field_html_template'],
              'content' => $fields['field_html_content'],
            ]
          ]
        ];

        if (isset($fields['field_dependencies'])) {
            $profile['dependencies'] = $this->normaliseSeverity(Yaml::parse($fields['field_dependencies']));
        }

        try {
            $profile['excluded_policies'] = !empty($fields['field_excluded_policies']) ? Yaml::parse($fields['field_excluded_policies']) : [];
        } catch (ParseException $e) {
        }

        return parent::doLoad($profile);
    }

    /**
     * Normalise policy severity values to the canonical string set.
     */
    private function normaliseSeverity(array $policies): array
    {
        foreach ($policies as $policy_name => $info) {
            $policies[$policy_name]['severity'] = match ($info['severity'] ?? false) {
                'low' => 'low',
                'high' => 'high',
                'critical' => 'critical',
                default => 'normal',
            };
        }
        return $policies;
    }
}
