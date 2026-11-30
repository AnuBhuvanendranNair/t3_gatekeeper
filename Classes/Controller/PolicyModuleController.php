<?php

declare(strict_types=1);

namespace AnuBit\Gatekeeper\Controller;

use AnuBit\Gatekeeper\Configuration\PageTsConfigGenerator;
use AnuBit\Gatekeeper\Discovery\BackendLayoutDiscovery;
use AnuBit\Gatekeeper\Discovery\GroupAccessDiscovery;
use AnuBit\Gatekeeper\Discovery\RestrictionSourceDiscovery;
use AnuBit\Gatekeeper\Discovery\TcaDiscovery;
use AnuBit\Gatekeeper\Integration\ContainerAdapter;
use AnuBit\Gatekeeper\Discovery\WizardGroupDiscovery;
use AnuBit\Gatekeeper\Policy\EffectivePolicy;
use AnuBit\Gatekeeper\Policy\EffectiveSetting;
use AnuBit\Gatekeeper\Policy\Policy;
use AnuBit\Gatekeeper\Policy\PolicyRepository;
use AnuBit\Gatekeeper\Policy\PolicyResolver;
use AnuBit\Gatekeeper\Policy\PolicyScope;
use AnuBit\Gatekeeper\Policy\PolicyState;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Attribute\AsController;
use TYPO3\CMS\Backend\Module\ModuleData;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Backend\Template\Components\ButtonBar;
use TYPO3\CMS\Backend\Template\Components\Buttons\DropDown\DropDownRadio;
use TYPO3\CMS\Backend\Template\ModuleTemplate;
use TYPO3\CMS\Backend\Template\ModuleTemplateFactory;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Http\RedirectResponse;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Messaging\FlashMessage;
use TYPO3\CMS\Core\Messaging\FlashMessageService;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Type\Bitmask\Permission;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Backend module "Web > Gatekeeper": edit the policy of the selected page
 * and show the effective settings including where they come from.
 */
#[AsController]
final class PolicyModuleController
{
    private const LL = 'LLL:EXT:t3_gatekeeper/Resources/Private/Language/locallang_mod.xlf:';
    private const TABLE = 'tx_t3gatekeeper_policy';

    private const VIEW_SITE = 'site';
    private const VIEW_PAGE = 'page';

    /** @var array<int, string> */
    private array $pageTitles = [];

    /** Root page of the current site, its policy holds the site-wide settings */
    private int $siteRootPageUid = 0;

    public function __construct(
        private readonly ModuleTemplateFactory $moduleTemplateFactory,
        private readonly UriBuilder $uriBuilder,
        private readonly FlashMessageService $flashMessageService,
        private readonly SiteFinder $siteFinder,
        private readonly PolicyRepository $policyRepository,
        private readonly PolicyResolver $policyResolver,
        private readonly TcaDiscovery $tcaDiscovery,
        private readonly BackendLayoutDiscovery $backendLayoutDiscovery,
        private readonly WizardGroupDiscovery $wizardGroupDiscovery,
        private readonly PageTsConfigGenerator $pageTsConfigGenerator,
        private readonly RestrictionSourceDiscovery $restrictionSourceDiscovery,
        private readonly GroupAccessDiscovery $groupAccessDiscovery,
        private readonly ContainerAdapter $containerAdapter,
    ) {}

