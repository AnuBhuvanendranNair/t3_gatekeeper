<?php

declare(strict_types=1);

namespace AnuBit\Gatekeeper\Configuration;

use AnuBit\Gatekeeper\Discovery\TcaDiscovery;
use AnuBit\Gatekeeper\Policy\EffectivePolicy;

/**
 * Denied fields are hidden via TCEFORM.<table>.<field>.disabled.
 * "Allow" produces no output, so fields hidden by project PageTSconfig stay hidden.
 */
final class FieldVisibilityConfigurationProvider implements PageTsConfigProviderInterface
{
    public function getPageTsConfig(EffectivePolicy $policy): array
    {
        $lines = [];
        foreach ($policy->getDeniedFields() as $table => $fields) {
            if (!isset(TcaDiscovery::PROTECTED_FIELDS[$table])) {
                continue;
            }
            foreach ($fields as $field) {
                if (!in_array($field, TcaDiscovery::PROTECTED_FIELDS[$table], true)) {
                    $lines[] = 'TCEFORM.' . $table . '.' . $field . '.disabled = 1';
                }
            }
        }
        return $lines;
    }
}
