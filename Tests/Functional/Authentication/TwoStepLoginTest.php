<?php

declare(strict_types=1);

/*
 * This file is part of the TYPO3 CMS project.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 *
 * The TYPO3 project - inspiring people to share!
 */

namespace Causal\MfaFrontend\Tests\Functional\Authentication;

use Causal\MfaFrontend\Authentication\PendingLogin;
use Causal\MfaFrontend\Authentication\VerifiedLogins;
use Causal\MfaFrontend\Hook\PostUserLookUp;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;
use TYPO3\CMS\Core\Authentication\Mfa\Provider\Totp;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Crypto\PasswordHashing\PasswordHashFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Walks through the login the way a browser does (forms, cookies), within the real Frontend stack of TYPO3.
 */
class TwoStepLoginTest extends FunctionalTestCase
{
    private const SECRET = 'JBSWY3DPEHPK3PXP';
    private const PASSWORD = 'correct horse';
    private const COOKIE = 'fe_typo_user';

    protected array $coreExtensionsToLoad = ['extbase', 'fluid', 'frontend', 'felogin', 'install'];

    protected array $testExtensionsToLoad = ['causal/mfa-frontend'];

    protected array $configurationToUseInTestInstance = [
        'EXTENSIONS' => [
            'mfa_frontend' => [
                'loginMode' => 'twoStep',
                'maxFailedAttempts' => '5',
                'lockoutDuration' => '15',
            ],
        ],
        'FE' => [
            'loginRateLimit' => 0,
        ],
    ];

    /** @var array<string, string> */
    private array $cookies = [];

    protected function setUp(): void
    {
        parent::setUp();
        VerifiedLogins::reset();

        $connection = $this->getConnectionPool()->getConnectionForTable('pages');
        $connection->insert('pages', ['uid' => 1, 'pid' => 0, 'title' => 'Login', 'slug' => '/', 'doktype' => 1]);
        $connection->insert('pages', ['uid' => 2, 'pid' => 1, 'title' => 'Error', 'slug' => '/error', 'doktype' => 1]);
        $this->getConnectionPool()->getConnectionForTable('tt_content')->insert('tt_content', [
            'pid' => 1,
            'CType' => 'felogin_login',
            'pi_flexform' => '',
        ]);
        $this->setUpFrontendRootPage(1, [
            'constants' => [
                'EXT:mfa_frontend/Configuration/TypoScript/constants.typoscript',
            ],
            'setup' => [
                'EXT:mfa_frontend/Configuration/TypoScript/setup.typoscript',
                'EXT:mfa_frontend/Tests/Functional/Fixtures/login.typoscript',
            ],
        ]);

        $path = Environment::getConfigPath() . '/sites/main';
        GeneralUtility::mkdir_deep($path);
        file_put_contents($path . '/config.yaml', <<<YAML
            rootPageId: 1
            base: 'https://website.local/'
            languages:
              - { languageId: 0, title: English, locale: en_US.UTF-8, base: /, enabled: true }
            YAML);

        $this->createUser(1, 'john', true);
        $this->createUser(2, 'jane', false);
    }

    #[Test]
    public function userWithoutMfaLogsInWithoutSecondStep(): void
    {
        $page = $this->submitPassword('jane');

        self::assertSame(2, $this->getLoggedInUserId());
        self::assertStringNotContainsString('mfa-frontend-otp', $page);
    }

    #[Test]
    public function codeIsAskedOnceThePasswordIsVerified(): void
    {
        $page = $this->submitPassword('john');

        self::assertStringContainsString('name="mfa-frontend-otp"', $page);
        self::assertStringNotContainsString('name="pass"', $page);
        self::assertSame(0, $this->getLoggedInUserId());
        self::assertNoSessionOfUser($this->getSessions());
    }

