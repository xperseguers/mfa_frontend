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

namespace Causal\MfaFrontend\Service;

use Causal\MfaFrontend\Authentication\VerifiedLogins;
use Causal\MfaFrontend\Traits\MfaFieldTrait;
use Causal\MfaFrontend\Traits\VerifyOtpTrait;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Authentication\AuthenticationService;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Utility\GeneralUtility;

class MfaAuthenticationService extends AuthenticationService
{
    use MfaFieldTrait;
    use VerifyOtpTrait;

    public const FAIL_AND_STOP = 0;
    public const FAIL_AND_PROCEED = 100;
    public const AUTH_SUCCEED_AND_PROCEED = 70;

    public function authUser(array $user): int
    {
        $mfaField = static::getMfaField($this->db_user['table']);
        $mfa = json_decode($user[$mfaField] ?? '', true) ?? [];

        if (!($mfa['totp']['active'] ?? false)) {
            // Not responsible, check other services
            return static::FAIL_AND_PROCEED;
        }

        $secret = $mfa['totp']['secret'] ?? '';
        /** @var ServerRequestInterface $request */
        $request = $this->authInfo['request'];
        $otp = $request->getParsedBody()['mfa-frontend-otp'] ?? $request->getQueryParams()['mfa-frontend-otp'] ?? '';

        if ($this->isLockedOut($mfa['totp'])) {
            // Too many failed attempts: do not even look at the code (and do not extend the lockout)
            return static::FAIL_AND_STOP;
        }

        if ($this->verifyOneTimePassword($secret, is_string($otp) ? $otp : '')) {
            // Store last usage of TOTP
            $mfa['totp']['lastUsed'] = $GLOBALS['EXEC_TIME'];
            // Reset failed attempts
            $mfa['totp']['attempts'] = 0;

            VerifiedLogins::add($this->db_user['table'], (int)$user['uid'], (int)$GLOBALS['EXEC_TIME']);

            $code = static::AUTH_SUCCEED_AND_PROCEED;
        } else {
            // Increase failed attempts
            $mfa['totp']['attempts'] = (int)($mfa['totp']['attempts'] ?? 0) + 1;

            $code = static::FAIL_AND_STOP;
        }

        // Store updated MFA configuration
        $mfa['totp']['updated'] = $GLOBALS['EXEC_TIME'];
        GeneralUtility::makeInstance(ConnectionPool::class)
            ->getConnectionForTable($this->db_user['table'])
            ->update(
                $this->db_user['table'],
                [
                    $mfaField => json_encode($mfa),
                ],
                [
                    'uid' => $user['uid'],
                ]
            );

        return $code;
    }

    /**
     * Returns true if the user failed too many times in a row and the lockout is still running.
     *
     * @param array<string, mixed> $totp
     */
    protected function isLockedOut(array $totp): bool
    {
        $maxFailedAttempts = $this->getConfiguredInt('maxFailedAttempts', 5);
        if ($maxFailedAttempts <= 0 || (int)($totp['attempts'] ?? 0) < $maxFailedAttempts) {
            return false;
        }

        $lockoutDuration = $this->getConfiguredInt('lockoutDuration', 15) * 60;

        return (int)$GLOBALS['EXEC_TIME'] < (int)($totp['updated'] ?? 0) + $lockoutDuration;
    }

    protected function getConfiguredInt(string $key, int $default): int
    {
        try {
            $value = GeneralUtility::makeInstance(ExtensionConfiguration::class)->get('mfa_frontend', $key);
        } catch (\Exception) {
            return $default;
        }

        return is_numeric($value) ? (int)$value : $default;
    }
}
