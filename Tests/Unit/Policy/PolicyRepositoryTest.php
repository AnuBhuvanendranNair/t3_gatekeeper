<?php

declare(strict_types=1);

namespace AnuBit\Gatekeeper\Tests\Unit\Policy;

use AnuBit\Gatekeeper\Policy\PolicyRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class PolicyRepositoryTest extends TestCase
{
    private const CONFIGURATION = [
        'contentTypes' => ['html' => 'deny'],
        'fields' => ['tt_content' => ['subheader' => 'deny']],
        'backendLayouts' => ['pagets__default' => ['columns' => [0 => ['shortcut' => 'deny']]]],
    ];

    #[Test]
    public function encodedConfigurationIsPlainJsonString(): void
    {
        $encoded = PolicyRepository::encode(['contentTypes' => ['text' => 'allow'], 'title' => 'Über/uns']);

        self::assertSame('{"contentTypes":{"text":"allow"},"title":"Über/uns"}', $encoded);
    }

    #[Test]
    public function encodeAndDecodeRoundTrip(): void
    {
        self::assertSame(self::CONFIGURATION, PolicyRepository::decode(PolicyRepository::encode(self::CONFIGURATION)));
    }

    #[Test]
    public function decodeAcceptsArrayFromJsonColumn(): void
    {
        self::assertSame(self::CONFIGURATION, PolicyRepository::decode(self::CONFIGURATION));
    }

    #[Test]
    public function decodeUnwrapsDoubleEncodedJson(): void
    {
        // String written into a column the database still reports as JSON: the driver encodes it again
        $doubleEncoded = json_encode(PolicyRepository::encode(self::CONFIGURATION), JSON_THROW_ON_ERROR);

        self::assertSame(self::CONFIGURATION, PolicyRepository::decode($doubleEncoded));
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function invalidValues(): array
    {
        return [
            'null' => [null],
            'empty string' => [''],
            'invalid json' => ['{"contentTypes":'],
            'json scalar' => ['42'],
        ];
    }

    #[Test]
    #[DataProvider('invalidValues')]
    public function decodeReturnsEmptyConfigurationForInvalidValues(mixed $value): void
    {
        self::assertSame([], PolicyRepository::decode($value));
    }
}