    public function indexAction(ServerRequestInterface $request): ResponseInterface
    {
        /** @var ModuleData $moduleData */
        $moduleData = $request->getAttribute('moduleData');
        $moduleData->clean('view', [self::VIEW_SITE, self::VIEW_PAGE]);
        $isSiteView = $moduleData->get('view') === self::VIEW_SITE;

        $pageUid = (int)($request->getQueryParams()['id'] ?? 0);
        $site = $this->findSite($pageUid);
        $this->siteRootPageUid = $site?->getRootPageId() ?? 0;
        if ($isSiteView && $site !== null) {
            $pageUid = $this->siteRootPageUid;
        }

        $view = $this->moduleTemplateFactory->create($request);
        $pageInfo = $this->getPageInfo($pageUid);
        $view->setTitle($this->translate('mlang_tabs_tab'), (string)($pageInfo['title'] ?? ''));
        $this->registerDocHeaderButtons($view, $isSiteView, $pageUid, $site);
        $view->assignMultiple([
            'isSiteView' => $isSiteView,
            'siteTitle' => $this->siteRootPageUid > 0 ? $this->getPageTitle($this->siteRootPageUid) : '',
        ]);
        if ($pageInfo === null) {
            $view->assign('pageSelected', false);
            return $view->renderResponse('PolicyModule/Index');
        }
        $view->getDocHeaderComponent()->setMetaInformation($pageInfo);

        $isLive = $this->getBackendUser()->workspace === 0;
        if (!$isLive) {
            $this->addFlashMessage($this->translate('workspaceWarning'), ContextualFeedbackSeverity::WARNING, false);
        }

        $policies = $this->policyRepository->findByPageUids($this->getRootLineUids($pageUid));
        $ownPolicy = null;
        foreach ($policies as $policy) {
            if ($policy->pageUid === $pageUid) {
                $ownPolicy = $policy;
            }
        }
        $effective = $this->policyResolver->resolve($policies, $pageUid);
        $pageTsConfig = BackendUtility::getPagesTSconfig($pageUid);
        $record = $this->policyRepository->findRecordByPageUid($pageUid);

        $view->assignMultiple([
            'pageSelected' => true,
            'pageUid' => $pageUid,
            'isLive' => $isLive,
            'record' => $record,
            'title' => $record['title'] ?? (string)$pageInfo['title'],
            'scope' => $record['scope'] ?? PolicyScope::Tree->value,
            'saveUri' => (string)$this->uriBuilder->buildUriFromRoute('web_gatekeeper.save'),
            // Stored state, the block Gatekeeper adds to the PageTSconfig of this page
            'tsConfigPreview' => $this->pageTsConfigGenerator->generate($effective),
        ]);
        $view->assign('jsLabels', json_encode(array_map(
                    fn(string $key): string => $this->translate($key),
                    [
                        'deniedList' => 'site.tags.deniedList',
                        'noneDenied' => 'site.tags.noneDenied',
                        'apply' => 'site.tags.apply',
                        'cancel' => 'site.tags.cancel',
                        'locked' => 'site.tags.locked',
                        'modalHelp' => 'site.tags.modalHelp',
                        'allowAll' => 'site.tags.allowAll',
                        'denyAll' => 'site.tags.denyAll',
                        'inheritAll' => 'page.columns.inheritAll',
                        'inherited' => 'page.columns.inherited',
                        'ownRules' => 'page.columns.ownRules',
                        'pageModalHelp' => 'page.columns.modalHelp',
                        'pageLocked' => 'page.columns.locked',
                        'layoutLocked' => 'column.layoutLocked',
                    ]
                ), JSON_THROW_ON_ERROR));
        if ($isSiteView) {
            $removedItems = GeneralUtility::trimExplode(',', (string)($pageTsConfig['TCEFORM.']['tt_content.']['CType.']['removeItems'] ?? ''), true);
            $view->assignMultiple([
                'siteContentTypes' => $this->buildSiteContentTypes($ownPolicy, $removedItems, $pageUid),
                'pageOverrides' => $this->buildPageOverrides($pageUid),
                'sitePolicy' => $this->buildSitePolicyStatus($ownPolicy, $record, $pageUid),
                'siteLayouts' => $siteLayouts = $this->buildSiteLayouts($ownPolicy, $pageUid),
                'siteLayoutNav' => $this->splitLayoutNav($siteLayouts),
                'siteFieldTables' => $this->buildSiteFieldTables($ownPolicy, $pageTsConfig, $pageUid),
            ]);
        } else {
            $view->assignMultiple([
                'contentTypeGroups' => $this->buildContentTypeGroups($ownPolicy, $effective, $pageTsConfig, $pageUid),
                'fieldTables' => $this->buildFieldTables($ownPolicy, $effective, $pageTsConfig, $pageUid),
                'pageLayouts' => $pageLayouts = $this->buildPageLayouts($ownPolicy, $policies, $effective, $pageUid),
                'pageLayoutIdentifiers' => implode(',', array_column($pageLayouts, 'identifier')),
                'pageLayoutNav' => $this->splitLayoutNav($pageLayouts),
            ]);
        }
        return $view->renderResponse('PolicyModule/Index');
    }

    /**
     * Site view: one switch per content type. Inputs post "deny" (hidden) unless the checkbox posts "inherit".
     *
     * @param list<string> $removedItems
     * @return list<array<string, mixed>>
     */
    private function buildSiteContentTypes(?Policy $ownPolicy, array $removedItems, int $pageUid): array
    {
        $groups = [];
        foreach ($this->wizardGroupDiscovery->getContentTypeGroups($pageUid) as $group) {
            $rows = [];
            foreach ($group['items'] as $item) {
                $value = $item['value'];
                $enabled = ($ownPolicy?->contentTypes[$value] ?? null) !== PolicyState::Deny;
                $rows[] = [
                    'value' => $value,
                    'label' => $this->translateLabel($item['label'], $value),
                    'name' => 'contentTypes[' . $value . ']',
                    'id' => 'ag-site-ct-' . $value,
                    'enabled' => $enabled,
                    'projectSource' => $enabled ? $this->projectContentTypeSource($pageUid, $value, $removedItems) : null,
                ];
            }
            $groups[] = ['label' => $this->translateLabel($group['label'], ''), 'rows' => $rows];
        }
        return $groups;
    }

