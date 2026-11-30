<?php

declare(strict_types=1);

namespace AnuBit\Gatekeeper\Tests\Unit\Policy;

use AnuBit\Gatekeeper\Policy\Policy;
use AnuBit\Gatekeeper\Policy\PolicyResolver;
use AnuBit\Gatekeeper\Policy\PolicyState;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class PolicyResolverTest extends TestCase
{
    private PolicyResolver $subject;

    protected function setUp(): void
    {
        $this->subject = new PolicyResolver();
    }

    #[Test]
    public function descendantInheritsAncestorPolicy(): void
    {
        $root = Policy::fromConfiguration(1, 'tree', ['contentTypes' => ['html' => 'deny']]);

        $effective = $this->subject->resolve([$root], 10);

        self::assertSame(['html'], $effective->getDeniedContentTypes());
        self::assertSame(1, $effective->contentTypes['html']->sourcePageUid);
    }

    #[Test]
    public function deeperPolicyOverridesAncestorSetting(): void
    {
        $root = Policy::fromConfiguration(1, 'tree', ['contentTypes' => ['html' => 'deny', 'form' => 'deny']]);
        $news = Policy::fromConfiguration(5, 'tree', ['contentTypes' => ['html' => 'allow']]);

        $effective = $this->subject->resolve([$root, $news], 10);

        self::assertSame(['form'], $effective->getDeniedContentTypes());
        self::assertSame(PolicyState::Allow, $effective->contentTypes['html']->state);
        self::assertSame(5, $effective->contentTypes['html']->sourcePageUid);
        self::assertSame(1, $effective->contentTypes['form']->sourcePageUid);
    }

    #[Test]
    public function inheritStateKeepsAncestorSetting(): void
    {
        $root = Policy::fromConfiguration(1, 'tree', ['fields' => ['pages' => ['author' => 'deny']]]);
        $news = Policy::fromConfiguration(5, 'tree', ['fields' => ['pages' => ['author' => 'inherit']]]);

        $effective = $this->subject->resolve([$root, $news], 5);

        self::assertSame(['pages' => ['author']], $effective->getDeniedFields());
        self::assertSame(1, $effective->fields['pages']['author']->sourcePageUid);
    }

    #[Test]
    public function pageScopedPolicyDoesNotApplyToDescendants(): void
    {
        $news = Policy::fromConfiguration(5, 'page', ['contentTypes' => ['html' => 'deny']]);

        self::assertSame(['html'], $this->subject->resolve([$news], 5)->getDeniedContentTypes());
        self::assertSame([], $this->subject->resolve([$news], 10)->getDeniedContentTypes());
    }

    #[Test]
    public function columnRulesAreInheritedAndOverridden(): void
    {
        $root = Policy::fromConfiguration(1, 'tree', ['backendLayouts' => ['pagets__default' => ['columns' => [
            '0' => ['form' => 'deny'],
            '2' => ['form' => 'deny', 'image' => 'deny'],
            'x' => ['text' => 'deny'],
        ]]]]);
        $news = Policy::fromConfiguration(5, 'tree', ['backendLayouts' => ['pagets__default' => ['columns' => [
            '0' => ['form' => 'allow'],
        ]]]]);

        $effective = $this->subject->resolve([$root, $news], 10);

        self::assertFalse($effective->isDeniedInColumn('pagets__default', 0, 'form'));
        self::assertTrue($effective->isDeniedInColumn('pagets__default', 2, 'form'));
        self::assertTrue($effective->isDeniedInColumn('pagets__default', 2, 'image'));
        self::assertFalse($effective->isDeniedInColumn('pagets__default', 2, 'text'));
        self::assertSame(1, $effective->columns['pagets__default'][2]['form']->sourcePageUid);
        self::assertArrayNotHasKey('x', $root->columns['pagets__default']);
    }

    #[Test]
    public function invalidStatesAndIdentifiersAreIgnored(): void
    {
        $policy = Policy::fromConfiguration(1, 'unknown', [
            'contentTypes' => ['html' => 'nope', 'bad id' => 'deny', 'x}' => 'deny', 'form' => 'deny', 0 => 'deny'],
            'fields' => ['pages' => 'not-an-array', 'tt_content' => ['subheader' => 'deny']],
        ]);

        $effective = $this->subject->resolve([$policy], 1);

        self::assertSame(['form'], $effective->getDeniedContentTypes());
        self::assertSame(['tt_content' => ['subheader']], $effective->getDeniedFields());
    }
}
