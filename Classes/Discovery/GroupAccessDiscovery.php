<?php

declare(strict_types=1);

namespace AnuBit\Gatekeeper\Discovery;

use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Backend group access lists (informational, the module itself is admin only):
 * which groups allow a content type (CType authMode "explicitAllow": explicit_allowdeny "tt_content:CType:<value>")
 * and which groups may edit an exclude field (non_exclude_fields "<table>:<field>").
 * Rights of subgroups are included. Only enabled groups are considered.
 */
final class GroupAccessDiscovery
{
    /** @var array<int, array{title: string, allowdeny: list<string>, nonExclude: list<string>, subgroups: list<int>}>|null */
    private ?array $groups = null;

    public function __construct(
        private readonly ConnectionPool $connectionPool,
    ) {}

    public function hasGroups(): bool
    {
        return $this->getGroups() !== [];
    }

    /**
     * @return list<string> Titles of the groups whose users may use the content type
     */
    public function getGroupsAllowingContentType(string $cType): array
    {
        return $this->filterGroups(static fn(array $rights): bool => in_array('tt_content:CType:' . $cType, $rights['allowdeny'], true));
    }

    /**
     * @return list<string>|null Titles of the groups that may edit the field; null if the field is no exclude field
     */
    public function getGroupsAllowingField(string $table, string $field): ?array
    {
        if (!($GLOBALS['TCA'][$table]['columns'][$field]['exclude'] ?? false)) {
            return null;
        }
        return $this->filterGroups(static fn(array $rights): bool => in_array($table . ':' . $field, $rights['nonExclude'], true));
    }

    /**
     * @param callable(array{allowdeny: list<string>, nonExclude: list<string>}): bool $test
     * @return list<string>
     */
    private function filterGroups(callable $test): array
    {
        $titles = [];
        foreach (array_keys($this->getGroups()) as $uid) {
            if ($test($this->collectRights($uid))) {
                $titles[] = $this->getGroups()[$uid]['title'];
            }
        }
        return $titles;
    }

    /**
     * @param list<int> $visited
     * @return array{allowdeny: list<string>, nonExclude: list<string>}
     */
    private function collectRights(int $uid, array $visited = []): array
    {
        $group = $this->getGroups()[$uid] ?? null;
        if ($group === null || in_array($uid, $visited, true)) {
            return ['allowdeny' => [], 'nonExclude' => []];
        }
        $visited[] = $uid;
        $rights = ['allowdeny' => $group['allowdeny'], 'nonExclude' => $group['nonExclude']];
        foreach ($group['subgroups'] as $subgroup) {
            $subRights = $this->collectRights($subgroup, $visited);
            $rights['allowdeny'] = array_merge($rights['allowdeny'], $subRights['allowdeny']);
            $rights['nonExclude'] = array_merge($rights['nonExclude'], $subRights['nonExclude']);
        }
        return $rights;
    }

    /**
     * @return array<int, array{title: string, allowdeny: list<string>, nonExclude: list<string>, subgroups: list<int>}>
     */
    private function getGroups(): array
    {
        if ($this->groups === null) {
            $this->groups = [];
            $rows = $this->connectionPool->getQueryBuilderForTable('be_groups')
                ->select('uid', 'title', 'explicit_allowdeny', 'non_exclude_fields', 'subgroup')
                ->from('be_groups')
                ->orderBy('title')
                ->executeQuery()
                ->fetchAllAssociative();
            foreach ($rows as $row) {
                $this->groups[(int)$row['uid']] = [
                    'title' => (string)$row['title'],
                    'allowdeny' => GeneralUtility::trimExplode(',', (string)$row['explicit_allowdeny'], true),
                    'nonExclude' => GeneralUtility::trimExplode(',', (string)$row['non_exclude_fields'], true),
                    'subgroups' => GeneralUtility::intExplode(',', (string)$row['subgroup'], true),
                ];
            }
        }
        return $this->groups;
    }
}