    #[Test]
    public function wrongPasswordDoesNotTellThatACodeIsNeeded(): void
    {
        $pageWithMfa = $this->submitPassword('john', 'wrong');
        $this->cookies = [];
        $pageWithoutMfa = $this->submitPassword('jane', 'wrong');

        self::assertStringNotContainsString('mfa-frontend-otp', $pageWithMfa);
        self::assertSame($this->withoutTokens($pageWithoutMfa), $this->withoutTokens($pageWithMfa));
        self::assertSame(0, $this->getTotp()['attempts']);
    }

    #[Test]
    public function reloadOrNewTabStaysAnonymous(): void
    {
        $this->submitPassword('john');

        $page = $this->open('https://website.local/');

        self::assertStringContainsString('name="mfa-frontend-otp"', $page);
        self::assertStringContainsString('user:0', $page);
        self::assertStringContainsString('user:0', $this->open('https://website.local/error'));
    }

    #[Test]
    public function validCodeCompletesTheLogin(): void
    {
        $page = $this->submitPassword('john');
        $identifierBefore = $this->getSessions()[0]['ses_id'];
        $this->submitCode($page, $this->validCode());

        self::assertSame(1, $this->getLoggedInUserId());
        $sessions = $this->getSessions();
        self::assertCount(1, $sessions);
        self::assertNotSame($identifierBefore, $sessions[0]['ses_id']);
        $data = unserialize($sessions[0]['ses_data'], ['allowed_classes' => false]);
        self::assertArrayHasKey(PostUserLookUp::SESSION_KEY, $data);
        self::assertArrayNotHasKey(PendingLogin::SESSION_KEY, $data);
    }

    #[Test]
    public function invalidCodeIsCountedAndMayBeCorrected(): void
    {
        $page = $this->submitPassword('john');
        $page = $this->submitCode($page, $this->invalidCode());

        self::assertStringContainsString('role="alert"', $page);
        self::assertSame(0, $this->getLoggedInUserId());
        self::assertSame(1, $this->getTotp()['attempts']);

        $this->submitCode($page, $this->validCode());

        self::assertSame(1, $this->getLoggedInUserId());
        self::assertSame(0, $this->getTotp()['attempts']);
    }

    #[Test]
    public function codeIsAcceptedOnlyOnce(): void
    {
        $code = $this->validCode();
        $this->submitCode($this->submitPassword('john'), $code);
        self::assertSame(1, $this->getLoggedInUserId());

        $this->cookies = [];
        $page = $this->submitCode($this->submitPassword('john'), $code);

        self::assertStringContainsString('role="alert"', $page);
        self::assertSame(0, $this->getLoggedInUserId());
        self::assertSame(0, $this->getTotp()['attempts']);

        $this->submitCode($page, $this->validCode(1));

        self::assertSame(1, $this->getLoggedInUserId());
    }

    #[Test]
    public function tooManyInvalidCodesLockTheUserOut(): void
    {
        $page = $this->submitPassword('john');
        for ($i = 0; $i < 5; $i++) {
            $page = $this->submitCode($page, $this->invalidCode());
        }

        self::assertStringContainsString('name="pass"', $page, 'The user must start over');
        $page = $this->submitPassword('john');
        self::assertStringContainsString('name="pass"', $page, 'The user is locked out');
        self::assertSame(0, $this->getLoggedInUserId());
    }

    #[Test]
    public function verifiedPasswordExpires(): void
    {
        $page = $this->submitPassword('john');
        $this->updatePendingLogin(['expires' => (int)$GLOBALS['EXEC_TIME'] - 1]);
        $page = $this->submitCode($page, $this->validCode());

        self::assertStringContainsString('name="pass"', $page);
        self::assertSame(0, $this->getLoggedInUserId());
    }

    #[Test]
    public function codeAloneIsRefused(): void
    {
        $page = $this->open('https://website.local/');
        $this->submit($page, ['user' => '', 'pass' => '', 'mfa-frontend-otp' => $this->validCode()]);

        self::assertSame(0, $this->getLoggedInUserId());
    }

