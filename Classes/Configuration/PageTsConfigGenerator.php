<?php

declare(strict_types=1);

namespace AnuBit\Gatekeeper\Configuration;

use AnuBit\Gatekeeper\Policy\EffectivePolicy;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

final class PageTsConfigGenerator
{
    /**
     * @param iterable<PageTsConfigProviderInterface> $providers
     */
    public function __construct(
        #[AutowireIterator(PageTsConfigProviderInterface::TAG)]
        private readonly iterable $providers,
    ) {}

    public function generate(EffectivePolicy $policy): string
    {
        $lines = [];
        foreach ($this->providers as $provider) {
            array_push($lines, ...$provider->getPageTsConfig($policy));
        }
        return implode("\n", $lines);
    }
}
