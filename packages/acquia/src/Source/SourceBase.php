<?php

namespace Drutiny\Acquia\Source;

use Drutiny\LanguageManager;

/**
 * Shared CSKB JSON:API request helpers for the Acquia policy/profile sources.
 *
 * Previously a base class; converted to a trait so the sources can extend the
 * core AbstractPolicySource/AbstractProfileSource bases (4.x source API).
 * Consuming classes must expose a SourceApi $client and a LanguageManager
 * $languageManager property.
 */
trait SourceBase
{
    public function getApiPrefix()
    {
        $lang_code = $this->languageManager->getCurrentLanguage();
        return $lang_code == 'en' ? '/' : $lang_code.'/';
    }

    protected function getRequestParams()
    {
        return ['query' => [
            'filter[status][value]' => 1,
            'filter[field_scope_visibility][value]' => 'external',
            'filter[field_compatibility][value]' => 'drutiny3',
            // Only include content that contains a translations for the
            // specified language.
            'filter[langcode]' => $this->languageManager->getCurrentLanguage(),
        ]];
    }
}
