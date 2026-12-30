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

use TYPO3\CMS\Core\Authentication\AbstractUserAuthentication;

/**
 * A login whose password has been verified but whose one-time password is still missing.
 *
 * It is stored within the *anonymous* session of the visitor: as long as the one-time password
 * is not verified, TYPO3 does not know any authenticated user.
 */
final class PendingLogin
{
    public const SESSION_KEY = 'mfa_frontend.pending';

    /**
     * How long the user may take to provide the one-time password (in seconds).
     */
    public const LIFETIME = 300;

    private function __construct(
        public readonly string $table,
        public readonly int $userId,
        public readonly int $expires,
        public readonly ?bool $permanent
    ) {}

    /**
     * @param bool|null $permanent Whether the user asked to stay connected, null if the login form does not tell
     */
    public static function start(AbstractUserAuthentication $authentication, int $userId, ?bool $permanent): void
    {
        if (!$authentication->getSession()->isNew()) {
            // The visitor already has a session: do not attach the verified password
            // to an identifier which might be known by somebody else
            $authentication->enforceNewSessionId();
        }
        $authentication->setSessionData(self::SESSION_KEY, [
            'table' => $authentication->user_table,
            'uid' => $userId,
            'expires' => (int)$GLOBALS['EXEC_TIME'] + self::LIFETIME,
            'permanent' => $permanent,
        ]);
    }

    public static function find(AbstractUserAuthentication $authentication): ?self
    {
        $data = $authentication->getSessionData(self::SESSION_KEY);
        if (!is_array($data)
            || ($data['table'] ?? '') !== $authentication->user_table
            || (int)($data['uid'] ?? 0) <= 0
            || (int)($data['expires'] ?? 0) < (int)$GLOBALS['EXEC_TIME']
        ) {
            return null;
        }

        return new self($data['table'], (int)$data['uid'], (int)$data['expires'], $data['permanent'] ?? null);
    }

    public static function clear(AbstractUserAuthentication $authentication): void
    {
        if ($authentication->getSessionData(self::SESSION_KEY) !== null) {
            $authentication->setSessionData(self::SESSION_KEY, null);
        }
    }
}
