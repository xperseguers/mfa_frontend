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

use Causal\MfaFrontend\Authentication\LoginMode;
use Causal\MfaFrontend\Authentication\PendingLogin;
use Causal\MfaFrontend\Authentication\VerifiedLogins;
use Causal\MfaFrontend\Traits\MfaFieldTrait;
use Causal\MfaFrontend\Traits\VerifyOtpTrait;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Authentication\AuthenticationService;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Utility\GeneralUtility;

class MfaAuthenticationService extends AuthenticationService
{
    use MfaFieldTrait;
    use VerifyOtpTrait;

    public const FAIL_AND_STOP = 0;
    public const FAIL_AND_PROCEED = 100;
    public const AUTH_SUCCEED_AND_PROCEED = 70;
    public const AUTH_SUCCEED_AND_STOP = 200;

    /**
     * Returns the user whose password has been verified, if the one-time password is being submitted.
     *
     * @return array<string, mixed>|false
     */
    public function getUser()
    {
        $pendingLogin = PendingLogin::find($this->pObj);
        if ($pendingLogin === null) {
            // Not responsible, check other services
            return false;
        }

        if (LoginMode::current() !== LoginMode::TwoStep || !$this->isSubmittedWithoutCredentials()) {
            // The user starts over
            PendingLogin::clear($this->pObj);
            return false;
        }

        // The default restrictions exclude users which have been disabled in the meantime
        $queryBuilder = GeneralUtility::makeInstance(ConnectionPool::class)
            ->getQueryBuilderForTable($pendingLogin->table);
        $user = $queryBuilder
            ->select('*')
            ->from($pendingLogin->table)
            ->where($queryBuilder->expr()->eq(
                'uid',
                $queryBuilder->createNamedParameter($pendingLogin->userId, Connection::PARAM_INT)
            ))
            ->executeQuery()
            ->fetchAssociative();

        if ($user === false || !($this->getMfa($user)['totp']['active'] ?? false)) {
            PendingLogin::clear($this->pObj);
            return false;
        }

        return $user;
    }

    /**
     * Authenticates a user.
     */
    public function authUser(array $user): int
    {
        $mfa = $this->getMfa($user);

        if (!($mfa['totp']['active'] ?? false)) {
            // Not responsible, check other services
            return static::FAIL_AND_PROCEED;
        }

        if (LoginMode::current() === LoginMode::TwoStep) {
            return $this->authUserInTwoSteps($user, $mfa);
        }

        /** @var ServerRequestInterface $request */
        $request = $this->authInfo['request'];
        $otp = $request->getParsedBody()['mfa-frontend-otp'] ?? $request->getQueryParams()['mfa-frontend-otp'] ?? '';

        if ($this->isLockedOut($mfa['totp'])) {
            // Too many failed attempts: do not even look at the code (and do not extend the lockout)
            return static::FAIL_AND_STOP;
        }

        $timeStep = $this->getTimeStep($mfa, $otp);
        if ($timeStep !== null) {
            if ($this->isAlreadyUsed($mfa, $timeStep)) {
                return static::FAIL_AND_STOP;
            }
            // A mistyped password must not use up the one-time password
            if ($this->isPasswordAccepted($user)) {
                $this->registerSuccess($user, $mfa, $timeStep);
            }
            // The password still needs to be verified by the other services
            return static::AUTH_SUCCEED_AND_PROCEED;
        }

        // Only count the attempt if the password is correct, otherwise anybody
        // could lock out a user just by knowing the username
        if ($this->isPasswordAccepted($user)) {
            $this->registerFailure($user, $mfa);
        }

        return static::FAIL_AND_STOP;
    }

    /**
     * @param array<string, mixed> $user
     * @param array<string, mixed> $mfa
     */
    protected function authUserInTwoSteps(array $user, array $mfa): int
    {
        /** @var ServerRequestInterface $request */
        $request = $this->authInfo['request'];
        $parsedBody = $request->getParsedBody();
        $otp = is_array($parsedBody) ? ($parsedBody['mfa-frontend-otp'] ?? '') : '';

        if ($this->isSubmittedWithoutCredentials()) {
            // Step 2: getUser() returned the user whose password has been verified
            if (PendingLogin::find($this->pObj)?->userId !== (int)$user['uid']) {
                return static::FAIL_AND_STOP;
            }
        } elseif (!$this->isPasswordAccepted($user)) {
            // Step 1: do not tell that a one-time password is needed
            return static::FAIL_AND_STOP;
        }

        if ($this->isLockedOut($mfa['totp'])) {
            PendingLogin::clear($this->pObj);
            return static::FAIL_AND_STOP;
        }

        if ($otp === '') {
            if (!$this->isSubmittedWithoutCredentials()) {
                PendingLogin::start($this->pObj, (int)$user['uid'], $this->getPermanentLogin($request));
            }
            return static::FAIL_AND_STOP;
        }

        $timeStep = $this->getTimeStep($mfa, $otp);
        if ($timeStep !== null) {
            if ($this->isAlreadyUsed($mfa, $timeStep)) {
                // Not counted as a failed attempt, this is typically a form submitted twice
                return static::FAIL_AND_STOP;
            }
            PendingLogin::clear($this->pObj);
            $this->registerSuccess($user, $mfa, $timeStep);
            // The password has been verified as well: do not ask the other services
            return static::AUTH_SUCCEED_AND_STOP;
        }

        $mfa = $this->registerFailure($user, $mfa);
        if ($this->isLockedOut($mfa['totp'])) {
            PendingLogin::clear($this->pObj);
        }

        return static::FAIL_AND_STOP;
    }

