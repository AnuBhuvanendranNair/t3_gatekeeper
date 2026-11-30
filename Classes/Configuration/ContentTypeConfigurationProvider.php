<?php

declare(strict_types=1);

namespace AnuBit\Gatekeeper\Configuration;

use AnuBit\Gatekeeper\Policy\EffectivePolicy;

/**
 * Denied content types are removed from the CType select and, by core, from the new content element wizard.
 * addToList() keeps removeItems set by project PageTSconfig.
 */
final class ContentTypeConfigurationProvider implements PageTsConfigProviderInterface
{
    public function getPageTsConfig(EffectivePolicy $policy): array
    {
        $denied = $policy->getDeniedContentTypes();
        if ($denied === []) {
            return [];
        }
        return ['TCEFORM.tt_content.CType.removeItems := addToList(' . implode(',', $denied) . ')'];
    }
}
