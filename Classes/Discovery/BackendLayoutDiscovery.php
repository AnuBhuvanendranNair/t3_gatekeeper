<?php

declare(strict_types=1);

namespace AnuBit\Gatekeeper\Discovery;

use AnuBit\Gatekeeper\Integration\ContainerAdapter;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Backend\View\BackendLayout\BackendLayout;
use TYPO3\CMS\Backend\View\BackendLayout\DataProviderCollection;
use TYPO3\CMS\Backend\View\BackendLayout\DataProviderContext;
use TYPO3\CMS\Backend\View\BackendLayout\DefaultDataProvider;
use TYPO3\CMS\Backend\View\BackendLayoutView;
use TYPO3\CMS\Core\Page\PageLayoutResolver;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Lists the backend layouts available for a page (database records and PageTSconfig)
 * with their columns, using the same data providers as the page properties form.
 */
final class BackendLayoutDiscovery
{
    /** @var array<int, string|false> */
    private array $selectedLayouts = [];

    public function __construct(
        private readonly BackendLayoutView $backendLayoutView,
        private readonly ContainerAdapter $containerAdapter,
        private readonly DataProviderCollection $dataProviderCollection,
        private readonly PageLayoutResolver $pageLayoutResolver,
    ) {}

    /**
     * Combined identifier of the backend layout used by a page (own selection or inherited "next level"),
     * "0" for core's default layout, false for "none" or an invalid rootline.
     * Same result as BackendLayoutView::getSelectedCombinedIdentifier(), which is protected since TYPO3 v14.
     */
    public function getSelectedLayoutIdentifier(int $pageUid): string|false
    {
        if (array_key_exists($pageUid, $this->selectedLayouts)) {
            return $this->selectedLayouts[$pageUid];
        }
        // Rootline starts with the current page and ends with page "0"
        $rootLine = BackendUtility::BEgetRootLine($pageUid, '', true);
        if ($rootLine === []) {
            return $this->selectedLayouts[$pageUid] = false;
        }
        $page = reset($rootLine);
        array_pop($rootLine);
        return $this->selectedLayouts[$pageUid] = $this->normalizeSelectedLayout(
            $this->pageLayoutResolver->getLayoutIdentifierForPage($page, $rootLine)
        );
    }

    /**
     * Backend layout a page gets that does not exist yet (created in the same DataHandler run): its own
     * "backend_layout" value or the "next level" layout of its rootline, resolved like core does.
     *
     * @param list<array<string, mixed>> $newPages Records of the new page(s), the page itself first, then its new parents
     * @param int $parentUid First existing page in the rootline of the new page(s)
     */
    public function getLayoutIdentifierForNewPage(array $newPages, int $parentUid): string|false
    {
        $rootLine = $parentUid > 0 ? BackendUtility::BEgetRootLine($parentUid, '', true) : [];
        array_pop($rootLine);
        $rootLine = array_merge($newPages, array_values($rootLine));
        if ($rootLine === []) {
            return false;
        }
        return $this->normalizeSelectedLayout($this->pageLayoutResolver->getLayoutIdentifierForPage($rootLine[0], $rootLine));
    }

    private function normalizeSelectedLayout(string $selected): string|false
    {
        return match ($selected) {
            'none' => false,
            'default' => '0',
            default => $selected,
        };
    }

