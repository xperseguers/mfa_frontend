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

namespace Causal\MfaFrontend\Tests\Unit\Authentication;

use Causal\MfaFrontend\Authentication\LoginMode;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

class LoginModeTest extends UnitTestCase
{
    /**
     * @return array<string, array{string, LoginMode}>
     */
    public static function configuredValues(): array
    {
        return [
            'two steps' => ['twoStep', LoginMode::TwoStep],
            'single form' => ['singleForm', LoginMode::SingleForm],
            'empty' => ['', LoginMode::SingleForm],
            'misspelled' => ['twostep', LoginMode::SingleForm],
        ];
    }

    #[Test]
    #[DataProvider('configuredValues')]
    public function onlyTheExactValueEnablesTheTwoStepLogin(string $value, LoginMode $expected): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['mfa_frontend']['loginMode'] = $value;

        self::assertSame($expected, LoginMode::current());
    }
}
