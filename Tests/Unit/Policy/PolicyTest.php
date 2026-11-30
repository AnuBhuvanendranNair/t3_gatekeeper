<?php

declare(strict_types=1);

namespace AnuBit\Gatekeeper\Tests\Unit\Policy;

use AnuBit\Gatekeeper\Policy\Policy;
use AnuBit\Gatekeeper\Policy\PolicyScope;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class PolicyTest extends TestCase
{
    #[Test]
    public function toConfigurationRoundTripsExplicitStatesOnly(): void
    {
        $configuration = [
            'contentTypes' => ['html' => 'deny', 'text' => 'allow', 'textpic' => 'inherit', 'bad value' => 'deny'],
            'fields' => ['pages' => ['author' => 'deny'], 'tt_content' => ['subheader' => 'inherit']],
            'backendLayouts' => ['pagets__default' => ['columns' => ['3' => ['text' => 'allow', 'image' => 'deny'], 'x' => ['text' => 'deny']]]],
        ];
        $policy = Policy::fromConfiguration(8, 'page', $configuration);

        self::assertSame(PolicyScope::Page, $policy->scope);
        self::assertSame(
            [
                'contentTypes' => ['html' => 'deny', 'text' => 'allow'],
                'fields' => ['pages' => ['author' => 'deny']],
                'backendLayouts' => ['pagets__default' => ['columns' => [3 => ['text' => 'allow', 'image' => 'deny']]]],
            ],
            $policy->toConfiguration()
        );
        self::assertSame($policy->toConfiguration(), Policy::fromConfiguration(8, 'page', $policy->toConfiguration())->toConfiguration());
    }
}
