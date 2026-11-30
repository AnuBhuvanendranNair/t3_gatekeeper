<?php

declare(strict_types=1);

namespace AnuBit\Gatekeeper\Configuration;

use AnuBit\Gatekeeper\Policy\EffectivePolicy;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Translates one policy feature of the effective policy into PageTSconfig.
 */
#[AutoconfigureTag(self::TAG)]
interface PageTsConfigProviderInterface
{
    public const TAG = 't3_gatekeeper.page_tsconfig_provider';

    /**
     * @return list<string> PageTSconfig lines, empty if the feature has nothing to restrict
     */
    public function getPageTsConfig(EffectivePolicy $policy): array;
}