    /**
     * Site view: backend layout grid like in the page module, each column holding its content types as tags.
     * Content types disabled site-wide are locked.
     *
     * @return list<array<string, mixed>>
     */
    private function buildSiteLayouts(?Policy $ownPolicy, int $pageUid): array
    {
        $contentTypeGroups = [];
        foreach ($this->wizardGroupDiscovery->getContentTypeGroups($pageUid, false) as $groupIndex => $group) {
            $items = [];
            foreach ($group['items'] as $item) {
                $items[$item['value']] = [
                    'label' => $this->translateLabel($item['label'], $item['value']),
                    'siteEnabled' => ($ownPolicy?->contentTypes[$item['value']] ?? null) !== PolicyState::Deny,
                ];
            }
            $contentTypeGroups['g' . $groupIndex] = ['label' => $this->translateLabel($group['label'], ''), 'items' => $items];
        }
        $layouts = [];
        foreach ($this->backendLayoutDiscovery->getBackendLayouts($pageUid) as $index => $layout) {
            $identifier = $layout['identifier'];
            $cells = [];
            foreach ($layout['cells'] as $cell) {
                $colPos = $cell['colPos'];
                $groups = [];
                if ($colPos !== null) {
                    foreach ($contentTypeGroups as $groupKey => $group) {
                        $tags = [];
                        foreach ($group['items'] as $cType => $contentType) {
                            $tags[] = [
                                'cell' => $identifier . '|' . $colPos . '|' . $cType,
                                'value' => $cType,
                                'label' => $contentType['label'],
                                'allowed' => ($ownPolicy?->columns[$identifier][$colPos][$cType] ?? null) !== PolicyState::Deny,
                                'locked' => !$contentType['siteEnabled'] || $this->isRestrictedByLayoutColumn($cell, (string)$cType),
                                'layoutLocked' => $this->isRestrictedByLayoutColumn($cell, (string)$cType),
                            ];
                        }
                        $groups[] = ['key' => $groupKey, 'label' => $group['label'], 'tags' => $tags];
                    }
                }
                $cells[] = [
                    'colPos' => $colPos,
                    'hasColPos' => $colPos !== null,
                    'label' => $this->translateLabel($cell['name'], $colPos === null ? '' : (string)$colPos),
                    'colspan' => min($cell['colspan'], $layout['colCount']),
                    'rowspan' => $cell['rowspan'],
                    'groups' => $groups,
                ];
            }
            $layouts[] = [
                'identifier' => $identifier,
                'title' => $this->translateLabel($layout['title'], $identifier),
                'paneId' => 'ag-layout-' . $index,
                'isContainer' => $this->containerAdapter->isContainerLayout($identifier),
                'columnCount' => count($layout['columns']),
                'colCount' => min($layout['colCount'], 12),
                'cells' => $cells,
            ];
        }
        return $layouts;
    }

    /**
     * Page view: the backend layout of the page as a grid, followed by container grids (b13/container).
     * Every content type of a column has a tri-state (inherit / allow / deny) for this page; "inherit" shows
     * the state resolved from the ancestors. Content types denied for the whole page are locked: a column
     * allow does not beat a page deny (D11).
     *
     * @param list<Policy> $policies Policies of the rootline
     * @return list<array<string, mixed>> Empty if the page has no known backend layout
     */
    private function buildPageLayouts(?Policy $ownPolicy, array $policies, EffectivePolicy $effective, int $pageUid): array
    {
        $identifier = (string)$this->backendLayoutDiscovery->getSelectedLayoutIdentifier($pageUid);
        // Core returns "0" for its default layout, which the default data provider lists as "default"
        $identifier = $identifier === '0' || $identifier === '' ? 'default' : $identifier;
        $layouts = [];
        foreach ($this->backendLayoutDiscovery->getBackendLayouts($pageUid) as $candidate) {
            if ($candidate['identifier'] === $identifier) {
                array_unshift($layouts, $candidate + ['isContainer' => false]);
            } elseif ($this->containerAdapter->isContainerLayout($candidate['identifier'])) {
                $layouts[] = $candidate + ['isContainer' => true];
            }
        }
        if ($layouts === [] || $layouts[0]['isContainer']) {
            return [];
        }
        $inherited = $this->policyResolver->resolve(
            array_values(array_filter($policies, static fn(Policy $policy): bool => $policy->pageUid !== $pageUid)),
            $pageUid
        );
        $deniedOnPage = array_flip($effective->getDeniedContentTypes());
        $contentTypeGroups = [];
        foreach ($this->wizardGroupDiscovery->getContentTypeGroups($pageUid, false) as $groupIndex => $group) {
            $items = [];
            foreach ($group['items'] as $item) {
                $items[$item['value']] = $this->translateLabel($item['label'], $item['value']);
            }
            $contentTypeGroups['g' . $groupIndex] = ['label' => $this->translateLabel($group['label'], ''), 'items' => $items];
        }
        $result = [];
        foreach ($layouts as $layout) {
            $layoutIdentifier = $layout['identifier'];
            $cells = [];
            foreach ($layout['cells'] as $cell) {
                $colPos = $cell['colPos'];
                $groups = [];
                if ($colPos !== null) {
                    foreach ($contentTypeGroups as $groupKey => $group) {
                        $tags = [];
                        foreach ($group['items'] as $cType => $label) {
                            $inheritedSetting = $inherited->columns[$layoutIdentifier][$colPos][$cType] ?? null;
                            $tags[] = [
                                'cell' => $layoutIdentifier . '|' . $colPos . '|' . $cType,
                                'value' => $cType,
                                'label' => $label,
                                'state' => ($ownPolicy?->columns[$layoutIdentifier][$colPos][$cType] ?? PolicyState::Inherit)->value,
                                'inherited' => $inheritedSetting?->state === PolicyState::Deny ? 'deny' : 'allow',
                                'source' => $this->describeSource($inheritedSetting, $pageUid),
                                'locked' => isset($deniedOnPage[$cType]) || $this->isRestrictedByLayoutColumn($cell, (string)$cType),
                                'layoutLocked' => $this->isRestrictedByLayoutColumn($cell, (string)$cType),
                            ];
                        }
                        $groups[] = ['key' => $groupKey, 'label' => $group['label'], 'tags' => $tags];
                    }
                }
                $cells[] = [
                    'colPos' => $colPos,
                    'hasColPos' => $colPos !== null,
                    'label' => $this->translateLabel($cell['name'], $colPos === null ? '' : (string)$colPos),
                    'colspan' => min($cell['colspan'], $layout['colCount']),
                    'rowspan' => $cell['rowspan'],
                    'groups' => $groups,
                ];
            }
            $result[] = [
                'identifier' => $layoutIdentifier,
                'title' => $this->translateLabel($layout['title'], $layoutIdentifier),
                'isContainer' => $layout['isContainer'],
                'paneId' => 'ag-page-layout-' . count($result),
                'colCount' => min($layout['colCount'], 12),
                'cells' => $cells,
            ];
        }
        return $result;
    }

