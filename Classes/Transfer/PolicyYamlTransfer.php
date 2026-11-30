<?php

declare(strict_types=1);

namespace AnuBit\Gatekeeper\Transfer;

use AnuBit\Gatekeeper\Discovery\BackendLayoutDiscovery;
use AnuBit\Gatekeeper\Discovery\TcaDiscovery;
use AnuBit\Gatekeeper\Policy\Policy;
use AnuBit\Gatekeeper\Policy\PolicyRepository;
use Symfony\Component\Yaml\Yaml;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Config-as-code: policies as YAML for deployments.
 *
 * Format:
 *   policies:
 *     - page: 3
 *       title: 'Site-wide'
 *       scope: tree            # tree | page
 *       contentTypes: { html: deny }
 *       fields: { pages: { author: deny } }
 *       backendLayouts: { pagets__default: { columns: { 3: { text: deny } } } }
 *
 * Import writes through DataHandler (history, log), all or nothing: any error (unknown page, duplicate page)
 * aborts the import. A page's policy is created or replaced as a whole;
 * policies of pages missing in the file are kept unless $prune is set. Unknown content types and fields
 * (not in TCA) are dropped with a warning, like the module does.
 */
final class PolicyYamlTransfer
{
    private const TABLE = 'tx_t3gatekeeper_policy';

    public function __construct(
        private readonly PolicyRepository $policyRepository,
        private readonly TcaDiscovery $tcaDiscovery,
        private readonly BackendLayoutDiscovery $backendLayoutDiscovery,
    ) {}

    public function export(): string
    {
        $policies = [];
        foreach ($this->policyRepository->findAllRecords() as $record) {
            $configuration = $record['policy']->toConfiguration();
            $policies[] = array_filter([
                'page' => $record['pid'],
                'title' => $record['title'],
                'scope' => $record['policy']->scope->value,
                'hidden' => $record['hidden'] ?: [],
                'contentTypes' => $configuration['contentTypes'],
                'fields' => $configuration['fields'],
                'backendLayouts' => $configuration['backendLayouts'],
            ], static fn(mixed $value): bool => $value !== []);
        }
        return "# Gatekeeper policies, exported " . date('Y-m-d H:i') . "\n"
            . Yaml::dump(['policies' => $policies], 8, 2);
    }

