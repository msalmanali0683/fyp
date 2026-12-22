<?php

namespace App\Support;

/**
 * Random first-login password for imported accounts. Readable (no 0/O/1/l/I)
 * and always has upper, lower, digit and symbol, so it meets Password::defaults().
 */
class TemporaryPassword
{
    private const UPPER = 'ABCDEFGHJKLMNPQRSTUVWXYZ';

    private const LOWER = 'abcdefghijkmnopqrstuvwxyz';

    private const DIGITS = '23456789';

    private const SYMBOLS = '@#$%&*!?';

    public static function generate(int $length = 12): string
    {
        $all = self::UPPER.self::LOWER.self::DIGITS.self::SYMBOLS;
        $chars = [
            self::pick(self::UPPER),
            self::pick(self::LOWER),
            self::pick(self::DIGITS),
            self::pick(self::SYMBOLS),
        ];

        while (count($chars) < $length) {
            $chars[] = self::pick($all);
        }

        for ($i = count($chars) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$chars[$i], $chars[$j]] = [$chars[$j], $chars[$i]];
        }

        return implode('', $chars);
    }

    private static function pick(string $set): string
    {
        return $set[random_int(0, strlen($set) - 1)];
    }
}