    /**
     * TYPO3 v14: the backend layout column itself does not allow the content type (allowedContentTypes /
     * disallowedContentTypes, enforced by core). A policy cannot allow it there.
     *
     * @param array<string, mixed> $cell
     */
    private function isRestrictedByLayoutColumn(array $cell, string $cType): bool
    {
        $allowed = (array)($cell['allowedContentTypes'] ?? []);
        $disallowed = (array)($cell['disallowedContentTypes'] ?? []);
        return ($allowed !== [] && !in_array($cType, $allowed, true)) || in_array($cType, $disallowed, true);
    }

    /**
     * Layout navigation: backend layouts and containers (b13/container) as separate groups
     *
     * @param list<array<string, mixed>> $layouts
     * @return array{layouts: list<array<string, mixed>>, containers: list<array<string, mixed>>}
     */
    private function splitLayoutNav(array $layouts): array
    {
        $nav = ['layouts' => [], 'containers' => []];
        foreach ($layouts as $layout) {
            $nav[!empty($layout['isContainer']) ? 'containers' : 'layouts'][] = $layout;
        }
        return $nav;
    }

    /**
     * Site view: pages of the site with an own policy, i.e. pages that deviate from the site-wide settings.
     *
     * @return list<array<string, mixed>>
     */
    private function buildPageOverrides(int $siteRootPageUid): array
    {
        $overrides = [];
        foreach ($this->policyRepository->findAll() as $policy) {
            if ($policy->pageUid === $siteRootPageUid || !in_array($siteRootPageUid, $this->getRootLineUids($policy->pageUid), true)) {
                continue;
            }
            $overrides[] = [
                'uid' => $policy->pageUid,
                'title' => $this->getPageTitle($policy->pageUid),
                'scope' => $this->translate('scope.' . $policy->scope->value),
                ...$this->countSettings($policy),
                'uri' => (string)$this->uriBuilder->buildUriFromRoute('web_gatekeeper', ['id' => $policy->pageUid, 'view' => self::VIEW_PAGE]),
            ];
        }
        return $overrides;
    }

    /**
     * Site view: whether the site root page has a policy (the site-wide settings) and what it contains.
     *
     * @param array<string, mixed>|null $record
     * @return array<string, mixed>
     */
    private function buildSitePolicyStatus(?Policy $ownPolicy, ?array $record, int $siteRootPageUid): array
    {
        return [
            'exists' => $record !== null,
            'uid' => $record['uid'] ?? 0,
            'pageUid' => $siteRootPageUid,
            'changed' => isset($record['tstamp']) ? date('d.m.Y H:i', (int)$record['tstamp']) : '',
            ...($ownPolicy !== null ? $this->countSettings($ownPolicy) : ['contentTypes' => 0, 'fields' => 0, 'columnRules' => 0]),
        ];
    }

    /**
     * Number of explicit settings of a policy.
     *
     * @return array{contentTypes: int, fields: int, columnRules: int}
     */
    private function countSettings(Policy $policy): array
    {
        $columnRules = 0;
        foreach ($policy->columns as $layoutColumns) {
            foreach ($layoutColumns as $states) {
                $columnRules += count($states);
            }
        }
        return [
            'contentTypes' => count($policy->contentTypes),
            'fields' => array_sum(array_map('count', $policy->fields)),
            'columnRules' => $columnRules,
        ];
    }

    /**
     * Readable source of a content type restricted outside Gatekeeper, or null if it is not restricted.
     * Falls back to the resolved PageTSconfig ("project PageTSconfig") if the source cannot be determined.
     *
     * @param list<string> $removedItems Resolved removeItems, including the Gatekeeper block
     */
    private function projectContentTypeSource(int $pageUid, string $cType, array $removedItems): ?string
    {
        $raw = $this->restrictionSourceDiscovery->getContentTypeSource($pageUid, $cType);
        if ($raw !== null) {
            return $this->describeTsConfigSource($raw);
        }
        // Discovery failed or the item is only removed by Gatekeeper: the caller only shows this for non-policy denies
        return in_array($cType, $removedItems, true) && !$this->restrictionSourceDiscovery->isAvailable($pageUid)
            ? $this->translate('source.project')
            : null;
    }

