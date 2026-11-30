<?php

declare(strict_types=1);

namespace AnuBit\Gatekeeper\Tests\Unit\Configuration;

use AnuBit\Gatekeeper\Configuration\ContentTypeConfigurationProvider;
use AnuBit\Gatekeeper\Configuration\FieldVisibilityConfigurationProvider;
use AnuBit\Gatekeeper\Configuration\PageTsConfigGenerator;
use AnuBit\Gatekeeper\Policy\Policy;
use AnuBit\Gatekeeper\Policy\PolicyResolver;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class PageTsConfigGeneratorTest extends TestCase
{
    private PageTsConfigGenerator $subject;

    protected function setUp(): void
    {
        $this->subject = new PageTsConfigGenerator([
            new ContentTypeConfigurationProvider(),
            new FieldVisibilityConfigurationProvider(),
        ]);
    }

    /**
     * @param array<string, mixed> $configuration
     */
    private function generate(array $configuration): string
    {
        $policy = Policy::fromConfiguration(1, 'tree', $configuration);
        return $this->subject->generate((new PolicyResolver())->resolve([$policy], 1));
    }

    #[Test]
    public function generatesPageTsConfigForDeniedSettings(): void
    {
        $expected = implode("\n", [
            'TCEFORM.tt_content.CType.removeItems := addToList(html,div)',
            'TCEFORM.pages.author.disabled = 1',
            'TCEFORM.tt_content.subheader.disabled = 1',
        ]);

        self::assertSame($expected, $this->generate([
            'contentTypes' => ['html' => 'deny', 'div' => 'deny', 'text' => 'allow'],
            'fields' => ['pages' => ['author' => 'deny', 'subtitle' => 'allow'], 'tt_content' => ['subheader' => 'deny']],
        ]));
    }

    #[Test]
    public function protectedFieldsAndUnsupportedTablesAreNeverHidden(): void
    {
        self::assertSame('', $this->generate([
            'fields' => [
                'pages' => ['title' => 'deny', 'doktype' => 'deny'],
                'tt_content' => ['CType' => 'deny', 'colPos' => 'deny'],
                'be_users' => ['username' => 'deny'],
            ],
        ]));
    }

    #[Test]
    public function emptyPolicyGeneratesNothing(): void
    {
        self::assertSame('', $this->generate([]));
    }
}
