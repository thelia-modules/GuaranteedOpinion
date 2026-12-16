<?php

declare(strict_types=1);

/*
 * This file is part of the Thelia package.
 * http://www.thelia.net
 *
 * (c) OpenStudio <info@thelia.net>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace GuaranteedOpinion\Service;

/**
 * A text field of the API: empty or not a scalar means no value.
 */
final class ReviewText
{
    public static function nullable(mixed $value): ?string
    {
        if (null === $value || '' === $value) {
            return null;
        }

        return \is_scalar($value) ? (string) $value : null;
    }

    /**
     * The language code of the text (`lang` of the API, e.g. "fr"), lower case; anything that does not look like a
     * language code means no value.
     */
    public static function language(mixed $value): ?string
    {
        $language = strtolower(trim((string) self::nullable($value)));

        return 1 === preg_match('/^[a-z]{2,3}([_-][a-z0-9]{2,4})?$/', $language) ? $language : null;
    }

    /**
     * A 0/1 flag of the API (`transl`): absent or empty means unknown.
     */
    public static function flag(mixed $value): ?bool
    {
        $flag = self::nullable($value);

        return null === $flag ? null : '0' !== $flag && 'false' !== strtolower($flag);
    }
}
