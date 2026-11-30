..  include:: /Includes.rst.txt

..  _developer:

================
For developers
================

..  _developer-tsconfig-provider:

Adding a PageTSconfig provider
==============================

The generated PageTSconfig is built by providers, one per policy feature. Add
your own by implementing
:php:`AnuBit\Gatekeeper\Configuration\PageTsConfigProviderInterface`. With
autoconfiguration enabled the service tag
``t3_gatekeeper.page_tsconfig_provider`` is added automatically.

..  code-block:: php
    :caption: EXT:my_sitepackage/Classes/Gatekeeper/MyProvider.php

    <?php

    declare(strict_types=1);

    namespace MyVendor\MySitepackage\Gatekeeper;

    use AnuBit\Gatekeeper\Configuration\PageTsConfigProviderInterface;
    use AnuBit\Gatekeeper\Policy\EffectivePolicy;

    final class MyProvider implements PageTsConfigProviderInterface
    {
        public function getPageTsConfig(EffectivePolicy $policy): array
        {
            if ($policy->getDeniedContentTypes() === []) {
                return [];
            }
            // Example: also hide the header layout field wherever a policy denies content types
            return ['TCEFORM.tt_content.header_layout.disabled = 1'];
        }
    }

..  _developer-storage:

Storage
=======

Policies are records of table ``tx_t3gatekeeper_policy`` on the page they
belong to. The field ``configuration`` holds the settings as JSON text.
Change policies through the module or the :ref:`import command <command-line>`
so that validation, record history and caches are handled.

..  _developer-tests:

Running the tests
=================

..  code-block:: bash

    composer install
    vendor/bin/phpunit -c phpunit.xml.dist
    vendor/bin/phpstan analyse -c phpstan.neon
