<?php

declare(strict_types=1);

namespace AnuBit\Gatekeeper\Hooks;

use AnuBit\Gatekeeper\Policy\ColumnRestriction;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\SysLog\Action\Database as SystemLogDatabaseAction;
use TYPO3\CMS\Core\SysLog\Error as SystemLogErrorClassification;

/**
 * DataHandler hooks: content elements with a content type denied by policies (for the target page or
 * column) are not created, changed, moved or copied there. Applies to admins as well. Existing records are only checked when
 * their CType or colPos changes, so legacy content stays editable.
 */
#[Autoconfigure(public: true)]
final class EnforceColumnRestrictions
{
    private const TABLE = 'tt_content';
    private const LL = 'LLL:EXT:t3_gatekeeper/Resources/Private/Language/locallang_db.xlf:';

    public function __construct(
        private readonly ColumnRestriction $columnRestriction,
        private readonly ExtensionConfiguration $extensionConfiguration,
    ) {}

    /**
     * Extension setting "enforceOnCli" (default on): CLI runs (scheduler, imports, deployments) can be exempted.
     */
    private function isEnforced(): bool
    {
        if (!Environment::isCli()) {
            return true;
        }
        try {
            return (bool)$this->extensionConfiguration->get('t3_gatekeeper', 'enforceOnCli');
        } catch (\Throwable) {
            // Setting not written yet: keep the safe default
            return true;
        }
    }

    public function processDatamap_beforeStart(DataHandler $dataHandler): void
    {
        if (!$this->isEnforced()) {
            return;
        }
        foreach ($dataHandler->datamap[self::TABLE] ?? [] as $id => $fields) {
            if (!is_array($fields)) { // @phpstan-ignore function.alreadyNarrowedType (datamap can come from request data)
                continue;
            }
            $isNew = !is_numeric($id);
            if (!$isNew && !isset($fields['CType']) && !isset($fields['colPos'])) {
                continue;
            }
            $record = $isNew ? null : BackendUtility::getRecord(self::TABLE, (int)$id, '*');
            if (!$isNew && $record === null) {
                continue;
            }
            if ($isNew && isset($fields['pid']) && !is_numeric($fields['pid'])) {
                // Page created in the same run ("NEW..." placeholder): check against the page it will become
                $cType = (string)($fields['CType'] ?? $GLOBALS['TCA'][self::TABLE]['columns']['CType']['config']['default'] ?? '');
                $colPos = (int)($fields['colPos'] ?? 0);
                $newPage = $this->resolveNewPage($dataHandler, (string)$fields['pid']);
                if ($newPage === null || $this->columnRestriction->isDeniedOnNewPage($newPage['pages'], $newPage['parent'], $colPos, $cType)) {
                    unset($dataHandler->datamap[self::TABLE][$id]);
                    $this->logDenied($dataHandler, 0, SystemLogDatabaseAction::INSERT, $cType, $colPos, $newPage['parent'] ?? 0);
                }
                continue;
            }
            if ($isNew) {
                [$pid, $colPos] = $this->resolveTarget((int)($fields['pid'] ?? 0), isset($fields['colPos']) ? (int)$fields['colPos'] : null);
                $cType = (string)($fields['CType'] ?? $GLOBALS['TCA'][self::TABLE]['columns']['CType']['config']['default'] ?? '');
                $containerUid = (int)($fields['tx_container_parent'] ?? 0);
            } else {
                $pid = (int)$record['pid'];
                $colPos = (int)($fields['colPos'] ?? $record['colPos']);
                $cType = (string)($fields['CType'] ?? $record['CType']);
                $containerUid = (int)($fields['tx_container_parent'] ?? $record['tx_container_parent'] ?? 0);
                // FormEngine always submits CType and colPos: only an actual change is checked,
                // so existing records stay editable
                if ($cType === (string)$record['CType'] && $colPos === (int)$record['colPos']
                    && $containerUid === (int)($record['tx_container_parent'] ?? 0)
                ) {
                    continue;
                }
            }
            if ($this->columnRestriction->isDenied($pid, $colPos, $cType, $containerUid)) {
                unset($dataHandler->datamap[self::TABLE][$id]);
                $this->logDenied($dataHandler, $isNew ? 0 : (int)$id, $isNew ? SystemLogDatabaseAction::INSERT : SystemLogDatabaseAction::UPDATE, $cType, $colPos, $pid);
            }
        }
    }

