<?php

namespace DrutinyTests;

use Drutiny\Settings;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBag;

class SettingsTest extends TestCase
{
    private function construct(object $parameters): array
    {
        $deprecations = [];
        set_error_handler(function (int $type, string $message) use (&$deprecations): bool {
            $deprecations[] = $message;
            return true;
        }, E_USER_DEPRECATED);
        try {
            $settings = new Settings($parameters);
        } finally {
            restore_error_handler();
        }
        return [$settings, $deprecations];
    }

    public function testPassingAContainerIsDeprecated(): void
    {
        [$settings, $deprecations] = $this->construct(new Container(new ParameterBag(['name' => 'value'])));

        $this->assertSame('value', $settings->get('name'));
        $this->assertSame([
            'Since drutiny/drutiny 4.0: Passing a "Symfony\Component\DependencyInjection\Container" to "Drutiny\Settings::__construct()" '
                . 'is deprecated; pass a "Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface" instead.',
        ], $deprecations);
    }

    public function testPassingAParameterBagIsNotDeprecated(): void
    {
        [$settings, $deprecations] = $this->construct(new ParameterBag(['name' => 'value']));

        $this->assertSame('value', $settings->get('name'));
        $this->assertSame([], $deprecations);
    }
}
