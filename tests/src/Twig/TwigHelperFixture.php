<?php

namespace DrutinyTests\Twig;

use Drutiny\Attribute\TwigDoc;
use Twig\Attribute\AsTwigFunction;

/**
 * Twig helpers declared by tests/twig.drutiny.yml and attributes.
 */
class TwigHelperFixture
{
    public function __construct(protected string $mark = '!')
    {
    }

    #[AsTwigFunction('fixture_shout')]
    #[TwigDoc(description: 'Shouts a word.')]
    public function shout(string $word, int $times = 1): string
    {
        return strtoupper($word) . str_repeat($this->mark, $times);
    }

    public static function reverse(string $text): string
    {
        return strrev($text);
    }
}
