<?php

$EM_CONF['t3_gatekeeper'] = [
    'title' => 'Gatekeeper',
    'description' => 'Visual policy layer for the TYPO3 backend editing experience (content types, fields, layout columns)',
    'category' => 'be',
    'author' => 'Anu Bhuvanendran Nair',
    'state' => 'stable',
    'version' => '1.0.0',
    'constraints' => [
        'depends' => [
            'typo3' => '13.4.0-14.3.99',
            'php' => '8.2.0-8.5.99',
        ],
        'conflicts' => [],
        'suggests' => [],
    ],
];
