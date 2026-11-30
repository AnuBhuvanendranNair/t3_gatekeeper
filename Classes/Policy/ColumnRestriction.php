<?php

declare(strict_types=1);

namespace AnuBit\Gatekeeper\Policy;

use AnuBit\Gatekeeper\Integration\ContainerAdapter;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use AnuBit\Gatekeeper\Discovery\BackendLayoutDiscovery;

/**
 * Answers which content types are denied on a page and in a column of a page: content types denied
 * by the effective policy (site-wide or page tree) plus the column rules for the page's backend layout.
 * Used by the new content element wizard, FormEngine and DataHandler, so policies are enforced
 * independent of PageTSconfig (which user TSconfig may override) and for admins as well.
 */
final class ColumnRestriction
{
    /** @var array<int, EffectivePolicy|null> */
    private array $policies = [];

    /** @var array<string, list<string>> "pageUid:colPos" => denied CTypes */
    private array $cache = [];

    public function __construct(
        private readonly BackendLayoutDiscovery $backendLayoutDiscovery,
        private readonly PolicyRepository $policyRepository,
        private readonly PolicyResolver $policyResolver,
        private readonly ContainerAdapter $containerAdapter,
    ) {}

    /**
     * @param int|null $colPos Null: only content types denied for the whole page
     * @param int $containerUid Parent container (b13/container): colPos is a column of that container
     * @return list<string>
     */
    public function getDeniedContentTypes(int $pageUid, ?int $colPos, int $containerUid = 0): array
    {
        $effective = $this->getEffectivePolicy($pageUid);
        if ($effective === null) {
            return [];
        }
        $cacheKey = $pageUid . ':' . ($colPos ?? '-') . ':' . $containerUid;
        if (isset($this->cache[$cacheKey])) {
            return $this->cache[$cacheKey];
        }
        $layout = match (true) {
            $colPos === null => false,
            $containerUid > 0 => $this->containerAdapter->getLayoutForParent($containerUid) ?? false,
            default => $this->backendLayoutDiscovery->getSelectedLayoutIdentifier($pageUid),
        };
        return $this->cache[$cacheKey] = $this->collectDenied($effective, $layout, $colPos);
    }

    /**
     * Content element on a page that does not exist yet (page and content created in the same DataHandler run):
     * the new page has no own policy, so the page tree policies of its existing parent apply, with the
     * backend layout the new page will get.
     *
     * @param list<array<string, mixed>> $newPages Records of the new page(s), the page itself first, then its new parents
     * @param int $parentUid First existing page in the rootline of the new page(s)
     */
    public function isDeniedOnNewPage(array $newPages, int $parentUid, int $colPos, string $cType): bool
    {
        if ($cType === '' || $parentUid <= 0) {
            return false;
        }
        $rootLine = BackendUtility::BEgetRootLine($parentUid, '', true);
        $pageUids = array_values(array_filter(array_map(static fn(array $page): int => (int)($page['uid'] ?? 0), $rootLine)));
        $policies = $this->policyRepository->findByPageUids($pageUids);
        if ($policies === []) {
            return false;
        }
        // No existing page uid: policies with scope "page" (of the parent) do not apply, "tree" policies do
        $effective = $this->policyResolver->resolve($policies, -1);
        $layout = $this->backendLayoutDiscovery->getLayoutIdentifierForNewPage($newPages, $parentUid);
        return in_array($cType, $this->collectDenied($effective, $layout, $colPos), true);
    }

    /**
     * Content types denied for the whole page plus the column rules of the given backend layout.
     *
     * @return list<string>
     */
    private function collectDenied(EffectivePolicy $effective, string|false $layout, ?int $colPos): array
    {
        $denied = $effective->getDeniedContentTypes();
        if ($colPos !== null && $layout !== false && $layout !== '') {
            // Core returns "0" for its default layout, which the default data provider lists as "default"
            $layout = $layout === '0' ? 'default' : $layout;
            foreach ($effective->columns[$layout][$colPos] ?? [] as $cType => $setting) {
                if ($setting->state === PolicyState::Deny) {
                    $denied[] = (string)$cType;
                }
            }
        }
        return array_values(array_unique($denied));
    }

    public function isDenied(int $pageUid, int $colPos, string $cType, int $containerUid = 0): bool
    {
        return $cType !== '' && in_array($cType, $this->getDeniedContentTypes($pageUid, $colPos, $containerUid), true);
    }

    public function isDeniedOnPage(int $pageUid, string $cType): bool
    {
        return $cType !== '' && in_array($cType, $this->getDeniedContentTypes($pageUid, null), true);
    }

    /**
     * Fields hidden by the effective policy of a page.
     *
     * @return array<string, list<string>> table => fields
     */
    public function getDeniedFields(int $pageUid): array
    {
        return $this->getEffectivePolicy($pageUid)?->getDeniedFields() ?? [];
    }

    private function getEffectivePolicy(int $pageUid): ?EffectivePolicy
    {
        if ($pageUid <= 0) {
            return null;
        }
        if (!array_key_exists($pageUid, $this->policies)) {
            $rootLine = BackendUtility::BEgetRootLine($pageUid, '', true);
            ksort($rootLine);
            $pageUids = array_values(array_filter(array_map(static fn(array $page): int => (int)($page['uid'] ?? 0), $rootLine)));
            $policies = $this->policyRepository->findByPageUids($pageUids);
            $this->policies[$pageUid] = $policies === [] ? null : $this->policyResolver->resolve($policies, $pageUid);
        }
        return $this->policies[$pageUid];
    }
}
