<?php

declare(strict_types=1);

namespace AnuBit\Gatekeeper\Discovery;

use Psr\Container\ContainerInterface;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Site\Entity\NullSite;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\TypoScript\AST\Node\RootNode;
use TYPO3\CMS\Core\TypoScript\IncludeTree\IncludeNode\IncludeInterface;
use TYPO3\CMS\Core\TypoScript\IncludeTree\IncludeNode\RootInclude;
use TYPO3\CMS\Core\TypoScript\IncludeTree\IncludeNode\TsConfigInclude;
use TYPO3\CMS\Core\TypoScript\IncludeTree\Traverser\ConditionVerdictAwareIncludeTreeTraverser;
use TYPO3\CMS\Core\TypoScript\IncludeTree\TsConfigTreeBuilder;
use TYPO3\CMS\Core\TypoScript\IncludeTree\Visitor\IncludeTreeAstBuilderVisitor;
use TYPO3\CMS\Core\TypoScript\IncludeTree\Visitor\IncludeTreeConditionMatcherVisitor;
use TYPO3\CMS\Core\TypoScript\IncludeTree\Visitor\IncludeTreeVisitorInterface;
use TYPO3\CMS\Core\TypoScript\Tokenizer\TokenizerInterface;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Finds the PageTSconfig source that restricts a content type (TCEFORM.tt_content.CType.removeItems/keepItems)
 * or hides a field (TCEFORM.<table>.<field>.disabled) on a page, without Gatekeeper's own block.
 *
 * Rebuilds the include tree like core PageTsConfigFactory (packages, site sets/site, rootline pages,
 * event listeners, user TSconfig "page." overrides) and records the TCEFORM values after every top-level
 * source. The source after which a restriction appears (and stays) is reported.
 *
 * Uses @internal core APIs (TsConfigTreeBuilder, traverser, visitors): display only, every failure
 * returns an empty result and the module falls back to "project PageTSconfig".
 * Not evaluated: site settings constants inside conditions.
 */
final class RestrictionSourceDiscovery
{
    private const OWN_BLOCK = 'pagesTsConfig-t3_gatekeeper';

    /** @var array<int, array{contentTypes: array<string, string>, fields: array<string, array<string, string>>}> */
    private array $cache = [];

    /** @var list<int> */
    private array $failed = [];

    public function __construct(
        private readonly TsConfigTreeBuilder $tsConfigTreeBuilder,
        private readonly TokenizerInterface $tokenizer,
        private readonly ContainerInterface $container,
        private readonly SiteFinder $siteFinder,
    ) {}

    /**
     * Raw name of the include (e.g. "pagesTsConfig-package-bootstrap_package") restricting a content type, or null.
     */
    public function getContentTypeSource(int $pageUid, string $cType): ?string
    {
        $sources = $this->getSources($pageUid, TcaDiscovery::TABLES)['contentTypes'];
        if (isset($sources[$cType])) {
            return $sources[$cType];
        }
        if (isset($sources['*keepItems'])) {
            [$name, $kept] = explode('|', $sources['*keepItems'], 2);
            if (!in_array($cType, GeneralUtility::trimExplode(',', $kept, true), true)) {
                return $name;
            }
        }
        return null;
    }

    /**
     * False if the sources of this page could not be determined (core API changed or failed).
     */
    public function isAvailable(int $pageUid): bool
    {
        $this->getSources($pageUid, TcaDiscovery::TABLES);
        return !in_array($pageUid, $this->failed, true);
    }

    public function getFieldSource(int $pageUid, string $table, string $field): ?string
    {
        return $this->getSources($pageUid, TcaDiscovery::TABLES)['fields'][$table][$field] ?? null;
    }

    /**
     * @param list<string> $tables
     * @return array{contentTypes: array<string, string>, fields: array<string, array<string, string>>} identifier => raw source name
     */
    private function getSources(int $pageUid, array $tables): array
    {
        if (isset($this->cache[$pageUid])) {
            return $this->cache[$pageUid];
        }
        $empty = ['contentTypes' => [], 'fields' => []];
        try {
            $result = $this->discover($pageUid, $tables);
        } catch (\Throwable) {
            $this->failed[] = $pageUid;
            $result = $empty;
        }
        return $this->cache[$pageUid] = $result;
    }

