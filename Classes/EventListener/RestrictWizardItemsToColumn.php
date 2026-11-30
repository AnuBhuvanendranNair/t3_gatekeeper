<?php

declare(strict_types=1);

namespace AnuBit\Gatekeeper\EventListener;

use AnuBit\Gatekeeper\Discovery\WizardGroupDiscovery;
use AnuBit\Gatekeeper\Policy\ColumnRestriction;
use TYPO3\CMS\Backend\Controller\Event\ModifyNewContentElementWizardItemsEvent;
use TYPO3\CMS\Core\Attribute\AsEventListener;

/**
 * Removes content types denied by policies (for the page and for the target column) from the new content element wizard.
 */
#[AsEventListener(identifier: 'gatekeeper/restrict-wizard-items-to-column')]
final class RestrictWizardItemsToColumn
{
    public function __construct(
        private readonly ColumnRestriction $columnRestriction,
    ) {}

    public function __invoke(ModifyNewContentElementWizardItemsEvent $event): void
    {
        if ($event->getRequest()->getAttribute(WizardGroupDiscovery::REQUEST_ATTRIBUTE) === true) {
            return;
        }
        // Without a column (list module) only the content types denied for the whole page are removed
        // b13/container: the wizard of a container column is opened with tx_container_parent
        $containerUid = (int)($event->getRequest()->getQueryParams()['tx_container_parent'] ?? 0);
        $denied = $this->columnRestriction->getDeniedContentTypes((int)($event->getPageInfo()['uid'] ?? 0), $event->getColPos(), $containerUid);
        if ($denied === []) {
            return;
        }
        foreach ($event->getWizardItems() as $identifier => $item) {
            $cType = $item['defaultValues']['CType'] ?? null;
            if (is_string($cType) && in_array($cType, $denied, true)) {
                $event->removeWizardItem((string)$identifier);
            }
        }
    }
}
