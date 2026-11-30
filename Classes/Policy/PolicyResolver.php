<?php

declare(strict_types=1);

namespace AnuBit\Gatekeeper\Policy;

/**
 * Merges the policies of a rootline into the effective policy of one page.
 * Policies are applied from root to page; a more specific (deeper) policy
 * overrides a setting of an ancestor, settings it does not mention are inherited.
 */
final class PolicyResolver
{
    /**
     * @param list<Policy> $policies Ordered from root to the current page
     */
    public function resolve(array $policies, int $pageUid): EffectivePolicy
    {
        $contentTypes = [];
        $fields = [];
        $columns = [];
        foreach ($policies as $policy) {
            if (!$policy->appliesTo($pageUid)) {
                continue;
            }
            foreach ($policy->contentTypes as $cType => $state) {
                $contentTypes[$cType] = new EffectiveSetting($state, $policy->pageUid);
            }
            foreach ($policy->fields as $table => $tableFields) {
                foreach ($tableFields as $field => $state) {
                    $fields[$table][$field] = new EffectiveSetting($state, $policy->pageUid);
                }
            }
            foreach ($policy->columns as $layout => $layoutColumns) {
                foreach ($layoutColumns as $colPos => $states) {
                    foreach ($states as $cType => $state) {
                        $columns[$layout][$colPos][$cType] = new EffectiveSetting($state, $policy->pageUid);
                    }
                }
            }
        }
        return new EffectivePolicy($pageUid, $contentTypes, $fields, $columns);
    }
}
