<?php

declare(strict_types=1);

namespace AnuBit\Gatekeeper\Discovery;

use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Controller\ContentElement\NewContentElementController;
use TYPO3\CMS\Backend\Controller\Event\ModifyNewContentElementWizardItemsEvent;
use TYPO3\CMS\Backend\Utility\BackendUtility;

/**
 * Groups content types like the "New Page Content" wizard of a page: TCA itemGroups merged with
 * mod.wizards.newContentElement (headers, elements, removeItems, before/after ordering) and modified by
 * listeners of ModifyNewContentElementWizardItemsEvent (without a column, like the wizard of the list module).
 *
 * Reuses the core wizard logic to stay identical to what editors see. The core class is internal,
 * so this needs a check on every TYPO3 major update.
 */
final class WizardGroupDiscovery extends NewContentElementController
{
    /** Marks the wizard event dispatched for the module, so policy listeners keep denied content types */
    public const REQUEST_ATTRIBUTE = 't3_gatekeeper.wizardGroupDiscovery';

    /**
     * Column passed to the wizard event: no backend layout uses it. Column based listeners (e.g. content_defender,
     * which casts a missing colPos to 0) then find no column configuration and keep all items.
     */
    private const NO_COLUMN = -2147483648;

    private const UNNAMED_GROUP_LABEL = 'LLL:EXT:t3_gatekeeper/Resources/Private/Language/locallang_mod.xlf:group.unnamed';

    private const OTHER_GROUP_LABEL = 'LLL:EXT:t3_gatekeeper/Resources/Private/Language/locallang_mod.xlf:group.notInWizard';

    private TcaDiscovery $tcaDiscovery;

    public function injectTcaDiscovery(TcaDiscovery $tcaDiscovery): void
    {
        $this->tcaDiscovery = $tcaDiscovery;
    }

    /**
     * Content types in their wizard groups, plus a trailing group for content types the wizard
     * does not offer on this page. The wizard may list a content type in several groups:
     * $unique keeps only its first occurrence (for forms with one input per content type).
     *
     * @return list<array{label: string, items: list<array{value: string, label: string}>}>
     */
    public function getContentTypeGroups(int $pageUid, bool $unique = true): array
    {
        $tcaLabels = [];
        foreach ($this->tcaDiscovery->getContentTypeGroups() as $group) {
            foreach ($group['items'] as $item) {
                $tcaLabels[$item['value']] = $item['label'];
            }
        }

        $this->id = $pageUid;
        $this->pageInfo = BackendUtility::getRecord('pages', $pageUid) ?? [];
        $request = $GLOBALS['TYPO3_REQUEST']->withAttribute(self::REQUEST_ATTRIBUTE, true);
        $groups = [];
        $groupKey = null;
        $seen = [];
        $wizardItems = $this->eventDispatcher->dispatch(new ModifyNewContentElementWizardItemsEvent(
            // TYPO3 v14 requires the request, v13 ignores the extra argument
            $this->getWizards($request), // @phpstan-ignore arguments.count (v13: no parameter)
            $this->pageInfo,
            self::NO_COLUMN,
            0,
            0,
            $request,
        ))->getWizardItems();
        foreach ($wizardItems as $key => $wizardItem) {
            if (isset($wizardItem['header'])) {
                $groupKey = $key;
                $groups[$groupKey] = ['label' => (string)$wizardItem['header'], 'items' => []];
                continue;
            }
            $defaultValues = (array)($wizardItem['defaultValues'] ?? []);
            $cType = (string)($defaultValues['CType'] ?? '');
            if ($groupKey === null || !isset($tcaLabels[$cType]) || isset($groups[$groupKey]['items'][$cType])
                || ($unique && isset($seen[$cType]))
            ) {
                continue;
            }
            // Plugin sub types share one CType: use its TCA label instead of the plugin title
            $label = count($defaultValues) > 1 ? $tcaLabels[$cType] : (string)($wizardItem['title'] ?? '');
            $groups[$groupKey]['items'][$cType] = ['value' => $cType, 'label' => $label !== '' ? $label : $tcaLabels[$cType]];
            $seen[$cType] = true;
        }

        $groups = array_values(array_filter(array_map(
            static function (array $group): array {
                $label = trim($group['label']);
                // A wizard group without header (core shows "-"), e.g. a group only named in another site's PageTSconfig
                return ['label' => $label !== '' && $label !== '-' ? $label : self::UNNAMED_GROUP_LABEL, 'items' => array_values($group['items'])];
            },
            $groups
        ), static fn(array $group): bool => $group['items'] !== []));
        $tcaLabels = array_diff_key($tcaLabels, $seen);
        if ($tcaLabels !== []) {
            $items = [];
            foreach ($tcaLabels as $value => $label) {
                $items[] = ['value' => (string)$value, 'label' => $label];
            }
            $groups[] = ['label' => self::OTHER_GROUP_LABEL, 'items' => $items];
        }
        return $groups;
    }

    /**
     * Keep content types removed by TCEFORM (project PageTSconfig or a policy):
     * the module has to show them to manage them.
     */
    protected function removeInvalidWizardItems(array $wizardItems): array
    {
        return $wizardItems;
    }

    /**
     * TYPO3 v14: keep content types restricted by backend layout column configuration
     * (allowedContentTypes / disallowedContentTypes). getWizards() applies it for colPos 0 when no
     * colPos is given; the module lists all content types. Not called on v13.
     */
    protected function removeWizardsByBackendLayoutColPosRestriction(array $wizardGroups, array $pageInfo, ?int $colPos, ServerRequestInterface $request): array
    {
        return $wizardGroups;
    }
}