    /**
     * @param array<string, mixed> $pageTsConfig
     */
    private function projectFieldSource(int $pageUid, string $table, string $field, array $pageTsConfig): ?string
    {
        $raw = $this->restrictionSourceDiscovery->getFieldSource($pageUid, $table, $field);
        if ($raw !== null) {
            return $this->describeTsConfigSource($raw);
        }
        return (string)($pageTsConfig['TCEFORM.'][$table . '.'][$field . '.']['disabled'] ?? '') === '1'
            && !$this->restrictionSourceDiscovery->isAvailable($pageUid)
            ? $this->translate('source.project')
            : null;
    }

    /**
     * @param list<string>|null $titles Null: no group restriction applies
     */
    private function describeGroups(?array $titles, string $key): string
    {
        if ($titles === null) {
            return '';
        }
        return sprintf($this->translate($key), $titles === [] ? $this->translate('groups.none') : implode(', ', $titles));
    }

    /**
     * Readable label for a PageTSconfig include name of core TsConfigTreeBuilder / PageTsConfigFactory.
     */
    private function describeTsConfigSource(string $name): string
    {
        $patterns = [
            '/^pagesTsConfig-package-(.+)$/' => fn(array $m): string => sprintf($this->translate('source.ts.extension'), $m[1]),
            '/^pagesTsConfig-globals-defaultPageTSconfig$/' => fn(): string => $this->translate('source.ts.defaultPageTSconfig'),
            '/^pageTsConfig-set-(.+)$/' => fn(array $m): string => sprintf($this->translate('source.ts.siteSet'), $m[1]),
            '/^pageTsConfig-site-(.+)$/' => fn(array $m): string => sprintf($this->translate('source.ts.site'), $m[1]),
            '/^pagesTsConfig-page-(\d+)-includes-(.+)$/' => fn(array $m): string => sprintf($this->translate('source.ts.pageInclude'), $this->getPageTitle((int)$m[1]), (int)$m[1], $m[2]),
            '/^pagesTsConfig-page-(\d+)-tsConfig$/' => fn(array $m): string => sprintf($this->translate('source.ts.page'), $this->getPageTitle((int)$m[1]), (int)$m[1]),
            '/^pageTsConfig-overrides-by-userTsConfig$/' => fn(): string => $this->translate('source.ts.user'),
        ];
        foreach ($patterns as $pattern => $label) {
            if (preg_match($pattern, $name, $matches)) {
                return $label($matches);
            }
        }
        return sprintf($this->translate('source.ts.other'), $name);
    }

    private function describeSource(?EffectiveSetting $setting, int $pageUid): string
    {
        if ($setting === null) {
            return $this->translate('source.default');
        }
        return match ($setting->sourcePageUid) {
            $this->siteRootPageUid => $this->translate('source.site'),
            $pageUid => $this->translate('source.thisPage'),
            default => sprintf($this->translate('source.inherited'), $this->getPageTitle($setting->sourcePageUid), $setting->sourcePageUid),
        };
    }

    /**
     * Site view: fields grouped by form tab and palette, one switch per field.
     *
     * @param array<string, mixed> $pageTsConfig
     * @return list<array<string, mixed>>
     */
    private function buildSiteFieldTables(?Policy $ownPolicy, array $pageTsConfig, int $pageUid): array
    {
        $tables = [];
        foreach ($this->tcaDiscovery->getTables() as $table) {
            $tabs = [];
            foreach ($this->tcaDiscovery->getFieldGroups($table) as $tabIndex => $tab) {
                $palettes = [];
                foreach ($tab['palettes'] as $palette) {
                    $fields = [];
                    foreach ($palette['fields'] as $field) {
                        $name = $field['name'];
                        $visible = ($ownPolicy?->fields[$table][$name] ?? null) !== PolicyState::Deny;
                        $fields[] = [
                            'name' => 'fields[' . $table . '][' . $name . ']',
                            'id' => 'ag-site-f-' . $table . '-' . $name,
                            'identifier' => $name,
                            'label' => $this->translateLabel($field['label'], $name),
                            'protected' => $field['protected'],
                            'visible' => $field['protected'] || $visible,
                            'projectSource' => $visible ? $this->projectFieldSource($pageUid, $table, $name, $pageTsConfig) : null,
                        ];
                    }
                    $palettes[] = [
                        'label' => $this->translateLabel($palette['label'], ''),
                        'fields' => $fields,
                        'hasBulkActions' => count(array_filter($fields, static fn(array $field): bool => !$field['protected'])) > 1,
                    ];
                }
                $tabs[] = [
                    'label' => $this->translateLabel($tab['label'], '') ?: $this->translate('site.fields.other'),
                    'paneId' => 'ag-ftab-' . $table . '-' . $tabIndex,
                    'palettes' => $palettes,
                ];
            }
            $tables[] = ['name' => $table, 'tabs' => $tabs];
        }
        return $tables;
    }

