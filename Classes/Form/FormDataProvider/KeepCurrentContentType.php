<?php

declare(strict_types=1);

namespace AnuBit\Gatekeeper\Form\FormDataProvider;

use AnuBit\Gatekeeper\Policy\ColumnRestriction;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use TYPO3\CMS\Backend\Form\FormDataProviderInterface;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Keeps the current content type of an existing tt_content record selectable when a policy denies it.
 *
 * The generated PageTSconfig denies content types via TCEFORM.tt_content.CType.removeItems. Core TcaSelectItems
 * treats removed items as intentionally unavailable: the current value is neither kept nor shown as invalid,
 * so the select falls back to the first item and saving would silently change the content type.
 * Runs before TcaSelectItems and takes the record's own content type out of removeItems, but only when an
 * Gatekeeper policy denies it. Other restrictions (keepItems, group access lists) stay in effect.
 * RestrictContentTypesToColumn still removes all other denied content types afterwards.
 */
#[Autoconfigure(public: true)]
final class KeepCurrentContentType implements FormDataProviderInterface
{
    public function __construct(
        private readonly ColumnRestriction $columnRestriction,
    ) {}

    public function addData(array $result): array
    {
        if (($result['tableName'] ?? '') !== 'tt_content' || ($result['command'] ?? '') !== 'edit') {
            return $result;
        }
        $removeItems = $result['pageTsConfig']['TCEFORM.']['tt_content.']['CType.']['removeItems'] ?? null;
        if (!is_string($removeItems) || $removeItems === '') {
            return $result;
        }
        $currentCType = $result['databaseRow']['CType'] ?? '';
        $currentCType = (string)(is_array($currentCType) ? reset($currentCType) : $currentCType);
        $removeList = GeneralUtility::trimExplode(',', $removeItems, true);
        if (!in_array($currentCType, $removeList, true)
            || !$this->columnRestriction->isDeniedOnPage((int)($result['effectivePid'] ?? 0), $currentCType)
        ) {
            return $result;
        }
        $result['pageTsConfig']['TCEFORM.']['tt_content.']['CType.']['removeItems'] = implode(
            ',',
            array_diff($removeList, [$currentCType])
        );
        return $result;
    }
}
