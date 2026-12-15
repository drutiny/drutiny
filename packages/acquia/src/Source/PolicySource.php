<?php

namespace Drutiny\Acquia\Source;

use Drutiny\Acquia\Api\SourceApi;
use Drutiny\Attribute\AsSource;
use Drutiny\LanguageManager;
use Drutiny\Policy;
use Drutiny\PolicySource\AbstractPolicySource;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Component\Yaml\Yaml;

/**
 * Load policies from CSKB.
 */
#[AsSource(name: 'acquia', weight: -80)]
class PolicySource extends AbstractPolicySource {

  use SourceBase;

  const API_ENDPOINT = 'jsonapi/node/policy';

  public function __construct(
    protected SourceApi $client,
    protected LanguageManager $languageManager,
    CacheInterface $cache,
    AsSource $source
  ) {
    parent::__construct(source: $source, cache: $cache);
  }

  /**
   * {@inheritdoc}
   */
  protected function doGetList(LanguageManager $languageManager): array {
    $list = [];
    $params = $this->getRequestParams();
    $params['query']['fields[node--policy]'] = 'field_name,field_class,title';
    $params['query']['fields[taxonomy_term--drutiny_audit_classes]'] = 'name';
    $params['query']['include'] = 'field_class';

    foreach ($this->client->getList($this->getApiPrefix().self::API_ENDPOINT, $params) as $item) {
      $list[$item['field_name']] = [
        'uuid' => $item['uuid'],
        'name' => $item['field_name'],
        'class' => $item['field_class'][0]['attributes']['name'],
        'title' => $item['title'],
        'language' => $languageManager->getCurrentLanguage(),
      ];
    }
    return $list;
  }

  /**
   * {@inheritdoc}
   */
  protected function doLoad(array $definition): Policy {
    $query = $this->getRequestParams();
    $query['query']['include'] = 'field_tags';
    $endpoint = $this->getApiPrefix().self::API_ENDPOINT.'/'.$definition['uuid'];
    $response = $this->client->get($endpoint, $query);

    $fields = $response['data']['attributes'];
    $definition['chart'] = !empty($fields['field_chart']) ? Yaml::parse($fields['field_chart']) : [];
    $definition['depends'] = !empty($fields['field_depends']) ? Yaml::parse($fields['field_depends']) : [];
    $definition['parameters'] = !empty($fields['field_parameters']) ? Yaml::parse($fields['field_parameters']) : [];
    $definition['build_parameters'] = !empty($fields['field_build_parameters']) ? Yaml::parse($fields['field_build_parameters']['value']) : [];

    if (isset($definition['parameters']['_chart'])) {
      unset($definition['parameters']['_chart']);
    }

    foreach ($response['included'] ?? [] as $include) {
        if ($include['id'] == $response['data']['relationships']['field_class']['data']['id']) {
            $definition['class'] = $include['attributes']['name'];
            break;
        }
    }

    $tags = [];
    foreach ($response['data']['relationships']['field_tags']['data'] as $relationship) {
        foreach ($response['included'] as $include) {
            if ($include['id'] == $relationship['id'] && $include['type'] == $relationship['type']) {
                $tags[] = $include['attributes']['name'];
            }
        }
    }

    $definition['tags'] = $tags;

    $definition['severity'] = $response['data']['attributes']['field_severity'];
    $definition['description'] = $response['data']['attributes']['field_description'];
    $definition['success'] = $response['data']['attributes']['field_success'];
    $definition['remediation'] = $response['data']['attributes']['field_remediation'];
    $definition['failure'] = $response['data']['attributes']['field_failure'];
    $definition['type'] = $response['data']['attributes']['field_type'];
    $definition['warning'] = $response['data']['attributes']['field_warning'];

    unset($definition['source']);

    $definition['severity'] = match ($definition['severity'] ?? false) {
        'low' => 'low',
        'high' => 'high',
        'critical' => 'critical',
        default => 'normal',
    };

    // Delegate to the core base, which constructs a Policy from the definition.
    return parent::doLoad($definition);
  }

}