    #[Test]
    public function userDisabledInTheMeantimeIsRefused(): void
    {
        $page = $this->submitPassword('john');
        $this->getConnectionPool()->getConnectionForTable('fe_users')->update('fe_users', ['disable' => 1], ['uid' => 1]);
        $this->submitCode($page, $this->validCode());

        self::assertSame(0, $this->getLoggedInUserId());
    }

    #[Test]
    public function anotherUserMayStartOver(): void
    {
        $page = $this->submitPassword('john');
        $page = $this->submit($page, [], 1);

        self::assertStringContainsString('name="pass"', $page);
        self::assertStringNotContainsString('name="submit" value="Verify"', $page);

        $this->submit($page, ['user' => 'jane', 'pass' => self::PASSWORD]);
        self::assertSame(2, $this->getLoggedInUserId());
    }

    #[Test]
    public function existingAnonymousSessionGetsANewIdentifierAndKeepsItsData(): void
    {
        $this->submitPassword('john');
        $first = $this->getSessions()[0];
        $data = unserialize($first['ses_data'], ['allowed_classes' => false]);
        $this->getConnectionPool()->getConnectionForTable('fe_sessions')
            ->update('fe_sessions', ['ses_data' => serialize($data + ['cart' => 'lion'])], ['ses_id' => $first['ses_id']]);

        // The user posts the password once more (e.g., second tab still showing the login form)
        $page = $this->submit($this->loginFormOfAnotherTab(), ['user' => 'john', 'pass' => self::PASSWORD]);
        $sessions = $this->getSessions();
        self::assertCount(1, $sessions);
        self::assertNotSame($first['ses_id'], $sessions[0]['ses_id']);

        $this->submitCode($page, $this->validCode());
        self::assertSame(1, $this->getLoggedInUserId());
        self::assertSame('lion', unserialize($this->getSessions()[0]['ses_data'], ['allowed_classes' => false])['cart']);
    }

    #[Test]
    public function choiceToStayConnectedIsKept(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['FE']['permalogin'] = 0;

        $page = $this->submitPassword('john', self::PASSWORD, ['permalogin' => '1']);
        self::assertStringContainsString('name="permalogin" value="1"', $page);
        $page = $this->submitCode($page, $this->invalidCode());
        $this->submitCode($page, $this->validCode());

        self::assertSame(1, (int)$this->getSessions()[0]['ses_permanent']);
    }

    #[Test]
    public function secondStepIsNotConsideredAsALoginError(): void
    {
        $page = $this->submitPassword('john', self::PASSWORD, ['test-redirect' => '1']);

        self::assertStringContainsString('name="mfa-frontend-otp"', $page);
    }

    /**
     * @param array<string, string> $fields
     */
    private function submitPassword(string $username, string $password = self::PASSWORD, array $fields = []): string
    {
        return $this->submit(
            $this->open('https://website.local/'),
            ['user' => $username, 'pass' => $password] + $fields
        );
    }

    private function submitCode(string $page, string $code): string
    {
        return $this->submit($page, ['mfa-frontend-otp' => $code]);
    }

    private function loginFormOfAnotherTab(): string
    {
        $cookies = $this->cookies;
        unset($this->cookies[self::COOKIE]);
        $page = $this->open('https://website.local/');
        $this->cookies += $cookies;

        return $page;
    }

    private function open(string $uri): string
    {
        return $this->send(new InternalRequest($uri));
    }

    /**
     * Submits a form of the page: its hidden fields, completed with the given ones.
     *
     * @param array<string, string> $fields
     */
    private function submit(string $page, array $fields, int $formIndex = 0): string
    {
        $document = new \DOMDocument();
        @$document->loadHTML($page);
        $form = $document->getElementsByTagName('form')->item($formIndex);
        self::assertInstanceOf(\DOMElement::class, $form, 'No form found in: ' . $page);

        $body = [];
        foreach ($form->getElementsByTagName('input') as $input) {
            if ($input->getAttribute('type') === 'hidden' && !$input->hasAttribute('disabled')) {
                parse_str(urlencode($input->getAttribute('name')) . '=' . urlencode($input->getAttribute('value')), $field);
                $body = array_replace_recursive($body, $field);
            }
        }

        return $this->send(
            (new InternalRequest('https://website.local' . $form->getAttribute('action')))
                ->withMethod('POST')
                ->withParsedBody($fields + $body)
        );
    }

