<?php

namespace Drutiny\Twig;

use Twig\Attribute\AsTwigFilter;
use Twig\Attribute\AsTwigFunction;
use Twig\Attribute\AsTwigTest;
use Twig\TwigFilter;
use Twig\TwigFunction;
use Twig\TwigTest;

/**
 * The kinds of helper Drutiny adds to Twig.
 *
 * The values are the keys used in twig.drutiny.yml.
 */
enum HelperType: string
{
    case FILTER = 'filters';
    case FUNCTION = 'functions';
    case TEST = 'tests';

    /**
     * @return class-string<TwigFilter|TwigFunction|TwigTest>
     */
    public function twigClass(): string
    {
        return match ($this) {
            self::FILTER => TwigFilter::class,
            self::FUNCTION => TwigFunction::class,
            self::TEST => TwigTest::class,
        };
    }

    /**
     * The Twig attribute that declares this type of helper on a method.
     */
    public function attributeClass(): string
    {
        return match ($this) {
            self::FILTER => AsTwigFilter::class,
            self::FUNCTION => AsTwigFunction::class,
            self::TEST => AsTwigTest::class,
        };
    }

    public function label(): string
    {
        return ucfirst($this->value);
    }
}
