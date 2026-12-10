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

use Causal\MfaFrontend\Domain\SecretFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class SecretFactoryTest extends TestCase
{
    public static function invalidLengthProvider(): array
    {
        return [
            'zero' => [0],
            'not divisible by 8' => [10],
        ];
    }

    #[Test]
    #[DataProvider('invalidLengthProvider')]
    public function constructorRejectsInvalidLength(int $length): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionCode(1697746216);

        new SecretFactory($length);
    }

    #[Test]
    public function generatedSecretKeyHasRequestedLengthAndUsesBase32Alphabet(): void
    {
        $key = (new SecretFactory(16))->generateSecretKey();

        self::assertMatchesRegularExpression('/^[A-Z2-7]{16}$/', $key);
    }

    #[Test]
    public function createUsesGivenSecretKey(): void
    {
        $secret = (new SecretFactory())->create('Issuer', 'john', 'ABCDEFGH');

        self::assertSame('ABCDEFGH', $secret->getSecretKey());
        self::assertSame('Issuer:john', $secret->getLabel());
    }

    #[Test]
    public function createGeneratesSecretKeyWhenNoneIsGiven(): void
    {
        $secret = (new SecretFactory())->create('Issuer', 'john');

        self::assertSame(32, strlen($secret->getSecretKey()));
    }
}