    private function send(InternalRequest $request): string
    {
        $response = $this->executeFrontendSubRequest($request->withCookieParams($this->cookies));
        $this->storeCookies($response);
        self::assertSame(200, $response->getStatusCode(), 'Location: ' . $response->getHeaderLine('Location'));

        return (string)$response->getBody();
    }

    private function storeCookies(ResponseInterface $response): void
    {
        foreach ($response->getHeader('Set-Cookie') as $header) {
            [$name, $value] = explode('=', explode(';', $header)[0], 2);
            if ($value === '' || $value === 'deleted') {
                unset($this->cookies[$name]);
            } else {
                $this->cookies[$name] = urldecode($value);
            }
        }
    }

    private function getLoggedInUserId(): int
    {
        self::assertSame(1, preg_match('/user:(\d*)/', $this->open('https://website.local/error'), $matches));

        return (int)$matches[1];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function getSessions(): array
    {
        return $this->getConnectionPool()->getConnectionForTable('fe_sessions')
            ->select(['*'], 'fe_sessions')
            ->fetchAllAssociative();
    }

    /**
     * @param list<array<string, mixed>> $sessions
     */
    private static function assertNoSessionOfUser(array $sessions): void
    {
        self::assertSame([], array_filter($sessions, static fn(array $session): bool => (int)$session['ses_userid'] !== 0));
    }

    /**
     * @param array<string, mixed> $values
     */
    private function updatePendingLogin(array $values): void
    {
        $session = $this->getSessions()[0];
        $data = unserialize($session['ses_data'], ['allowed_classes' => false]);
        $data[PendingLogin::SESSION_KEY] = $values + $data[PendingLogin::SESSION_KEY];
        $this->getConnectionPool()->getConnectionForTable('fe_sessions')
            ->update('fe_sessions', ['ses_data' => serialize($data)], ['ses_id' => $session['ses_id']]);
    }

    private function withoutTokens(string $page): string
    {
        return (string)preg_replace('/name="__(RequestToken|trustedProperties)" value="[^"]*"/', '', $page);
    }

    private function createUser(int $uid, string $username, bool $withMfa): void
    {
        $this->getConnectionPool()->getConnectionForTable('fe_users')->insert('fe_users', [
            'uid' => $uid,
            'pid' => 1,
            'username' => $username,
            'password' => (new PasswordHashFactory())->getDefaultHashInstance('FE')->getHashedPassword(self::PASSWORD),
            'usergroup' => '1',
            'mfa_frontend' => $withMfa
                ? json_encode(['totp' => ['active' => true, 'secret' => self::SECRET, 'attempts' => 0]])
                : null,
        ]);
        if ($uid === 1) {
            $this->getConnectionPool()->getConnectionForTable('fe_groups')
                ->insert('fe_groups', ['uid' => 1, 'pid' => 1, 'title' => 'Members']);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function getTotp(): array
    {
        $mfa = $this->getConnectionPool()->getConnectionForTable('fe_users')
            ->select(['mfa_frontend'], 'fe_users', ['uid' => 1])
            ->fetchOne();

        return json_decode((string)$mfa, true)['totp'];
    }

    private function validCode(int $offset = 0): string
    {
        return (new Totp(self::SECRET, 'sha1'))->generateTotp((int)floor($GLOBALS['EXEC_TIME'] / 30) + $offset);
    }

    private function invalidCode(): string
    {
        $totp = new Totp(self::SECRET, 'sha1');
        $counter = (int)floor($GLOBALS['EXEC_TIME'] / 30);
        $validCodes = array_map($totp->generateTotp(...), range($counter - 3, $counter + 3));

        return array_values(array_diff(['000000', '111111', '222222', '333333', '444444', '555555', '666666', '777777'], $validCodes))[0];
    }
}
