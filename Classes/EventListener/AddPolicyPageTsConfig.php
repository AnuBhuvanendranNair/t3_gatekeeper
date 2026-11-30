<?php

declare(strict_types=1);

namespace AnuBit\Gatekeeper\EventListener;

use AnuBit\Gatekeeper\Configuration\PageTsConfigGenerator;
use AnuBit\Gatekeeper\Policy\PolicyRepository;
use AnuBit\Gatekeeper\Policy\PolicyResolver;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\TypoScript\IncludeTree\Event\ModifyLoadedPageTsConfigEvent;

/**
 * Resolves the policies of the rootline and appends the generated PageTSconfig.
 * Stored PageTSconfig is never touched.
 */
#[AsEventListener(identifier: 'gatekeeper/add-policy-page-tsconfig')]
final class AddPolicyPageTsConfig
{
    private const TSCONFIG_KEY = 'pagesTsConfig-t3_gatekeeper';

    public function __construct(
        private readonly PolicyRepository $policyRepository,
        private readonly PolicyResolver $policyResolver,
        private readonly PageTsConfigGenerator $pageTsConfigGenerator,
    ) {}

    public function __invoke(ModifyLoadedPageTsConfigEvent $event): void
    {
        // Rootline is ordered from root to the current page
        $pageUids = array_values(array_filter(array_map(
            static fn(array $page): int => (int)($page['uid'] ?? 0),
            $event->getRootLine()
        )));
        if ($pageUids === []) {
            return;
        }
        $policies = $this->policyRepository->findByPageUids($pageUids);
        if ($policies === []) {
            return;
        }
        $pageTsConfig = $this->pageTsConfigGenerator->generate(
            $this->policyResolver->resolve($policies, end($pageUids))
        );
        if ($pageTsConfig === '') {
            return;
        }
        $tsConfig = $event->getTsConfig();
        $tsConfig[self::TSCONFIG_KEY] = $pageTsConfig;
        $event->setTsConfig($tsConfig);
    }
}
