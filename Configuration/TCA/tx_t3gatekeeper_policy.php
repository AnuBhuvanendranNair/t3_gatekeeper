<?php

$ll = 'LLL:EXT:t3_gatekeeper/Resources/Private/Language/locallang_db.xlf:';

return [
    'ctrl' => [
        'title' => $ll . 'tx_t3gatekeeper_policy',
        'label' => 'title',
        'adminOnly' => true,
        'delete' => 'deleted',
        'tstamp' => 'tstamp',
        'crdate' => 'crdate',
        'enablecolumns' => [
            'disabled' => 'hidden',
        ],
        'typeicon_classes' => ['default' => 'mimetypes-x-content-text'],
        'security' => ['ignorePageTypeRestriction' => true],
    ],
    'columns' => [
        'title' => [
            'label' => $ll . 'tx_t3gatekeeper_policy.title',
            'config' => [
                'type' => 'input',
                'size' => 40,
                'max' => 255,
                'required' => true,
            ],
        ],
        'scope' => [
            'label' => $ll . 'tx_t3gatekeeper_policy.scope',
            'config' => [
                'type' => 'select',
                'renderType' => 'selectSingle',
                'items' => [
                    ['label' => $ll . 'tx_t3gatekeeper_policy.scope.tree', 'value' => 'tree'],
                    ['label' => $ll . 'tx_t3gatekeeper_policy.scope.page', 'value' => 'page'],
                ],
                'default' => 'tree',
            ],
        ],
        'configuration' => [
            'label' => $ll . 'tx_t3gatekeeper_policy.configuration',
            'description' => $ll . 'tx_t3gatekeeper_policy.configuration.description',
            // Plain text with JSON encoded by the extension: works on every database, independent of JSON column support.
            // Policies are edited in the Gatekeeper module.
            'config' => [
                'type' => 'text',
                'rows' => 15,
                'readOnly' => true,
            ],
        ],
    ],
    'types' => [
        '0' => ['showitem' => 'title, scope, configuration, --div--;LLL:EXT:core/Resources/Private/Language/Form/locallang_tabs.xlf:access, hidden'],
    ],
];
