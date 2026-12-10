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

use Causal\MfaFrontend\Domain\Immutable\TotpSecret;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class TotpSecretTest extends TestCase
{
    #[Test]
    public function uriContainsLabelSecretAndIssuer(): void
    {
        $secret = new TotpSecret('My Site', 'john@example.com', 'JBSWY3DPEHPK3PXP');

        self::assertSame(
            'otpauth://totp/My%20Site%3Ajohn%40example.com?secret=JBSWY3DPEHPK3PXP&issuer=My%20Site',
            $secret->getUri()
        );
    }

    #[Test]
    public function colonInIssuerIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new TotpSecret('My:Site', 'john', 'JBSWY3DPEHPK3PXP');
    }

    #[Test]
    public function colonInAccountNameIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new TotpSecret('Site', 'jo:hn', 'JBSWY3DPEHPK3PXP');
    }
}
