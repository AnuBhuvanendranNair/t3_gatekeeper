<?php

declare(strict_types=1);

namespace AnuBit\Gatekeeper\Policy;

/**
 * Resolved state of one setting plus the page whose policy set it.
 */
final class EffectiveSetting
{
    public function __construct(
        public readonly PolicyState $state,
        public readonly int $sourcePageUid,
    ) {}
}
