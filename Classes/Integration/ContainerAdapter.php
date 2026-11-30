<?php

declare(strict_types=1);

namespace AnuBit\Gatekeeper\Integration;

use TYPO3\CMS\Backend\Utility\BackendUtility;

/**
 * Adapter for b13/container: every container element is offered as an own "layout" with its columns,
 * identifier "container__<CType>". Column rules of a container apply to its child elements
 * (tt_content.tx_container_parent), independent of the page's backend layout.
 *
 * Reads the container registration from TCA (tt_content.containerConfiguration, written by
 * B13\Container\Tca\Registry), so there is no code dependency; without b13/container nothing changes.
 */
final class ContainerAdapter
{
    public const PREFIX = 'container__';

    public function isAvailable(): bool
    {
        return $this->getConfigurations() !== [];
    }

    /**
     * Container layouts in the format of BackendLayoutDiscovery::getBackendLayouts().
     *
     * @return list<array{identifier: string, title: string, columns: array<int, string>, colCount: int, cells: list<array{colPos: int|null, name: string, colspan: int, rowspan: int}>}>
     */
    public function getLayouts(): array
    {
        $layouts = [];
        foreach ($this->getConfigurations() as $cType => $configuration) {
            $columns = [];
            $cells = [];
            $colCount = 1;
            foreach ((array)($configuration['grid'] ?? []) as $row) {
                $rowWidth = 0;
                foreach ((array)$row as $column) {
                    if (!isset($column['colPos'])) {
                        continue;
                    }
                    $colPos = (int)$column['colPos'];
                    $colspan = max(1, (int)($column['colspan'] ?? 1));
                    $columns[$colPos] = (string)($column['name'] ?? $colPos);
                    $cells[] = ['colPos' => $colPos, 'name' => (string)($column['name'] ?? ''), 'colspan' => $colspan, 'rowspan' => max(1, (int)($column['rowspan'] ?? 1))];
                    $rowWidth += $colspan;
                }
                $colCount = max($colCount, $rowWidth);
            }
            if ($columns === []) {
                continue;
            }
            $layouts[] = [
                'identifier' => self::PREFIX . $cType,
                'title' => (string)($configuration['label'] ?? $cType),
                'columns' => $columns,
                'colCount' => $colCount,
                'cells' => $cells,
            ];
        }
        return $layouts;
    }

    public function isContainerLayout(string $identifier): bool
    {
        return str_starts_with($identifier, self::PREFIX);
    }

    /**
     * Layout identifier for the container a content element is placed in, or null.
     */
    public function getLayoutForParent(int $containerUid): ?string
    {
        if ($containerUid <= 0 || !$this->isAvailable()) {
            return null;
        }
        $cType = (string)(BackendUtility::getRecord('tt_content', $containerUid, 'CType')['CType'] ?? '');
        return isset($this->getConfigurations()[$cType]) ? self::PREFIX . $cType : null;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function getConfigurations(): array
    {
        return array_filter(
            (array)($GLOBALS['TCA']['tt_content']['containerConfiguration'] ?? []),
            static fn(mixed $configuration, mixed $cType): bool => is_string($cType) && is_array($configuration),
            ARRAY_FILTER_USE_BOTH
        );
    }
}
