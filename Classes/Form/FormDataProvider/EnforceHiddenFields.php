<?php

declare(strict_types=1);

namespace AnuBit\Gatekeeper\Form\FormDataProvider;

use AnuBit\Gatekeeper\Discovery\TcaDiscovery;
use AnuBit\Gatekeeper\Policy\ColumnRestriction;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use TYPO3\CMS\Backend\Form\FormDataProviderInterface;

/**
 * Hides fields denied by a policy in FormEngine, independent of the generated PageTSconfig.
 *
 * The generated TCEFORM.<table>.<field>.disabled can be overridden later in the load order (user TSconfig
 * "page." overrides, type-specific TCEFORM settings). Runs after PageTsConfigMerged and sets "disabled"
 * again for every field the effective policy of the page denies, so SingleFieldContainer skips it.
 * Protected fields are never hidden. DataHandler is not touched: imports and translations write these fields.
 */
#[Autoconfigure(public: true)]
final class EnforceHiddenFields implements FormDataProviderInterface
{
    public function __construct(
        private readonly ColumnRestriction $columnRestriction,
    ) {}

    public function addData(array $result): array
    {
        $table = (string)($result['tableName'] ?? '');
        if (!isset(TcaDiscovery::PROTECTED_FIELDS[$table])) {
            return $result;
        }
        // Core effectivePid: the edited page itself for "pages" (default language), the parent page for new records
        $fields = $this->columnRestriction->getDeniedFields((int)($result['effectivePid'] ?? 0))[$table] ?? [];
        foreach (array_diff($fields, TcaDiscovery::PROTECTED_FIELDS[$table]) as $field) {
            if (!is_array($result['pageTsConfig']['TCEFORM.'][$table . '.'][$field . '.'] ?? null)) {
                $result['pageTsConfig']['TCEFORM.'][$table . '.'][$field . '.'] = [];
            }
            $result['pageTsConfig']['TCEFORM.'][$table . '.'][$field . '.']['disabled'] = '1';
        }
        return $result;
    }
}
