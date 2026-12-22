<?php

declare(strict_types=1);

/*
 * This file is part of the TYPO3 CMS project.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 3
 * of the License, or any later version.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 *
 * The TYPO3 project - inspiring people to share!
 */

namespace Causal\MfaFrontend\Authentication;

/**
 * Request-scoped registry of the users having just passed the TOTP check at login.
 *
 * The authentication service runs before the user session exists, so the proof is
 * remembered here until the session may be written to (see PostUserLookUp).
 *
 * @internal
 */
final class VerifiedLogins
{
    /** @var array<string, int> */
    private static array $timestamps = [];

    public static function add(string $table, int $uid, int $timestamp): void
    {
        self::$timestamps[$table . ':' . $uid] = $timestamp;
    }

    /**
     * Returns the time of the verification and forgets it, or null if the user did not just log in with MFA.
     */
    public static function consume(string $table, int $uid): ?int
    {
        $key = $table . ':' . $uid;
        $timestamp = self::$timestamps[$key] ?? null;
        unset(self::$timestamps[$key]);

        return $timestamp;
    }

    public static function reset(): void
    {
        self::$timestamps = [];
    }
}