    /**
     * @return list<array{identifier: string, title: string, columns: array<int, string>, colCount: int, cells: list<array{colPos: ?int, name: string, colspan: int, rowspan: int, allowedContentTypes?: list<string>, disallowedContentTypes?: list<string>}>}>
     *         Identifiers are combined identifiers as stored in pages.backend_layout, column names are unresolved labels.
     *         Cells are the grid cells in row order like in the page module; cells without colPos are placeholders.
     */
    public function getBackendLayouts(int $pageUid): array
    {
        $dataProviderCollection = $this->dataProviderCollection;
        if (method_exists(DataProviderCollection::class, 'add')) { // @phpstan-ignore function.alreadyNarrowedType (always true on v13)
            // TYPO3 v13: providers are registered at runtime by BackendLayoutView. Own collection with the same
            // providers, to not depend on shared service state. TYPO3 v14 injects them via DI ("page_layout.data_provider").
            $dataProviderCollection = GeneralUtility::makeInstance(DataProviderCollection::class);
            $dataProviderCollection->add('default', DefaultDataProvider::class); // @phpstan-ignore method.notFound (v13 only)
            foreach ((array)($GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['BackendLayoutDataProvider'] ?? []) as $identifier => $className) {
                $dataProviderCollection->add((string)$identifier, $className); // @phpstan-ignore method.notFound (v13 only)
            }
        }
        $context = new DataProviderContext(
            pageId: $pageUid,
            tableName: 'pages',
            fieldName: 'backend_layout',
            data: BackendUtility::getRecord('pages', $pageUid) ?? [],
            pageTsConfig: BackendUtility::getPagesTSconfig($pageUid),
        );

        $backendLayouts = [];
        foreach ($dataProviderCollection->getBackendLayoutCollections($context) as $collection) {
            $prefix = $collection->getIdentifier() === 'default' ? '' : $collection->getIdentifier() . '__';
            foreach ($collection->getAll() as $backendLayout) {
                $backendLayouts[$prefix . $backendLayout->getIdentifier()] = $backendLayout;
            }
        }
        // Core's implicit layout for pages without a selection ("0"): DefaultDataProvider returns it by identifier
        // but does not list it in its collection
        if (!isset($backendLayouts['default'])) {
            $defaultLayout = $dataProviderCollection->getBackendLayout('default', $pageUid);
            if ($defaultLayout !== null) {
                $backendLayouts = ['default' => $defaultLayout] + $backendLayouts;
            }
        }

        $layouts = [];
        foreach ($backendLayouts as $identifier => $backendLayout) {
            $structure = $this->backendLayoutView->parseStructure($backendLayout);
            $columns = [];
            foreach ($structure['usedColumns'] ?? [] as $colPos => $name) {
                $columns[(int)$colPos] = (string)$name;
            }
            $cells = [];
            $rows = $structure['__config']['backend_layout.']['rows.'] ?? [];
            ksort($rows);
            foreach ($rows as $row) {
                $rowColumns = $row['columns.'] ?? [];
                ksort($rowColumns);
                foreach ($rowColumns as $column) {
                    $colPos = isset($column['colPos']) && $column['colPos'] !== '' ? (int)$column['colPos'] : null;
                    $cells[] = [
                        'colPos' => $colPos,
                        'name' => (string)($column['name'] ?? ''),
                        'colspan' => max(1, (int)($column['colspan'] ?? 1)),
                        'rowspan' => max(1, (int)($column['rowspan'] ?? 1)),
                    ] + $this->getColumnContentTypeRestriction($backendLayout, $colPos, $pageUid);
                }
            }
            $layouts[] = [
                'identifier' => (string)$identifier,
                'title' => $backendLayout->getTitle(),
                'columns' => $columns,
                'colCount' => max(1, (int)($structure['colCount'] ?? 1)),
                'cells' => $cells,
            ];
        }
        // b13/container: every container element as an own layout (identifier "container__<CType>")
        return array_merge($layouts, $this->containerAdapter->getLayouts());
    }

    /**
     * TYPO3 v14: content types the backend layout column itself restricts ("allowedContentTypes" /
     * "disallowedContentTypes", content_defender syntax "allowed.CType" / "disallowed.CType" included).
     * Core enforces these in the new content element wizard, FormEngine and DataHandler. Uses the core
     * resolution (incl. ManipulateBackendLayoutColPosConfigurationForPageEvent). Empty on TYPO3 v13 (no core support).
     *
     * @return array{allowedContentTypes: list<string>, disallowedContentTypes: list<string>}
     */
    private function getColumnContentTypeRestriction(BackendLayout $backendLayout, ?int $colPos, int $pageUid): array
    {
        $restriction = ['allowedContentTypes' => [], 'disallowedContentTypes' => []];
        if ($colPos === null || !method_exists($this->backendLayoutView, 'getColPosConfigurationForPage')) { // @phpstan-ignore function.alreadyNarrowedType (v13: no core support)
            return $restriction;
        }
        $configuration = $this->backendLayoutView->getColPosConfigurationForPage($backendLayout, $colPos, $pageUid);
        foreach (array_keys($restriction) as $key) {
            $restriction[$key] = GeneralUtility::trimExplode(',', (string)($configuration[$key] ?? ''), true);
        }
        return $restriction;
    }
}
