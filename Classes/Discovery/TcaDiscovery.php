<?php

declare(strict_types=1);

namespace AnuBit\Gatekeeper\Discovery;

use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Discovers manageable content types and fields from TCA, so custom content elements
 * and fields of site packages show up without configuration.
 */
final class TcaDiscovery
{
    /**
     * Supported tables and the fields that must never be hidden.
     */
    /** Tables whose fields Gatekeeper manages */
    public const TABLES = ['pages', 'tt_content'];

    public const PROTECTED_FIELDS = [
        'pages' => ['doktype', 'title', 'sys_language_uid', 'l10n_parent'],
        'tt_content' => ['CType', 'colPos', 'sys_language_uid', 'l18n_parent'],
    ];

    /**
     * Record type whose form layout (tabs, palettes) is used to group the fields.
     */
    private const FORM_TYPES = [
        'pages' => '1',
        'tt_content' => 'text',
    ];

    private const IDENTIFIER_PATTERN = '/^[A-Za-z0-9_-]+$/';

    /**
     * @return list<array{label: string, items: list<array{value: string, label: string}>}> Labels are unresolved LLL references
     */
    public function getContentTypeGroups(): array
    {
        $config = $GLOBALS['TCA']['tt_content']['columns']['CType']['config'] ?? [];
        $groupLabels = $config['itemGroups'] ?? [];
        $groups = [];
        foreach ($config['items'] ?? [] as $item) {
            $value = (string)($item['value'] ?? '');
            if ($value === '--div--' || !preg_match(self::IDENTIFIER_PATTERN, $value)) {
                continue;
            }
            $group = (string)($item['group'] ?? 'default');
            $groups[$group]['label'] ??= (string)($groupLabels[$group] ?? $group);
            $groups[$group]['items'][] = ['value' => $value, 'label' => (string)($item['label'] ?? $value)];
        }
        return array_values($groups);
    }

    /**
     * @return list<string>
     */
    public function getContentTypes(): array
    {
        $values = [];
        foreach ($this->getContentTypeGroups() as $group) {
            array_push($values, ...array_column($group['items'], 'value'));
        }
        return $values;
    }

    /**
     * @return list<string>
     */
    public function getTables(): array
    {
        return array_keys(self::PROTECTED_FIELDS);
    }

    /**
     * Fields an editor can see in the form; system, versioning, translation and protected fields are filtered out.
     *
     * @return array<string, string> field => unresolved label
     */
    public function getFields(string $table): array
    {
        if (!isset(self::PROTECTED_FIELDS[$table])) {
            return [];
        }
        $ctrl = $GLOBALS['TCA'][$table]['ctrl'] ?? [];
        $systemFields = array_filter([
            $ctrl['tstamp'] ?? null,
            $ctrl['crdate'] ?? null,
            $ctrl['delete'] ?? null,
            $ctrl['sortby'] ?? null,
            $ctrl['origUid'] ?? null,
            $ctrl['languageField'] ?? null,
            $ctrl['transOrigPointerField'] ?? null,
            $ctrl['transOrigDiffSourceField'] ?? null,
            $ctrl['translationSource'] ?? null,
            $ctrl['type'] ?? null,
        ]);
        $fields = [];
        foreach ($GLOBALS['TCA'][$table]['columns'] ?? [] as $field => $column) {
            $field = (string)$field;
            if (in_array($field, $systemFields, true)
                || in_array($field, self::PROTECTED_FIELDS[$table], true)
                || preg_match('/^(t3ver_|l10n_|l18n_)/', $field)
                || !preg_match(self::IDENTIFIER_PATTERN, $field)
                || ($column['config']['type'] ?? '') === 'passthrough'
            ) {
                continue;
            }
            $fields[$field] = (string)($column['label'] ?? $field);
        }
        return $fields;
    }

    /**
     * Manageable and protected fields grouped like the editing form (tabs > palettes), based on FORM_TYPES.
     * Fields not part of that form end up in a last tab with an empty label.
     *
     * @return list<array{label: string, palettes: list<array{label: string, fields: list<array{name: string, label: string, protected: bool}>}>}>
     *         Labels are unresolved LLL references
     */
    public function getFieldGroups(string $table): array
    {
        $fields = $this->getFields($table);
        $protected = array_flip(self::PROTECTED_FIELDS[$table] ?? []);
        $columns = $GLOBALS['TCA'][$table]['columns'] ?? [];
        $palettes = $GLOBALS['TCA'][$table]['palettes'] ?? [];
        $showitem = (string)($GLOBALS['TCA'][$table]['types'][self::FORM_TYPES[$table] ?? '']['showitem'] ?? '');

        /** @var array<int, array{label: string, palettes: list<array{label: string, fields: list<array{name: string, label: string, protected: bool}>}>}> $tabs */
        $tabs = [];
        $seen = [];
        $tab = -1;
        $addField = function (string $field, int $tab, int $palette) use (&$tabs, &$seen, $fields, $protected, $columns): void {
            if (isset($seen[$field]) || (!isset($fields[$field]) && !isset($protected[$field]))) {
                return;
            }
            $seen[$field] = true;
            $tabs[$tab]['palettes'][$palette]['fields'][] = [
                'name' => $field,
                'label' => $fields[$field] ?? (string)($columns[$field]['label'] ?? $field),
                'protected' => isset($protected[$field]),
            ];
        };
        foreach (GeneralUtility::trimExplode(',', $showitem, true) as $item) {
            $parts = GeneralUtility::trimExplode(';', $item);
            if ($parts[0] === '--div--' || $tab === -1) {
                $tabs[++$tab] = ['label' => $parts[0] === '--div--' ? ($parts[1] ?? '') : '', 'palettes' => [['label' => '', 'fields' => []]]];
                if ($parts[0] === '--div--') {
                    continue;
                }
            }
            if ($parts[0] === '--palette--') {
                $paletteName = $parts[2] ?? '';
                $tabs[$tab]['palettes'][] = ['label' => ($parts[1] ?? '') ?: (string)($palettes[$paletteName]['label'] ?? ''), 'fields' => []];
                $palette = count($tabs[$tab]['palettes']) - 1;
                foreach (GeneralUtility::trimExplode(',', (string)($palettes[$paletteName]['showitem'] ?? ''), true) as $paletteItem) {
                    $addField(GeneralUtility::trimExplode(';', $paletteItem)[0], $tab, $palette);
                }
                // Following plain fields of this tab start a new unnamed group
                $tabs[$tab]['palettes'][] = ['label' => '', 'fields' => []];
                continue;
            }
            $addField($parts[0], $tab, count($tabs[$tab]['palettes']) - 1);
        }
        $tabs[++$tab] = ['label' => '', 'palettes' => [['label' => '', 'fields' => []]]];
        foreach (array_keys($fields) as $field) {
            $addField($field, $tab, 0);
        }

        // Drop empty palettes and tabs
        $result = [];
        foreach ($tabs as $tabData) {
            $palettes = [];
            foreach ($tabData['palettes'] as $paletteData) {
                if ($paletteData['fields'] !== []) {
                    $palettes[] = $paletteData;
                }
            }
            if ($palettes !== []) {
                $result[] = ['label' => $tabData['label'], 'palettes' => $palettes];
            }
        }
        return $result;
    }
}