    public function saveAction(ServerRequestInterface $request): ResponseInterface
    {
        $body = (array)$request->getParsedBody();
        $pageUid = (int)($body['id'] ?? 0);
        $redirect = new RedirectResponse((string)$this->uriBuilder->buildUriFromRoute('web_gatekeeper', ['id' => $pageUid]));
        if ($this->getPageInfo($pageUid) === null || $this->getBackendUser()->workspace !== 0) {
            return $redirect;
        }

        $record = $this->policyRepository->findRecordByPageUid($pageUid);
        $data = [];
        $cmd = [];
        $isReset = ($body['action'] ?? '') === 'reset';
        if ($isReset) {
            if ($record !== null) {
                $cmd[self::TABLE][$record['uid']]['delete'] = 1;
            }
        } else {
            $values = [
                'title' => trim((string)($body['title'] ?? '')) ?: (string)$this->getPageTitle($pageUid),
                'scope' => (PolicyScope::tryFrom((string)($body['scope'] ?? '')) ?? PolicyScope::Tree)->value,
                'configuration' => PolicyRepository::encode($this->buildConfiguration($body, $record['configuration'] ?? [], $pageUid)),
            ];
            if ($record !== null) {
                $data[self::TABLE][$record['uid']] = $values;
            } else {
                $data[self::TABLE]['NEW1'] = $values + ['pid' => $pageUid];
            }
        }

        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start($data, $cmd);
        $dataHandler->process_datamap();
        $dataHandler->process_cmdmap();
        if ($dataHandler->errorLog !== []) {
            $this->addFlashMessage($this->translate('error') . ' ' . implode(' ', $dataHandler->errorLog), ContextualFeedbackSeverity::ERROR);
        } else {
            $this->addFlashMessage($this->translate($isReset ? 'resetDone' : 'saved'), ContextualFeedbackSeverity::OK);
        }
        return $redirect;
    }

    /**
     * Only explicit allow/deny for discovered identifiers is stored. Column rules are only
     * replaced when the form contained them (site view), otherwise the stored ones are kept.
     *
     * @param array<string, mixed> $body
     * @param array<string, mixed> $storedConfiguration
     * @return array{contentTypes: array<string, string>, fields: array<string, array<string, string>>, backendLayouts: array<string, mixed>}
     */
    private function buildConfiguration(array $body, array $storedConfiguration, int $pageUid): array
    {
        $configuration = ['contentTypes' => [], 'fields' => [], 'backendLayouts' => (array)($storedConfiguration['backendLayouts'] ?? [])];
        // Set by column-matrix.js on submit: JSON list of [layout, colPos, CType] denied cells
        $deniedCells = json_decode((string)($body['columnsDenied'] ?? ''), true);
        if (is_array($deniedCells)) {
            $configuration['backendLayouts'] = [];
            $contentTypes = array_flip($this->tcaDiscovery->getContentTypes());
            $layoutColumns = [];
            foreach ($this->backendLayoutDiscovery->getBackendLayouts($pageUid) as $layout) {
                $layoutColumns[$layout['identifier']] = $layout['columns'];
            }
            foreach ($deniedCells as $cell) {
                [$layout, $colPos, $cType] = is_array($cell) && count($cell) === 3 ? array_map('strval', $cell) : ['', '', ''];
                if (isset($layoutColumns[$layout][(int)$colPos], $contentTypes[$cType]) && preg_match('/^-?\d+$/', $colPos)) {
                    $configuration['backendLayouts'][$layout]['columns'][$colPos][$cType] = PolicyState::Deny->value;
                }
            }
        }
        // Set by column-matrix.js on submit in the page view: JSON list of [layout, colPos, CType, allow|deny]
        // for the page's own backend layout and the container layouts (comma list in columnLayout). Rules for other layouts are kept.
        $columnStates = json_decode((string)($body['columnStates'] ?? ''), true);
        $columnLayoutList = GeneralUtility::trimExplode(',', (string)($body['columnLayout'] ?? ''), true);
        if (is_array($columnStates) && $columnLayoutList !== []) {
            $layoutColumns = [];
            foreach ($this->backendLayoutDiscovery->getBackendLayouts($pageUid) as $layout) {
                $layoutColumns[$layout['identifier']] = $layout['columns'];
            }
            $columnLayoutList = array_values(array_filter($columnLayoutList, static fn(string $layout): bool => isset($layoutColumns[$layout])));
            if ($columnLayoutList !== []) {
                $contentTypes = array_flip($this->tcaDiscovery->getContentTypes());
                foreach ($columnLayoutList as $columnLayout) {
                    unset($configuration['backendLayouts'][$columnLayout]);
                }
                foreach ($columnStates as $cell) {
                    [$layout, $colPos, $cType, $stateValue] = is_array($cell) && count($cell) === 4 ? array_map('strval', $cell) : ['', '', '', ''];
                    $state = $this->parseState($stateValue);
                    if (in_array($layout, $columnLayoutList, true) && $state !== null && preg_match('/^-?\d+$/', $colPos)
                        && isset($layoutColumns[$layout][(int)$colPos], $contentTypes[$cType])
                    ) {
                        $configuration['backendLayouts'][$layout]['columns'][$colPos][$cType] = $state->value;
                    }
                }
            }
        }
        foreach ($this->tcaDiscovery->getContentTypes() as $cType) {
            $state = $this->parseState($body['contentTypes'][$cType] ?? null);
            if ($state !== null) {
                $configuration['contentTypes'][$cType] = $state->value;
            }
        }
        foreach ($this->tcaDiscovery->getTables() as $table) {
            foreach (array_keys($this->tcaDiscovery->getFields($table)) as $field) {
                $state = $this->parseState($body['fields'][$table][$field] ?? null);
                if ($state !== null) {
                    $configuration['fields'][$table][$field] = $state->value;
                }
            }
        }
        return $configuration;
    }

