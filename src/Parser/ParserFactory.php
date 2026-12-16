<?php

declare(strict_types=1);

namespace CodeArchaeology\Parser;

use PhpParser\Parser;

/** D4: the one place that knows php-parser 4 from 5. */
final class ParserFactory
{
    public static function create(): Parser
    {
        $factory = new \PhpParser\ParserFactory();

        // @phpstan-ignore function.alreadyNarrowedType (always true on php-parser 5, which phpstan sees)
        if (method_exists($factory, 'createForNewestSupportedVersion')) {
            return $factory->createForNewestSupportedVersion();
        }

        // php-parser 4; phpstan analyses against 5, where this API is gone
        // @phpstan-ignore method.notFound, classConstant.notFound
        return $factory->create(\PhpParser\ParserFactory::PREFER_PHP7);
    }
}
