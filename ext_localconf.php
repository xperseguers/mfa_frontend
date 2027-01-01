<?php
defined('TYPO3') || die();

(static function (string $_EXTKEY) {
    // Service configuration
    \TYPO3\CMS\Core\Utility\ExtensionManagementUtility::addService(
        $_EXTKEY,
        'auth',
        \Causal\MfaFrontend\Service\MfaAuthenticationService::class,
        [
            'title' => 'Google Authenticator',
            'description' => 'Enable Google 2FA for frontend login',
            'subtype' => 'getUserFE,authUserFE',
            'available' => true,
            'priority' => 80,
            'quality' => 80,
            'os' => '',
            'exec' => '',
            'className' => \Causal\MfaFrontend\Service\MfaAuthenticationService::class,
        ]
    );

    \TYPO3\CMS\Extbase\Utility\ExtensionUtility::configurePlugin(
        $_EXTKEY,
        'Setup',
        [
            \Causal\MfaFrontend\Controller\SetupController::class => 'index,update',
        ],
        [
            \Causal\MfaFrontend\Controller\SetupController::class => 'index,update',
        ],
        \TYPO3\CMS\Extbase\Utility\ExtensionUtility::PLUGIN_TYPE_CONTENT_ELEMENT
    );

    // Extend the record with virtual fields when editing
    $GLOBALS['TYPO3_CONF_VARS']['SYS']['formEngine']['formDataGroup']['tcaDatabaseRecord'][\Causal\MfaFrontend\Backend\Form\FormDataProvider\TotpEditRow::class] = [
        'after' => [
            \TYPO3\CMS\Backend\Form\FormDataProvider\DatabaseEditRow::class,
        ],
    ];

    // Register hooks into \TYPO3\CMS\Core\DataHandling\DataHandler
    $GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['t3lib/class.t3lib_tcemain.php']['processDatamapClass'][]
        = \Causal\MfaFrontend\Hook\DataHandler::class;

    // Tell the session the user logged in with MFA (proof read by EXT:mfa_protect)
    $GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['t3lib/class.t3lib_userauth.php']['postUserLookUp'][]
        = \Causal\MfaFrontend\Hook\PostUserLookUp::class . '->markSessionAsAuthenticated';

    $GLOBALS['TYPO3_CONF_VARS']['SYS']['formEngine']['nodeRegistry'][1717417070] = [
        'nodeName' => 'MfaFrontendEnable',
        'priority' => 40,
        'class' => \Causal\MfaFrontend\Backend\Form\Element\CheckboxElement::class,
    ];

    $GLOBALS['TYPO3_CONF_VARS']['SYS']['formEngine']['nodeRegistry'][1697740814] = [
        'nodeName' => 'MfaFrontendTotp',
        'priority' => 40,
        'class' => \Causal\MfaFrontend\Backend\Form\Element\TotpElement::class,
    ];

    $GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['ext/install']['update']['TxMfaFrontendPlugins']
        = \Causal\MfaFrontend\Updates\PluginsUpdater::class;
})('mfa_frontend');
