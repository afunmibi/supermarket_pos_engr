<?php

namespace App\Banking;

/**
 * The banks the business keeps money with.
 *
 * The head office (the default branch) may bank with every bank on the list.
 * Branch offices receive money through Moniepoint only, and every branch keeps
 * that Moniepoint account permanently.
 */
class Banks
{
    public const MONIEPOINT = 'Moniepoint';

    /**
     * @var array<int, string>
     */
    public const ALL = [
        'Stanbic',
        'OPay',
        self::MONIEPOINT,
        'UBA',
        'Zenith Bank',
        'Wema',
        'Sterling',
    ];

    /**
     * The banks an outlet may hold an account with.
     *
     * @return array<int, string>
     */
    public static function allowedFor(bool $headOffice): array
    {
        return $headOffice ? self::ALL : [self::MONIEPOINT];
    }

    public static function normalise(?string $bank): ?string
    {
        if ($bank === null) {
            return null;
        }

        // Spacing and case are ignored so "zenithbank" and "Zenith Bank"
        // both land on the same bank.
        $needle = preg_replace('/[^a-z0-9]/', '', strtolower($bank));

        foreach (self::ALL as $known) {
            if (preg_replace('/[^a-z0-9]/', '', strtolower($known)) === $needle) {
                return $known;
            }
        }

        return null;
    }

    public static function isAllowed(?string $bank, bool $headOffice): bool
    {
        $normalised = self::normalise($bank);

        return $normalised !== null && in_array($normalised, self::allowedFor($headOffice), true);
    }
}