    private function parseState(mixed $value): ?PolicyState
    {
        $state = is_string($value) ? PolicyState::tryFrom($value) : null;
        return $state === PolicyState::Inherit ? null : $state;
    }

    /**
     * @param array<string, mixed> $pageTsConfig
     * @return list<array<string, mixed>>
     */
    private function buildContentTypeGroups(?Policy $ownPolicy, EffectivePolicy $effective, array $pageTsConfig, int $pageUid): array
    {
        // Contains the policy output too; entries not denied by a policy come from project configuration
        $removedItems = GeneralUtility::trimExplode(',', (string)($pageTsConfig['TCEFORM.']['tt_content.']['CType.']['removeItems'] ?? ''), true);
        $groups = [];
        foreach ($this->wizardGroupDiscovery->getContentTypeGroups($pageUid) as $group) {
            $rows = [];
            foreach ($group['items'] as $item) {
                $value = $item['value'];
                $rows[] = ['groups' => $this->describeGroups($this->groupAccessDiscovery->hasGroups() ? $this->groupAccessDiscovery->getGroupsAllowingContentType($value) : null, 'groups.contentType')] + $this->buildRow(
                    'contentTypes[' . $value . ']',
                    'ag-ct-' . $value,
                    $value,
                    $this->translateLabel($item['label'], $value),
                    $ownPolicy?->contentTypes[$value] ?? PolicyState::Inherit,
                    $effective->contentTypes[$value] ?? null,
                    $this->projectContentTypeSource($pageUid, $value, $removedItems),
                    $pageUid,
                    ['allow' => 'state.allow', 'deny' => 'state.deny'],
                    ['effective.allowed', 'effective.denied'],
                );
            }
            $groups[] = ['label' => $this->translateLabel($group['label'], ''), 'rows' => $rows];
        }
        return $groups;
    }

    /**
     * Page view: fields grouped by form tab and palette like the editing form (same structure as the site view),
     * each with Inherit / Show / Hide, the effective state and its source.
     *
     * @param array<string, mixed> $pageTsConfig
     * @return list<array<string, mixed>>
     */
    private function buildFieldTables(?Policy $ownPolicy, EffectivePolicy $effective, array $pageTsConfig, int $pageUid): array
    {
        $tables = [];
        foreach ($this->tcaDiscovery->getTables() as $table) {
            $tabs = [];
            foreach ($this->tcaDiscovery->getFieldGroups($table) as $tabIndex => $tab) {
                $palettes = [];
                foreach ($tab['palettes'] as $palette) {
                    $fields = [];
                    foreach ($palette['fields'] as $field) {
                        $name = $field['name'];
                        if ($field['protected']) {
                            $fields[] = ['protected' => true, 'identifier' => $name, 'label' => $this->translateLabel($field['label'], $name)];
                            continue;
                        }
                        $row = $this->buildRow(
                            'fields[' . $table . '][' . $name . ']',
                            'ag-f-' . $table . '-' . $name,
                            $name,
                            $this->translateLabel($field['label'], $name),
                            $ownPolicy?->fields[$table][$name] ?? PolicyState::Inherit,
                            $effective->fields[$table][$name] ?? null,
                            $this->projectFieldSource($pageUid, $table, $name, $pageTsConfig),
                            $pageUid,
                            ['allow' => 'state.show', 'deny' => 'state.hide'],
                            ['effective.visible', 'effective.hidden'],
                        );
                        $fields[] = $row + [
                            'protected' => false,
                            'hidden' => $row['badge'] !== 'badge-success',
                            'groups' => $this->describeGroups($this->groupAccessDiscovery->hasGroups() ? $this->groupAccessDiscovery->getGroupsAllowingField($table, $name) : null, 'groups.field'),
                        ];
                    }
                    $palettes[] = [
                        'label' => $this->translateLabel($palette['label'], ''),
                        'fields' => $fields,
                        'hasBulkActions' => count(array_filter($fields, static fn(array $f): bool => !$f['protected'])) > 1,
                    ];
                }
                $tabs[] = [
                    'label' => $this->translateLabel($tab['label'], '') ?: $this->translate('site.fields.other'),
                    'paneId' => 'ag-pftab-' . $table . '-' . $tabIndex,
                    'palettes' => $palettes,
                ];
            }
            $tables[] = ['name' => $table, 'tabs' => $tabs];
        }
        return $tables;
    }

    /**
     * @param array{allow: string, deny: string} $stateLabels
     * @param array{0: string, 1: string} $effectiveLabels [allowed, denied]
     * @return array<string, mixed>
     */
    private function buildRow(
        string $name,
        string $idPrefix,
        string $identifier,
        string $label,
        PolicyState $ownState,
        ?EffectiveSetting $setting,
        ?string $projectSource,
        int $pageUid,
        array $stateLabels,
        array $effectiveLabels,
    ): array {
        $deniedByPolicy = $setting?->state === PolicyState::Deny;
        $projectRestricted = $projectSource !== null && !$deniedByPolicy;
        $source = $this->describeSource($setting, $pageUid);
        if ($projectRestricted) {
            $source = $projectSource;
        }
        $denied = $deniedByPolicy || $projectRestricted;
        $states = [];
        foreach (['inherit' => 'state.inherit'] + $stateLabels as $value => $stateLabel) {
            $states[] = [
                'value' => $value,
                'label' => $this->translate($stateLabel),
                'id' => $idPrefix . '-' . $value,
                'checked' => $ownState->value === $value,
                'buttonClass' => 'ag-state-' . $value,
            ];
        }
        return [
            'name' => $name,
            'identifier' => $identifier,
            'label' => $label,
            'states' => $states,
            'effective' => $this->translate($effectiveLabels[$denied ? 1 : 0]),
            'badge' => $projectRestricted ? 'badge-warning' : ($denied ? 'badge-danger' : 'badge-success'),
            'source' => $source,
        ];
    }

