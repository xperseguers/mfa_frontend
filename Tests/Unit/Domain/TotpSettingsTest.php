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

namespace Causal\MfaFrontend\Tests\Unit\Domain;

use Causal\MfaFrontend\Domain\Model\TotpSettings;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class TotpSettingsTest extends TestCase
{
    #[Test]
    public function frontendUsersStoreMfaInDedicatedField(): void
    {
        $record = ['mfa_frontend' => json_encode(['totp' => ['active' => true, 'secret' => 'ABC']])];

        $settings = TotpSettings::createFromRecord($record, 'fe_users');

        self::assertTrue($settings->isEnabled());
        self::assertSame('ABC', $settings->getSecret());
    }

    #[Test]
    public function otherTablesUseCoreMfaField(): void
    {
        $record = ['mfa' => json_encode(['totp' => ['active' => true, 'secret' => 'XYZ']])];

        $settings = TotpSettings::createFromRecord($record, 'be_users');

        self::assertTrue($settings->isEnabled());
        self::assertSame('XYZ', $settings->getSecret());
    }

    #[Test]
    public function missingOrInvalidRecordDataYieldsDisabledSettings(): void
    {
        $settings = TotpSettings::createFromRecord(['mfa_frontend' => 'not-json'], 'fe_users');

        self::assertFalse($settings->isEnabled());
        self::assertSame('', $settings->getSecret());
    }

    #[Test]
    public function virtualDataIsMappedToSettings(): void
    {
        $settings = TotpSettings::createFromVirtualData([
            'tx_mfafrontend_enable' => '1',
            'tx_mfafrontend_secret' => 'SECRET',
        ]);

        self::assertTrue($settings->isEnabled());
        self::assertSame('SECRET', $settings->getSecret());
    }
}