    /**
     * @return array{messages: list<string>, errors: int}
     */
    public function import(string $yaml, bool $dryRun, bool $prune): array
    {
        $messages = [];
        $errors = 0;
        $data = Yaml::parse($yaml);
        if (!is_array($data) || !is_array($data['policies'] ?? null)) {
            return ['messages' => ['Invalid file: a top-level "policies" list is required.'], 'errors' => 1];
        }
        $existing = [];
        foreach ($this->policyRepository->findAllRecords() as $record) {
            $existing[$record['pid']] = $record;
        }
        $contentTypes = array_flip($this->tcaDiscovery->getContentTypes());
        $datamap = [];
        $cmdmap = [];
        $seen = [];
        foreach ($data['policies'] as $index => $entry) {
            $pageUid = (int)($entry['page'] ?? 0);
            if (!is_array($entry) || $pageUid <= 0 || BackendUtility::getRecord('pages', $pageUid, 'uid') === null) {
                $messages[] = sprintf('Entry %d: page "%s" does not exist, skipped.', $index, (string)($entry['page'] ?? ''));
                $errors++;
                continue;
            }
            if (isset($seen[$pageUid])) {
                $messages[] = sprintf('Entry %d: page %d listed twice, skipped.', $index, $pageUid);
                $errors++;
                continue;
            }
            $seen[$pageUid] = true;
            $configuration = Policy::fromConfiguration($pageUid, (string)($entry['scope'] ?? 'tree'), $entry)->toConfiguration();
            foreach (array_keys($configuration['contentTypes']) as $cType) {
                if (!isset($contentTypes[$cType])) {
                    unset($configuration['contentTypes'][$cType]);
                    $messages[] = sprintf('Page %d: unknown content type "%s" dropped.', $pageUid, $cType);
                }
            }
            foreach ($configuration['fields'] as $table => $fields) {
                $known = in_array($table, TcaDiscovery::TABLES, true) ? $this->tcaDiscovery->getFields($table) : [];
                foreach (array_keys($fields) as $field) {
                    if (!isset($known[$field])) {
                        unset($configuration['fields'][$table][$field]);
                        $messages[] = sprintf('Page %d: unknown or protected field "%s.%s" dropped.', $pageUid, $table, $field);
                    }
                }
            }
            // Backend layouts and columns available for this page (incl. b13/container elements), like the module
            $knownColumns = [];
            foreach ($this->backendLayoutDiscovery->getBackendLayouts($pageUid) as $knownLayout) {
                $knownColumns[$knownLayout['identifier']] = $knownLayout['columns'];
            }
            foreach ($configuration['backendLayouts'] as $layout => $layoutConfiguration) {
                if (!isset($knownColumns[$layout])) {
                    unset($configuration['backendLayouts'][$layout]);
                    $messages[] = sprintf('Page %d: unknown backend layout "%s" dropped.', $pageUid, $layout);
                    continue;
                }
                foreach ($layoutConfiguration['columns'] as $colPos => $states) {
                    if (!isset($knownColumns[$layout][$colPos])) {
                        unset($configuration['backendLayouts'][$layout]['columns'][$colPos]);
                        $messages[] = sprintf('Page %d: unknown column %d in backend layout "%s" dropped.', $pageUid, $colPos, $layout);
                        continue;
                    }
                    foreach (array_keys($states) as $cType) {
                        if (!isset($contentTypes[$cType])) {
                            unset($configuration['backendLayouts'][$layout]['columns'][$colPos][$cType]);
                            $messages[] = sprintf('Page %d: unknown content type "%s" in %s colPos %d dropped.', $pageUid, $cType, $layout, $colPos);
                        }
                    }
                }
            }
            $values = [
                'title' => (string)($entry['title'] ?? '') ?: (string)(BackendUtility::getRecord('pages', $pageUid, 'title')['title'] ?? ''),
                'scope' => Policy::fromConfiguration($pageUid, (string)($entry['scope'] ?? 'tree'), [])->scope->value,
                'configuration' => PolicyRepository::encode($configuration),
                // The file is the source of truth: a policy without "hidden: true" is active
                'hidden' => empty($entry['hidden']) ? 0 : 1,
            ];
            if (isset($existing[$pageUid])) {
                $datamap[self::TABLE][$existing[$pageUid]['uid']] = $values;
                $messages[] = sprintf('Page %d: policy %d updated.', $pageUid, $existing[$pageUid]['uid']);
            } else {
                $datamap[self::TABLE]['NEW' . $pageUid] = $values + ['pid' => $pageUid];
                $messages[] = sprintf('Page %d: policy created.', $pageUid);
            }
        }
        if ($prune) {
            foreach ($existing as $pageUid => $record) {
                if (!isset($seen[$pageUid])) {
                    $cmdmap[self::TABLE][$record['uid']]['delete'] = 1;
                    $messages[] = sprintf('Page %d: policy %d deleted (not in file).', $pageUid, $record['uid']);
                }
            }
        }
        if ($errors > 0 && !$dryRun) {
            // All or nothing: a deployment must not end with a partially applied file
            $messages[] = 'Nothing imported because of the errors above.';
            return ['messages' => $messages, 'errors' => $errors];
        }
        if ($dryRun || ($datamap === [] && $cmdmap === [])) {
            return ['messages' => $messages, 'errors' => $errors];
        }
        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start($datamap, $cmdmap);
        $dataHandler->process_datamap();
        $dataHandler->process_cmdmap();
        foreach ($dataHandler->errorLog as $error) {
            $messages[] = 'DataHandler: ' . $error;
            $errors++;
        }
        return ['messages' => $messages, 'errors' => $errors];
    }
}