    /**
     * @param list<string> $tables
     * @return array{contentTypes: array<string, string>, fields: array<string, array<string, string>>}
     */
    private function discover(int $pageUid, array $tables): array
    {
        $rootLine = BackendUtility::BEgetRootLine($pageUid, '', true);
        ksort($rootLine);
        try {
            $site = $this->siteFinder->getSiteByPageId($pageUid);
        } catch (SiteNotFoundException) {
            $site = new NullSite();
        }
        $tree = $this->tsConfigTreeBuilder->getPagesTsConfigTree($rootLine, $this->tokenizer);

        // Same as core PageTsConfigFactory: user TSconfig "page." overrides as last include
        $backendUser = $GLOBALS['BE_USER'] ?? null;
        if ($backendUser instanceof BackendUserAuthentication && $backendUser->getUserTsConfig() !== null) {
            $overrides = '';
            foreach ($backendUser->getUserTsConfig()->getUserTsConfigTree()->flatten() as $identifier => $value) {
                if (str_starts_with($identifier, 'page.')) {
                    $overrides .= substr($identifier, 5) . ' = ' . $value . chr(10);
                }
            }
            if ($overrides !== '') {
                $include = new TsConfigInclude();
                $include->setName('pageTsConfig-overrides-by-userTsConfig');
                $include->setLineStream($this->tokenizer->tokenize($overrides));
                $tree->addChild($include);
            }
        }

        $pageId = (int)($rootLine[array_key_last($rootLine)]['uid'] ?? 0);
        $conditionMatcher = GeneralUtility::makeInstance(IncludeTreeConditionMatcherVisitor::class);
        $conditionMatcher->initializeExpressionMatcherWithVariables([
            'fullRootLine' => $rootLine,
            'site' => $site,
            'page' => BackendUtility::getRecord('pages', $pageId) ?: [],
            'pageId' => $pageId,
        ]);
        /** @var IncludeTreeAstBuilderVisitor $astBuilder */
        $astBuilder = $this->container->get(IncludeTreeAstBuilderVisitor::class);
        $snapshots = new class ($astBuilder, $tables) implements IncludeTreeVisitorInterface {
            /** @var list<array{name: string, removed: list<string>, kept: list<string>|null, fields: array<string, list<string>>}> */
            public array $states = [];

            /** @param list<string> $tables */
            public function __construct(
                private readonly IncludeTreeAstBuilderVisitor $astBuilder,
                private readonly array $tables,
            ) {}

            public function visitBeforeChildren(IncludeInterface $include, int $currentDepth): void {}

            public function visit(IncludeInterface $include, int $currentDepth): void
            {
                // Depth 0: a top-level source (child of the root include) was completely processed
                if ($currentDepth === 0) {
                    $this->states[] = ['name' => $include->getName()] + $this->read($this->astBuilder->getAst());
                }
            }

            /** @return array{removed: list<string>, kept: list<string>|null, fields: array<string, list<string>>} */
            private function read(RootNode $ast): array
            {
                $flat = $ast->flatten();
                $list = static fn(?string $value): array => GeneralUtility::trimExplode(',', (string)$value, true);
                $fields = [];
                foreach ($this->tables as $table) {
                    $prefix = 'TCEFORM.' . $table . '.';
                    foreach ($flat as $identifier => $value) {
                        if (str_starts_with($identifier, $prefix) && str_ends_with($identifier, '.disabled') && (string)$value === '1'
                            && substr_count($identifier, '.') === 3
                        ) {
                            $fields[$table][] = substr($identifier, strlen($prefix), -strlen('.disabled'));
                        }
                    }
                }
                return [
                    'removed' => $list($flat['TCEFORM.tt_content.CType.removeItems'] ?? null),
                    'kept' => isset($flat['TCEFORM.tt_content.CType.keepItems']) ? $list($flat['TCEFORM.tt_content.CType.keepItems']) : null,
                    'fields' => $fields,
                ];
            }
        };

        // Leave out Gatekeeper's own block: only restrictions from other sources are of interest
        $filtered = new RootInclude();
        foreach ($tree->getNextChild() as $child) {
            if ($child->getName() !== self::OWN_BLOCK) {
                $filtered->addChild($child);
            }
        }
        (new ConditionVerdictAwareIncludeTreeTraverser())->traverse($filtered, [$conditionMatcher, $astBuilder, $snapshots]);

        $contentTypes = [];
        $fields = [];
        $previousRemoved = [];
        $previousKept = null;
        $previousFields = [];
        foreach ($snapshots->states as $state) {
            foreach ($state['removed'] as $cType) {
                if (!in_array($cType, $previousRemoved, true)) {
                    $contentTypes['remove:' . $cType] = $state['name'];
                }
            }
            foreach (array_diff($previousRemoved, $state['removed']) as $cType) {
                unset($contentTypes['remove:' . $cType]);
            }
            if ($state['kept'] !== $previousKept) {
                $contentTypes['keep'] = $state['name'];
                $contentTypes['keepList'] = implode(',', $state['kept'] ?? []);
                if ($state['kept'] === null) {
                    unset($contentTypes['keep'], $contentTypes['keepList']);
                }
            }
            foreach ($state['fields'] as $table => $tableFields) {
                foreach ($tableFields as $field) {
                    if (!in_array($field, $previousFields[$table] ?? [], true)) {
                        $fields[$table][$field] = $state['name'];
                    }
                }
            }
            foreach ($previousFields as $table => $tableFields) {
                foreach (array_diff($tableFields, $state['fields'][$table] ?? []) as $field) {
                    unset($fields[$table][$field]);
                }
            }
            $previousRemoved = $state['removed'];
            $previousKept = $state['kept'];
            $previousFields = $state['fields'];
        }

        $result = [];
        foreach ($contentTypes as $key => $name) {
            if (str_starts_with($key, 'remove:')) {
                $result[substr($key, 7)] = $name;
            }
        }
        // keepItems: every content type not kept is restricted by that source (removeItems wins if both apply)
        if (isset($contentTypes['keep'])) {
            $result['*keepItems'] = $contentTypes['keep'] . '|' . $contentTypes['keepList'];
        }
        return ['contentTypes' => $result, 'fields' => $fields];
    }
}