    public function processCmdmap_beforeStart(DataHandler $dataHandler): void
    {
        if (!$this->isEnforced()) {
            return;
        }
        foreach ($dataHandler->cmdmap[self::TABLE] ?? [] as $uid => $commands) {
            foreach ((array)$commands as $command => $value) {
                if ($command !== 'move' && $command !== 'copy') {
                    continue;
                }
                $record = BackendUtility::getRecord(self::TABLE, (int)$uid, '*');
                if ($record === null) {
                    continue;
                }
                // Page module drag & drop and paste send ['action' => 'paste', 'target' => ..., 'update' => [...]]
                $target = is_array($value) ? (int)($value['target'] ?? 0) : (int)$value;
                $updateColPos = is_array($value) && isset($value['update']['colPos']) ? (int)$value['update']['colPos'] : null;
                [$pid, $colPos] = $this->resolveTarget($target, $updateColPos, (int)$record['colPos']);
                $cType = (string)($value['update']['CType'] ?? $record['CType']);
                // b13/container: drag & drop into a container column sends update.tx_container_parent
                $containerUid = $this->resolveContainer($value, $target, $record);
                // Reordering inside the same page and column is no change of place or content type
                if ($command === 'move' && $pid === (int)$record['pid'] && $colPos === (int)$record['colPos'] && $cType === (string)$record['CType']
                    && $containerUid === (int)($record['tx_container_parent'] ?? 0)
                ) {
                    continue;
                }
                if ($this->columnRestriction->isDenied($pid, $colPos, $cType, $containerUid)) {
                    unset($dataHandler->cmdmap[self::TABLE][$uid][$command]);
                    $this->logDenied($dataHandler, (int)$uid, $command === 'move' ? SystemLogDatabaseAction::MOVE : SystemLogDatabaseAction::INSERT, $cType, $colPos, $pid);
                }
            }
        }
    }

    /**
     * Placeholder pid of a page created in the same run: the new page record(s), nearest first, and the first
     * existing page above them. Null if the placeholder cannot be resolved from the datamap (then denied).
     *
     * @return array{pages: list<array<string, mixed>>, parent: int}|null
     */
    private function resolveNewPage(DataHandler $dataHandler, string $placeholder): ?array
    {
        $pages = [];
        $pid = $placeholder;
        // A new page can be placed in another new page: follow the chain (bounded)
        for ($depth = 0; $depth < 20 && !is_numeric($pid); $depth++) {
            $page = $dataHandler->datamap['pages'][$pid] ?? null;
            if (!is_array($page) || !isset($page['pid'])) {
                return null;
            }
            $pages[] = $page + ['uid' => 0, 'backend_layout' => '', 'backend_layout_next_level' => ''];
            $pid = $page['pid'];
        }
        if (!is_numeric($pid)) {
            return null;
        }
        $parent = (int)$pid;
        if ($parent < 0) {
            // Negative pid: the new page is placed after that page, so it gets that page's parent
            $parent = (int)(BackendUtility::getRecord('pages', abs($parent), 'pid')['pid'] ?? 0);
        }
        return ['pages' => $pages, 'parent' => $parent];
    }

    /**
     * A negative target means "after this record": page and (unless given) column come from that record.
     *
     * @return array{0: int, 1: int} [pid, colPos]
     */
    private function resolveTarget(int $target, ?int $colPos, int $fallbackColPos = 0): array
    {
        if ($target >= 0) {
            return [$target, $colPos ?? $fallbackColPos];
        }
        $after = BackendUtility::getRecord(self::TABLE, abs($target), 'pid,colPos');
        return [(int)($after['pid'] ?? 0), $colPos ?? (int)($after['colPos'] ?? $fallbackColPos)];
    }

    /**
     * Target container of a move/copy: explicit update value, else the container of the element it is placed after,
     * else the element's own container if it stays on the same page (a move to another page leaves the container).
     *
     * @param array<string, mixed> $record
     */
    private function resolveContainer(mixed $value, int $target, array $record): int
    {
        if (is_array($value) && isset($value['update']['tx_container_parent'])) {
            return (int)$value['update']['tx_container_parent'];
        }
        if ($target < 0) {
            return (int)(BackendUtility::getRecord(self::TABLE, abs($target), 'tx_container_parent')['tx_container_parent'] ?? 0);
        }
        return 0;
    }

    private function logDenied(DataHandler $dataHandler, int $uid, int $action, string $cType, int $colPos, int $pid): void
    {
        $isPageDenial = $this->columnRestriction->isDeniedOnPage($pid, $cType);
        $message = ($GLOBALS['LANG'] ?? null) instanceof LanguageService
            ? (string)$GLOBALS['LANG']->sL(self::LL . ($isPageDenial ? 'error.pageDenied' : 'error.columnDenied'))
            : '';
        $message = $message ?: ($isPageDenial
            ? 'Content type "%1$s" is not allowed on page %3$d (Gatekeeper policy).'
            : 'Content type "%s" is not allowed in column %d on page %d (Gatekeeper policy).');
        $dataHandler->log(self::TABLE, $uid, $action, null, SystemLogErrorClassification::USER_ERROR, sprintf($message, $cType, $colPos, $pid), null, [], $pid);
    }
}
