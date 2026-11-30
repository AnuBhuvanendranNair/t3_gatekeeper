<?php

use AnuBit\Gatekeeper\Controller\PolicyModuleController;

return [
    'web_gatekeeper' => [
        'parent' => 'web',
        'position' => ['after' => 'web_info'],
        'access' => 'admin',
        'path' => '/module/web/gatekeeper',
        'iconIdentifier' => 'gatekeeper-module',
        'navigationComponent' => '@typo3/backend/tree/page-tree-element',
        'labels' => 'LLL:EXT:t3_gatekeeper/Resources/Private/Language/locallang_mod.xlf',
        'moduleData' => [
            'view' => 'site',
        ],
        'routes' => [
            '_default' => [
                'target' => PolicyModuleController::class . '::indexAction',
            ],
            'save' => [
                'path' => '/save',
                'methods' => ['POST'],
                'target' => PolicyModuleController::class . '::saveAction',
            ],
        ],
    ],
];
