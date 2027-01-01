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

namespace Causal\MfaFrontend\Hook;

use Causal\MfaFrontend\Authentication\VerifiedLogins;
use TYPO3\CMS\Frontend\Authentication\FrontendUserAuthentication;

/**
 * Records in the session of a frontend user when (s)he passed the MFA check at login so that
 * other extensions (e.g., EXT:mfa_protect) may rely on a proof tied to the very session, not
 * to the user record.
 */
class PostUserLookUp
{
    /**
     * Session key read by EXT:mfa_protect to know when the session was authenticated with MFA.
     */
    public const SESSION_KEY = 'mfa_frontend.authenticated_at';

    /**
     * @param array{pObj?: mixed} $params
     */
    public function markSessionAsAuthenticated(array $params): void
    {
        $user = $params['pObj'] ?? null;
        if (!$user instanceof FrontendUserAuthentication || !is_array($user->user)) {
            return;
        }

        $timestamp = VerifiedLogins::consume($user->user_table, (int)($user->user[$user->userid_column] ?? 0));
        if ($timestamp === null) {
            return;
        }

        $user->setSessionData(self::SESSION_KEY, $timestamp);
        $user->storeSessionData();

        // TYPO3 keeps the identifier of an anonymous session which already existed before the login
        $user->enforceNewSessionId();
    }
}
