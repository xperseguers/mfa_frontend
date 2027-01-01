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

namespace Causal\MfaFrontend\Tests\Functional\Authentication;

use Causal\MfaFrontend\Authentication\VerifiedLogins;
use Causal\MfaFrontend\Hook\PostUserLookUp;
use Causal\MfaFrontend\Service\MfaAuthenticationService;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Authentication\Mfa\Provider\Totp;
use TYPO3\CMS\Core\Crypto\PasswordHashing\PasswordHashFactory;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Session\UserSessionManager;
use TYPO3\CMS\Frontend\Authentication\FrontendUserAuthentication;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Functional test cases checking the TOTP verification at login: brute-force lockout
 * and the proof written to the session once the user logged in.
 */
class MfaLoginTest extends FunctionalTestCase
{
    private const SECRET = 'JBSWY3DPEHPK3PXP';
    private const PASSWORD = 'correct horse';

    protected array $coreExtensionsToLoad = ['extbase', 'fluid', 'frontend', 'install'];

    protected array $testExtensionsToLoad = ['causal/mfa-frontend'];

    protected function setUp(): void
    {
        parent::setUp();
        VerifiedLogins::reset();
    }

    #[Test]
    public function validCodeSucceedsAndResetsAttempts(): void
    {
        $uid = $this->createUser(['attempts' => 3]);

        $result = $this->authenticate($uid, $this->validCode());

        self::assertSame(MfaAuthenticationService::AUTH_SUCCEED_AND_PROCEED, $result);
        self::assertSame(0, $this->getMfa($uid)['totp']['attempts']);
        self::assertNotNull(VerifiedLogins::consume('fe_users', $uid));
    }

    #[Test]
    public function codeIsAcceptedOnlyOnce(): void
    {
        $uid = $this->createUser();
        $code = $this->validCode();

        self::assertSame(MfaAuthenticationService::AUTH_SUCCEED_AND_PROCEED, $this->authenticate($uid, $code));
        self::assertSame(MfaAuthenticationService::FAIL_AND_STOP, $this->authenticate($uid, $code));
        self::assertSame(0, $this->getMfa($uid)['totp']['attempts']);
    }

    #[Test]
    public function olderCodeIsRefusedOnceANewerOneHasBeenUsed(): void
    {
        $uid = $this->createUser();

        self::assertSame(MfaAuthenticationService::AUTH_SUCCEED_AND_PROCEED, $this->authenticate($uid, $this->validCode()));
        self::assertSame(MfaAuthenticationService::FAIL_AND_STOP, $this->authenticate($uid, $this->validCode(-1)));
    }

    #[Test]
    public function wrongPasswordDoesNotUseUpTheCode(): void
    {
        $uid = $this->createUser();
        $code = $this->validCode();

        // The password service refuses the login afterwards
        $this->authenticate($uid, $code, 'wrong');
        self::assertNull(VerifiedLogins::consume('fe_users', $uid));

        self::assertSame(MfaAuthenticationService::AUTH_SUCCEED_AND_PROCEED, $this->authenticate($uid, $code));
        self::assertNotNull(VerifiedLogins::consume('fe_users', $uid));
    }

    #[Test]
    public function invalidCodeIncreasesAttempts(): void
    {
        $uid = $this->createUser();

        self::assertSame(MfaAuthenticationService::FAIL_AND_STOP, $this->authenticate($uid, '000000'));
        self::assertSame(MfaAuthenticationService::FAIL_AND_STOP, $this->authenticate($uid, '000000'));

        self::assertSame(2, $this->getMfa($uid)['totp']['attempts']);
        self::assertNull(VerifiedLogins::consume('fe_users', $uid));
    }

    #[Test]
    public function invalidCodeIsNotCountedIfThePasswordIsWrong(): void
    {
        $uid = $this->createUser();

        self::assertSame(MfaAuthenticationService::FAIL_AND_STOP, $this->authenticate($uid, '000000', 'wrong'));

        self::assertSame(0, $this->getMfa($uid)['totp']['attempts']);
    }

    #[Test]
    public function missingCounterIsHandledAsZero(): void
    {
        $uid = $this->createUser(withoutAttempts: true);

        self::assertSame(MfaAuthenticationService::FAIL_AND_STOP, $this->authenticate($uid, ''));
        self::assertSame(1, $this->getMfa($uid)['totp']['attempts']);
    }

    #[Test]
    public function validCodeIsRejectedWhileLockedOut(): void
    {
        $uid = $this->createUser(['attempts' => 5, 'updated' => time() - 60]);

        self::assertSame(MfaAuthenticationService::FAIL_AND_STOP, $this->authenticate($uid, $this->validCode()));
        self::assertNull(VerifiedLogins::consume('fe_users', $uid));
    }

