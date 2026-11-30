<?php

declare(strict_types=1);

namespace AnuBit\Gatekeeper\Policy;

/**
 * Result of resolving all policies of a rootline for one page.
 */
final class EffectivePolicy
{
    /**
     * @param array<string, EffectiveSetting> $contentTypes CType => setting
     * @param array<string, array<string, EffectiveSetting>> $fields table => field => setting
     * @param array<string, array<int, array<string, EffectiveSetting>>> $columns backend layout => colPos => CType => setting
     */
    public function __construct(
        public readonly int $pageUid,
        public readonly array $contentTypes = [],
        public readonly array $fields = [],
        public readonly array $columns = [],
    ) {}

    public function isDeniedInColumn(string $layout, int $colPos, string $cType): bool
    {
        return ($this->columns[$layout][$colPos][$cType] ?? null)?->state === PolicyState::Deny;
    }

    /**
     * @return list<string>
     */
    public function getDeniedContentTypes(): array
    {
        return array_keys(array_filter(
            $this->contentTypes,
            static fn(EffectiveSetting $setting): bool => $setting->state === PolicyState::Deny
        ));
    }

    /**
     * @return array<string, list<string>> table => fields
     */
    public function getDeniedFields(): array
    {
        $denied = [];
        foreach ($this->fields as $table => $tableFields) {
            foreach ($tableFields as $field => $setting) {
                if ($setting->state === PolicyState::Deny) {
                    $denied[$table][] = $field;
                }
            }
        }
        return $denied;
    }
}
