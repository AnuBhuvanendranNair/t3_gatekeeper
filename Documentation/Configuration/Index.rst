..  include:: /Includes.rst.txt

..  _configuration:

=============
Configuration
=============

..  _extension-configuration:

Extension configuration
=======================

Open :guilabel:`Extension Configuration` in the :guilabel:`Settings` module and
select ``t3_gatekeeper``, or set the value in :file:`config/system/settings.php`.

..  confval:: enforceOnCli
    :name: extconf-enforceOnCli
    :type: boolean
    :default: 1
    :Path: $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['t3_gatekeeper']['enforceOnCli']

    Policies also block content types in CLI runs such as scheduler tasks,
    imports and deployment commands. Switch it off to let CLI runs create and
    move any content type.

    ..  code-block:: php
        :caption: config/system/settings.php

        'EXTENSIONS' => [
            't3_gatekeeper' => [
                'enforceOnCli' => '0',
            ],
        ],