    #[Test]
    public function lockoutDoesNotExtendWhileLocked(): void
    {
        $updated = time() - 60;
        $uid = $this->createUser(['attempts' => 5, 'updated' => $updated]);

        $this->authenticate($uid, '000000');

        $mfa = $this->getMfa($uid);
        self::assertSame(5, $mfa['totp']['attempts']);
        self::assertSame($updated, $mfa['totp']['updated']);
    }

    #[Test]
    public function validCodeIsAcceptedOnceLockoutExpired(): void
    {
        $uid = $this->createUser(['attempts' => 5, 'updated' => time() - 16 * 60]);

        self::assertSame(MfaAuthenticationService::AUTH_SUCCEED_AND_PROCEED, $this->authenticate($uid, $this->validCode()));
    }

    #[Test]
    public function hookStoresProofInSessionAfterMfaLogin(): void
    {
        $uid = $this->createUser();
        VerifiedLogins::add('fe_users', $uid, 1700000000);

        $user = $this->createLoggedInUser($uid);
        (new PostUserLookUp())->markSessionAsAuthenticated(['pObj' => $user]);

        self::assertSame(1700000000, $user->getSessionData(PostUserLookUp::SESSION_KEY));
        self::assertNull(VerifiedLogins::consume('fe_users', $uid), 'The proof must be consumed');
    }

    #[Test]
    public function hookDoesNotStoreProofWithoutMfaLogin(): void
    {
        $uid = $this->createUser();

        $user = $this->createLoggedInUser($uid);
        (new PostUserLookUp())->markSessionAsAuthenticated(['pObj' => $user]);

        self::assertEmpty($user->getSessionData(PostUserLookUp::SESSION_KEY));
    }

    #[Test]
    public function hookIgnoresAnonymousUser(): void
    {
        VerifiedLogins::add('fe_users', 0, 1700000000);

        $user = new FrontendUserAuthentication();
        (new PostUserLookUp())->markSessionAsAuthenticated(['pObj' => $user]);

        self::assertEmpty($user->getSessionData(PostUserLookUp::SESSION_KEY));
    }

    private function createLoggedInUser(int $uid): FrontendUserAuthentication
    {
        $user = new FrontendUserAuthentication();
        $sessionManager = UserSessionManager::create('FE');
        $this->setProperty($user, 'userSessionManager', $sessionManager);
        $this->setProperty($user, 'userSession', $sessionManager->elevateToFixatedUserSession($sessionManager->createAnonymousSession(), $uid));
        $user->user = ['uid' => $uid];

        return $user;
    }

    private function setProperty(object $object, string $property, mixed $value): void
    {
        (new \ReflectionProperty($object, $property))->setValue($object, $value);
    }

    private function authenticate(int $uid, string $otp, string $password = self::PASSWORD): int
    {
        $record = $this->get(ConnectionPool::class)
            ->getConnectionForTable('fe_users')
            ->select(['*'], 'fe_users', ['uid' => $uid])
            ->fetchAssociative();

        $service = new MfaAuthenticationService();
        $service->initAuth(
            'authUserFE',
            ['status' => 'login', 'uname' => 'john', 'uident' => $password, 'uident_text' => $password],
            [
                'db_user' => ['table' => 'fe_users'],
                'REMOTE_ADDR' => '127.0.0.1',
                'request' => (new ServerRequest('https://example.com/', 'POST'))->withParsedBody(['mfa-frontend-otp' => $otp]),
            ],
            new FrontendUserAuthentication()
        );

        return $service->authUser($record);
    }

    /**
     * @param array<string, mixed> $totp
     */
    private function createUser(array $totp = [], bool $withoutAttempts = false): int
    {
        $totp += ['active' => true, 'secret' => self::SECRET, 'attempts' => 0];
        if ($withoutAttempts) {
            unset($totp['attempts']);
        }
        $connection = $this->get(ConnectionPool::class)->getConnectionForTable('fe_users');
        $connection->insert('fe_users', [
            'pid' => 1,
            'username' => 'john',
            'password' => (new PasswordHashFactory())->getDefaultHashInstance('FE')->getHashedPassword(self::PASSWORD),
            'mfa_frontend' => json_encode(['totp' => $totp]),
        ]);

        return (int)$connection->lastInsertId();
    }

    /**
     * @return array<string, mixed>
     */
    private function getMfa(int $uid): array
    {
        $json = $this->get(ConnectionPool::class)
            ->getConnectionForTable('fe_users')
            ->select(['mfa_frontend'], 'fe_users', ['uid' => $uid])
            ->fetchOne();

        return json_decode((string)$json, true);
    }

    private function validCode(int $offset = 0): string
    {
        return (new Totp(self::SECRET, 'sha1'))->generateTotp((int)floor(time() / 30) + $offset);
    }
}
