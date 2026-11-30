<?php

declare(strict_types=1);

namespace AnuBit\Gatekeeper\Policy;

/**
 * Policy stored on one page. Only explicit Allow/Deny settings are kept;
 * Inherit, unknown states and invalid identifiers are dropped while parsing.
 */
final class Policy
{
    private const IDENTIFIER_PATTERN = '/^[A-Za-z0-9_-]+$/';

    /**
     * @param array<string, PolicyState> $contentTypes CType => state
     * @param array<string, array<string, PolicyState>> $fields table => field => state
     * @param array<string, array<int, array<string, PolicyState>>> $columns backend layout => colPos => CType => state
     */
    public function __construct(
        public readonly int $pageUid,
        public readonly PolicyScope $scope,
        public readonly array $contentTypes = [],
        public readonly array $fields = [],
        public readonly array $columns = [],
    ) {}

    /**
     * @param array<string, mixed> $configuration Decoded JSON of tx_t3gatekeeper_policy.configuration
     */
    public static function fromConfiguration(int $pageUid, string $scope, array $configuration): self
    {
        $fields = [];
        foreach ((array)($configuration['fields'] ?? []) as $table => $tableFields) {
            if (is_string($table) && is_array($tableFields)) {
                $fields[$table] = self::parseStates($tableFields);
            }
        }
        $columns = [];
        foreach ((array)($configuration['backendLayouts'] ?? []) as $layout => $layoutConfiguration) {
            if (!is_string($layout) || !preg_match(self::IDENTIFIER_PATTERN, $layout) || !is_array($layoutConfiguration)) {
                continue;
            }
            foreach ((array)($layoutConfiguration['columns'] ?? []) as $colPos => $states) {
                if (is_array($states) && preg_match('/^-?\d+$/', (string)$colPos)) {
                    $columns[$layout][(int)$colPos] = self::parseStates($states);
                }
            }
            $columns[$layout] = array_filter($columns[$layout] ?? []);
        }
        return new self(
            $pageUid,
            PolicyScope::tryFrom($scope) ?? PolicyScope::Tree,
            self::parseStates((array)($configuration['contentTypes'] ?? [])),
            array_filter($fields),
            array_filter($columns),
        );
    }

    /**
     * @param array<mixed> $states
     * @return array<string, PolicyState>
     */
    private static function parseStates(array $states): array
    {
        $parsed = [];
        foreach ($states as $identifier => $value) {
            $state = is_string($value) ? PolicyState::tryFrom($value) : null;
            if ($state === null || $state === PolicyState::Inherit) {
                continue;
            }
            if (!is_string($identifier) || !preg_match(self::IDENTIFIER_PATTERN, $identifier)) {
                continue;
            }
            $parsed[$identifier] = $state;
        }
        return $parsed;
    }

    /**
     * Stored JSON structure (only explicit allow/deny).
     *
     * @return array{contentTypes: array<string, string>, fields: array<string, array<string, string>>, backendLayouts: array<string, array{columns: array<int, array<string, string>>}>}
     */
    public function toConfiguration(): array
    {
        $values = static fn(array $states): array => array_map(static fn(PolicyState $state): string => $state->value, $states);
        $backendLayouts = [];
        foreach ($this->columns as $layout => $layoutColumns) {
            foreach ($layoutColumns as $colPos => $states) {
                $backendLayouts[$layout]['columns'][$colPos] = $values($states);
            }
        }
        return [
            'contentTypes' => $values($this->contentTypes),
            'fields' => array_map($values, $this->fields),
            'backendLayouts' => $backendLayouts,
        ];
    }

    public function appliesTo(int $pageUid): bool
    {
        return $this->scope === PolicyScope::Tree || $this->pageUid === $pageUid;
    }
}
