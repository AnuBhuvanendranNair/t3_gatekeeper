<?php

declare(strict_types=1);

namespace AnuBit\Gatekeeper\Form\FormDataProvider;

use AnuBit\Gatekeeper\Policy\ColumnRestriction;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use TYPO3\CMS\Backend\Form\FormDataProviderInterface;

/**
 * Removes content types denied by policies (for the page and the record's column) from the CType select of tt_content.
 * The current value of an existing record is kept, so existing content stays editable. A new record with a
 * denied default content type gets the first allowed one.
 */
#[Autoconfigure(public: true)]
final class RestrictContentTypesToColumn implements FormDataProviderInterface
{
    public function __construct(
        private readonly ColumnRestriction $columnRestriction,
    ) {}

    public function addData(array $result): array
    {
        if (($result['tableName'] ?? '') !== 'tt_content' || !isset($result['processedTca']['columns']['CType']['config']['items'])) {
            return $result;
        }
        // Select values are arrays after TcaSelectItems
        $colPos = $result['databaseRow']['colPos'] ?? 0;
        $colPos = (int)(is_array($colPos) ? reset($colPos) : $colPos);
        // b13/container child element: colPos is a column of the parent container
        $containerUid = $result['databaseRow']['tx_container_parent'] ?? 0;
        $containerUid = (int)(is_array($containerUid) ? reset($containerUid) : $containerUid);
        $currentCType = $result['databaseRow']['CType'] ?? '';
        $currentCType = (string)(is_array($currentCType) ? reset($currentCType) : $currentCType);

        $isNew = ($result['command'] ?? '') === 'new';
        $denied = array_diff(
            $this->columnRestriction->getDeniedContentTypes((int)($result['effectivePid'] ?? 0), $colPos, $containerUid),
            $isNew ? [] : [$currentCType]
        );
        if ($denied === []) {
            return $result;
        }
        $result['processedTca']['columns']['CType']['config']['items'] = array_values(array_filter(
            $result['processedTca']['columns']['CType']['config']['items'],
            static fn(array $item): bool => !in_array((string)($item['value'] ?? ''), $denied, true)
        ));
        if ($isNew && in_array($currentCType, $denied, true)) {
            foreach ($result['processedTca']['columns']['CType']['config']['items'] as $item) {
                $value = (string)($item['value'] ?? '');
                if ($value !== '' && $value !== '--div--') {
                    $result['databaseRow']['CType'] = [$value];
                    break;
                }
            }
        }
        return $result;
    }
}
