<?php

/***************************************************************
 * Extension Manager/Repository config file for ext "mfa_frontend".
 ***************************************************************/

$EM_CONF[$_EXTKEY] = [
    'title' => 'MFA Frontend',
    'description' => 'Enable MFA (Multi-Factor Authentication) for Frontend accounts.',
    'category' => 'services',
    'version' => '2.1.0-dev',
    'state' => 'stable',
    'createDirs' => '',
    'author' => 'Xavier Perseguers',
    'author_email' => 'xavier@causal.ch',
    'author_company' => 'Causal Sàrl',
    'constraints' => [
        'depends' => [
            'php' => '8.1.0-8.5.99',
            'typo3' => '12.4.0-14.3.99'
        ],
        'conflicts' => [],
        'suggests' => [],
    ],
];
