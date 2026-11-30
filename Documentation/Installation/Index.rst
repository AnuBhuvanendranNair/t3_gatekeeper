..  include:: /Includes.rst.txt

..  _installation:

============
Installation
============

..  _requirements:

Requirements
============

*   TYPO3 13.4 LTS or 14.3
*   PHP 8.2 or higher
*   Any database supported by your TYPO3 version. Policies are stored as JSON
    text in a plain text column, so native JSON column support of the database
    is not needed.

..  _installation-composer:

Installation with Composer
==========================

..  code-block:: bash

    composer require anubit/gatekeeper
    vendor/bin/typo3 extension:setup -e t3_gatekeeper

The second command creates the database table ``tx_t3gatekeeper_policy``.

..  _installation-update:

Update
======

After every update run the database schema update and flush the caches:

..  code-block:: bash

    vendor/bin/typo3 extension:setup -e t3_gatekeeper
    vendor/bin/typo3 cache:flush

..  _installation-from-access-gate:

Upgrade from "Access Gate"
==========================

Gatekeeper was called "Access Gate" (``access_gate``, ``anubit/access-gate``)
before. To keep existing policies:

#.  Replace the package:

    ..  code-block:: bash

        composer remove anubit/access-gate
        composer require anubit/gatekeeper

#.  Rename the table **before** the schema update:

    ..  code-block:: sql

        RENAME TABLE tx_accessgate_policy TO tx_t3gatekeeper_policy;

#.  Run ``vendor/bin/typo3 extension:setup -e t3_gatekeeper`` and flush the
    caches.

#.  Move the extension settings from ``EXTENSIONS.access_gate`` to
    ``EXTENSIONS.t3_gatekeeper`` in :file:`config/system/settings.php`.

#.  The CLI commands are now ``gatekeeper:export`` and ``gatekeeper:import``,
    the backend module identifier is ``web_gatekeeper``.
