<?php

declare(strict_types=1);

namespace AnuBit\Gatekeeper\Policy;

use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\HiddenRestriction;

final class PolicyRepository
{
    private const TABLE = 'tx_t3gatekeeper_policy';

    public function __construct(
        private readonly ConnectionPool $connectionPool,
    ) {}

    /**
     * One policy per page (lowest uid wins if several exist), returned in the order of $pageUids.
     *
     * @param list<int> $pageUids Ordered from root to the current page
     * @return list<Policy>
     */
    public function findByPageUids(array $pageUids): array
    {
        if ($pageUids === []) {
            return [];
        }
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::TABLE);
        $rows = $queryBuilder
            ->select('uid', 'pid', 'scope', 'configuration')
            ->from(self::TABLE)
            ->where($queryBuilder->expr()->in(
                'pid',
                $queryBuilder->createNamedParameter($pageUids, Connection::PARAM_INT_ARRAY)
            ))
            ->orderBy('uid')
            ->executeQuery()
            ->fetchAllAssociative();

        $rowsByPage = [];
        foreach ($rows as $row) {
            $rowsByPage[(int)$row['pid']] ??= $row;
        }

        $policies = [];
        foreach ($pageUids as $pageUid) {
            if (!isset($rowsByPage[$pageUid])) {
                continue;
            }
            $row = $rowsByPage[$pageUid];
            $policies[] = Policy::fromConfiguration($pageUid, (string)$row['scope'], self::decode($row['configuration']));
        }
        return $policies;
    }

    /**
     * All policy records (one per page) with title, ordered by page.
     *
     * @return list<array{uid: int, pid: int, title: string, hidden: bool, policy: Policy}>
     */
    public function findAllRecords(): array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::TABLE);
        // Hidden (disabled) policies are records too: export them and update them instead of creating duplicates
        $queryBuilder->getRestrictions()->removeByType(HiddenRestriction::class);
        $rows = $queryBuilder
            ->select('uid', 'pid', 'title', 'scope', 'configuration', 'hidden')
            ->from(self::TABLE)
            ->orderBy('pid')
            ->addOrderBy('uid')
            ->executeQuery()
            ->fetchAllAssociative();
        $records = [];
        foreach ($rows as $row) {
            $pageUid = (int)$row['pid'];
            $records[$pageUid] ??= [
                'uid' => (int)$row['uid'],
                'pid' => $pageUid,
                'title' => (string)$row['title'],
                'hidden' => (bool)$row['hidden'],
                'policy' => Policy::fromConfiguration($pageUid, (string)$row['scope'], self::decode($row['configuration'])),
            ];
        }
        return array_values($records);
    }

    /**
     * All policies (one per page), ordered by page.
     *
     * @return list<Policy>
     */
    public function findAll(): array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::TABLE);
        $rows = $queryBuilder
            ->select('uid', 'pid', 'scope', 'configuration')
            ->from(self::TABLE)
            ->orderBy('pid')
            ->addOrderBy('uid')
            ->executeQuery()
            ->fetchAllAssociative();
        $policies = [];
        foreach ($rows as $row) {
            $pageUid = (int)$row['pid'];
            $policies[$pageUid] ??= Policy::fromConfiguration($pageUid, (string)$row['scope'], self::decode($row['configuration']));
        }
        return array_values($policies);
    }

    /**
     * @return array{uid: int, title: string, scope: string, configuration: array<string, mixed>, tstamp: int, hidden: bool}|null
     */
    public function findRecordByPageUid(int $pageUid): ?array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::TABLE);
        $queryBuilder->getRestrictions()->removeByType(HiddenRestriction::class);
        $row = $queryBuilder
            ->select('uid', 'title', 'scope', 'configuration', 'tstamp', 'hidden')
            ->from(self::TABLE)
            ->where($queryBuilder->expr()->eq(
                'pid',
                $queryBuilder->createNamedParameter($pageUid, Connection::PARAM_INT)
            ))
            ->orderBy('uid')
            ->setMaxResults(1)
            ->executeQuery()
            ->fetchAssociative();
        if ($row === false) {
            return null;
        }
        return [
            'uid' => (int)$row['uid'],
            'title' => (string)$row['title'],
            'scope' => (string)$row['scope'],
            'configuration' => self::decode($row['configuration']),
            'tstamp' => (int)$row['tstamp'],
            'hidden' => (bool)$row['hidden'],
        ];
    }

    /**
     * Policy configuration as stored in the database: JSON encoded by the extension, so the value is a plain
     * string for every database (no dependency on JSON column type detection).
     *
     * @param array<string, mixed> $configuration
     */
    public static function encode(array $configuration): string
    {
        return json_encode($configuration, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * Stored policy configuration as array: JSON string (current format), array (column reported as JSON by the
     * database) or a JSON string encoded twice (string written before the schema update changed the column).
     *
     * @return array<string, mixed>
     */
    public static function decode(mixed $configuration): array
    {
        if (is_array($configuration)) {
            return $configuration;
        }
        $decoded = json_decode((string)$configuration, true);
        // Written as string into a column the database still reports as JSON (before the schema update): encoded twice
        if (is_string($decoded)) {
            $decoded = json_decode($decoded, true);
        }
        return is_array($decoded) ? $decoded : [];
    }
}
