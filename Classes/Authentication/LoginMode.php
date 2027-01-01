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

use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Tells whether the one-time password is part of the login form or asked in a second step.
 */
enum LoginMode: string
{
    case SingleForm = 'singleForm';
    case TwoStep = 'twoStep';

    public static function current(): self
    {
        try {
            $value = GeneralUtility::makeInstance(ExtensionConfiguration::class)->get('mfa_frontend', 'loginMode');
        } catch (\Exception) {
            $value = null;
        }

        return is_string($value) ? self::tryFrom($value) ?? self::SingleForm : self::SingleForm;
    }
}
