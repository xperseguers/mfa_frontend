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

namespace Causal\MfaFrontend\Tests\Functional;

use Causal\MfaFrontend\Backend\Form\FormDataProvider\TotpEditRow;
use Causal\MfaFrontend\Domain\SecretFactory;
use Causal\MfaFrontend\Handler\TotpSetupHandler;
use Causal\MfaFrontend\Hook\DataHandler;
use Causal\MfaFrontend\Service\MfaAuthenticationService;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Upgrades\UpgradeWizardRegistry;
use TYPO3\CMS\Install\Service\UpgradeWizardsService;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Functional test cases checking the wiring of the extension within TYPO3.
 */
class ExtensionWiringTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = ['extbase', 'fluid', 'frontend', 'install'];

    protected array $testExtensionsToLoad = ['causal/mfa-frontend'];

    #[Test]
    public function publicServicesCanBeAutowired(): void
    {
        self::assertInstanceOf(TotpSetupHandler::class, $this->get(TotpSetupHandler::class));
        self::assertInstanceOf(DataHandler::class, $this->get(DataHandler::class));
    }

    #[Test]
    public function secretFactoryCanBeInstantiated(): void
    {
        self::assertInstanceOf(SecretFactory::class, new SecretFactory());
    }

    #[Test]
    public function authenticationServiceIsRegisteredForFrontend(): void
    {
        self::assertIsArray($GLOBALS['T3_SERVICES']['auth'][MfaAuthenticationService::class] ?? null);
    }

    #[Test]
    public function pluginsUpgradeWizardIsRegistered(): void
    {
        if (class_exists(UpgradeWizardRegistry::class)) {
            // TYPO3 v14+: the registry moved to EXT:core, UpgradeWizardsService is not public anymore
            $identifiers = array_keys($this->get(UpgradeWizardRegistry::class)->getUpgradeWizards());
        } else {
            $identifiers = array_column($this->get(UpgradeWizardsService::class)->getUpgradeWizardsList(), 'identifier');
        }

        self::assertContains('TxMfaFrontendPlugins', $identifiers);
    }

    #[Test]
    public function formDataProviderIsRegistered(): void
    {
        self::assertArrayHasKey(
            TotpEditRow::class,
            $GLOBALS['TYPO3_CONF_VARS']['SYS']['formEngine']['formDataGroup']['tcaDatabaseRecord']
        );
    }

    #[Test]
    public function dataHandlerHookIsRegistered(): void
    {
        self::assertContains(
            DataHandler::class,
            $GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['t3lib/class.t3lib_tcemain.php']['processDatamapClass']
        );
    }

    #[Test]
    public function frontendUserTableHasMfaField(): void
    {
        self::assertArrayHasKey('mfa_frontend', $GLOBALS['TCA']['fe_users']['columns']);
    }
}