    /**
     * Asks the other authentication services to verify the password, the same way as TYPO3 does.
     *
     * This service cannot simply have a lower priority: TYPO3 does not
     * ask any other service once the password has been accepted.
     *
     * @param array<string, mixed> $user
     * @see \TYPO3\CMS\Core\Authentication\AbstractUserAuthentication::checkAuthentication()
     */
    protected function isPasswordAccepted(array $user): bool
    {
        $isAccepted = false;
        $serviceKeys = [self::class];
        while (is_object($service = GeneralUtility::makeInstanceService('auth', $this->mode, $serviceKeys))) {
            /** @var AuthenticationService $service */
            $serviceKeys[] = $service->getServiceKey();
            $service->initAuth($this->mode, $this->login, $this->authInfo, $this->pObj);
            $result = (int)$service->authUser($user);
            if ($result <= 0) {
                return false;
            }
            if ($result >= 200) {
                return true;
            }
            if ($result < 100) {
                $isAccepted = true;
            }
        }

        return $isAccepted;
    }

    protected function isSubmittedWithoutCredentials(): bool
    {
        return ($this->login['uname'] ?? '') === '' && ($this->login['uident'] ?? '') === '';
    }

    /**
     * Returns the choice made with checkbox "stay connected", null if it was not part of the login form.
     */
    protected function getPermanentLogin(ServerRequestInterface $request): ?bool
    {
        $parsedBody = $request->getParsedBody();
        $value = is_array($parsedBody) ? ($parsedBody['permalogin'] ?? null) : null;

        return $value === null ? null : (bool)$value;
    }

    /**
     * @param array<string, mixed> $user
     * @return array<string, mixed>
     */
    protected function getMfa(array $user): array
    {
        $mfa = json_decode($user[static::getMfaField($this->db_user['table'])] ?? '', true);

        return is_array($mfa) ? $mfa : [];
    }

    /**
     * @param array<string, mixed> $mfa
     */
    protected function getTimeStep(array $mfa, mixed $otp): ?int
    {
        return $this->getTimeStepOfOneTimePassword(
            $mfa['totp']['secret'] ?? '',
            is_string($otp) ? str_replace(' ', '', $otp) : ''
        );
    }

    /**
     * A one-time password is accepted only once, and none older than the last accepted one (RFC 6238).
     *
     * @param array<string, mixed> $mfa
     */
    protected function isAlreadyUsed(array $mfa, int $timeStep): bool
    {
        return $timeStep <= (int)($mfa['totp']['lastTimeStep'] ?? 0);
    }

    /**
     * @param array<string, mixed> $user
     * @param array<string, mixed> $mfa
     */
    protected function registerSuccess(array $user, array $mfa, int $timeStep): void
    {
        $mfa['totp']['lastTimeStep'] = $timeStep;
        $mfa['totp']['lastUsed'] = $GLOBALS['EXEC_TIME'];
        $mfa['totp']['attempts'] = 0;
        $this->storeMfa($user, $mfa);

        VerifiedLogins::add($this->db_user['table'], (int)$user['uid'], (int)$GLOBALS['EXEC_TIME']);
    }

    /**
     * @param array<string, mixed> $user
     * @param array<string, mixed> $mfa
     * @return array<string, mixed> The updated MFA configuration
     */
    protected function registerFailure(array $user, array $mfa): array
    {
        $mfa['totp']['attempts'] = (int)($mfa['totp']['attempts'] ?? 0) + 1;

        return $this->storeMfa($user, $mfa);
    }

    /**
     * @param array<string, mixed> $user
     * @param array<string, mixed> $mfa
     * @return array<string, mixed> The updated MFA configuration
     */
    protected function storeMfa(array $user, array $mfa): array
    {
        $mfa['totp']['updated'] = $GLOBALS['EXEC_TIME'];
        GeneralUtility::makeInstance(ConnectionPool::class)
            ->getConnectionForTable($this->db_user['table'])
            ->update(
                $this->db_user['table'],
                [
                    static::getMfaField($this->db_user['table']) => json_encode($mfa),
                ],
                [
                    'uid' => $user['uid'],
                ]
            );

        return $mfa;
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
