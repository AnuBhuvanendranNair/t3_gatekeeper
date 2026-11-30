<?php

defined('TYPO3') or die();

use AnuBit\Gatekeeper\Form\FormDataProvider\EnforceHiddenFields;
use AnuBit\Gatekeeper\Form\FormDataProvider\KeepCurrentContentType;
use AnuBit\Gatekeeper\Form\FormDataProvider\RestrictContentTypesToColumn;
use AnuBit\Gatekeeper\Hooks\EnforceColumnRestrictions;
use TYPO3\CMS\Backend\Form\FormDataProvider\DatabaseEffectivePid;
use TYPO3\CMS\Backend\Form\FormDataProvider\PageTsConfig;
use TYPO3\CMS\Backend\Form\FormDataProvider\PageTsConfigMerged;
use TYPO3\CMS\Backend\Form\FormDataProvider\TcaSelectItems;

// Policy content types (page and column): CType select in FormEngine
// Existing records keep their current content type, even if a policy denies it (runs before core removeItems)
$GLOBALS['TYPO3_CONF_VARS']['SYS']['formEngine']['formDataGroup']['tcaDatabaseRecord'][KeepCurrentContentType::class] = [
    'depends' => [PageTsConfig::class, DatabaseEffectivePid::class],
    'before' => [TcaSelectItems::class],
];
$GLOBALS['TYPO3_CONF_VARS']['SYS']['formEngine']['formDataGroup']['tcaDatabaseRecord'][RestrictContentTypesToColumn::class] = [
    'depends' => [TcaSelectItems::class],
];

// Policy fields: hidden in FormEngine even if later TSconfig (user TSconfig, type-specific TCEFORM) re-enables them
$GLOBALS['TYPO3_CONF_VARS']['SYS']['formEngine']['formDataGroup']['tcaDatabaseRecord'][EnforceHiddenFields::class] = [
    'depends' => [PageTsConfigMerged::class],
];

// Policy content types (page and column): create, change, move, copy via DataHandler
$GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['t3lib/class.t3lib_tcemain.php']['processDatamapClass']['t3_gatekeeper'] = EnforceColumnRestrictions::class;
$GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['t3lib/class.t3lib_tcemain.php']['processCmdmapClass']['t3_gatekeeper'] = EnforceColumnRestrictions::class;