    /**
     * Site of the selected page, or the first site if no page is selected.
     */
    private function findSite(int $pageUid): ?Site
    {
        if ($pageUid > 0) {
            try {
                return $this->siteFinder->getSiteByPageId($pageUid);
            } catch (SiteNotFoundException) {
                return null;
            }
        }
        $sites = $this->siteFinder->getAllSites();
        return $sites === [] ? null : reset($sites);
    }

    /**
     * Docheader: view dropdown (Site-wide / Page) and, in the site view, a site dropdown if there are several sites.
     */
    private function registerDocHeaderButtons(ModuleTemplate $view, bool $isSiteView, int $pageUid, ?Site $currentSite): void
    {
        $buttonBar = $view->getDocHeaderComponent()->getButtonBar();
        $viewButton = $buttonBar->makeDropDownButton()
            ->setLabel($this->translate($isSiteView ? 'view.site' : 'view.page'))
            ->setShowLabelText(true);
        foreach ([self::VIEW_SITE => 'view.site', self::VIEW_PAGE => 'view.page'] as $viewName => $label) {
            $viewButton->addItem($this->makeDropDownRadio(
                $isSiteView === ($viewName === self::VIEW_SITE),
                (string)$this->uriBuilder->buildUriFromRoute('web_gatekeeper', ['id' => $pageUid, 'view' => $viewName]),
                $this->translate($label)
            ));
        }
        $buttonBar->addButton($viewButton, ButtonBar::BUTTON_POSITION_LEFT, 1);

        $sites = $this->siteFinder->getAllSites();
        if (!$isSiteView || count($sites) < 2) {
            return;
        }
        $siteButton = $buttonBar->makeDropDownButton()
            ->setLabel($this->translate('site.label') . ': ' . $this->getPageTitle($this->siteRootPageUid))
            ->setShowLabelText(true);
        foreach ($sites as $site) {
            $rootPageUid = $site->getRootPageId();
            $siteButton->addItem($this->makeDropDownRadio(
                $currentSite?->getIdentifier() === $site->getIdentifier(),
                (string)$this->uriBuilder->buildUriFromRoute('web_gatekeeper', ['id' => $rootPageUid]),
                $this->getPageTitle($rootPageUid) . ' (' . $site->getIdentifier() . ')'
            ));
        }
        $buttonBar->addButton($siteButton, ButtonBar::BUTTON_POSITION_LEFT, 2);
    }

    /**
     * Setters return the abstract item type (TYPO3 v13), so the item is built step by step to keep its type
     */
    private function makeDropDownRadio(bool $active, string $href, string $label): DropDownRadio
    {
        $item = GeneralUtility::makeInstance(DropDownRadio::class);
        $item->setActive($active);
        $item->setHref($href);
        $item->setLabel($label);
        return $item;
    }

    /**
     * @return list<int> Ordered from root to the page
     */
    private function getRootLineUids(int $pageUid): array
    {
        $rootLine = BackendUtility::BEgetRootLine($pageUid, '', true);
        ksort($rootLine);
        return array_values(array_filter(array_map(static fn(array $page): int => (int)($page['uid'] ?? 0), $rootLine)));
    }

    /**
     * @return array<string, mixed>|null
     */
    private function getPageInfo(int $pageUid): ?array
    {
        if ($pageUid <= 0) {
            return null;
        }
        $pageInfo = BackendUtility::readPageAccess($pageUid, $this->getBackendUser()->getPagePermsClause(Permission::PAGE_SHOW));
        return is_array($pageInfo) ? $pageInfo : null;
    }

    private function getPageTitle(int $pageUid): string
    {
        return $this->pageTitles[$pageUid] ??= (string)(BackendUtility::getRecord('pages', $pageUid, 'title')['title'] ?? $pageUid);
    }

    private function translateLabel(string $label, string $fallback): string
    {
        return trim((string)$this->getLanguageService()->sL($label)) ?: ($fallback !== '' ? $fallback : $label);
    }

    private function translate(string $key): string
    {
        return (string)$this->getLanguageService()->sL(self::LL . $key);
    }

    private function addFlashMessage(string $message, ContextualFeedbackSeverity $severity, bool $storeInSession = true): void
    {
        $this->flashMessageService->getMessageQueueByIdentifier()->enqueue(
            GeneralUtility::makeInstance(FlashMessage::class, $message, '', $severity, $storeInSession)
        );
    }

    private function getBackendUser(): BackendUserAuthentication
    {
        return $GLOBALS['BE_USER'];
    }

    private function getLanguageService(): LanguageService
    {
        return $GLOBALS['LANG'];
    }
}
