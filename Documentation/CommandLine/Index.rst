..  include:: /Includes.rst.txt

..  _command-line:

============
Command line
============

Policies can be exported and imported as YAML, for example to keep them in
version control and deploy them with the project.

..  _command-export:

Export
======

..  code-block:: bash

    vendor/bin/typo3 gatekeeper:export [--file=policies.yaml]

Without ``--file`` the YAML is written to the standard output.

..  _command-import:

Import
======

..  code-block:: bash

    vendor/bin/typo3 gatekeeper:import policies.yaml [--dry-run] [--prune]

``--dry-run``
    Validate and report, change nothing.

``--prune``
    Delete policies of pages that are not listed in the file.

The import creates or replaces the policy of each listed page as a whole. It
writes through the DataHandler (record history and system log) and is all or
nothing: an invalid entry, for example an unknown or duplicate page, imports
nothing.

Unknown content types, fields, backend layouts and columns are dropped with a
message, like in the module.

The file is the source of truth: a disabled (hidden) policy is exported with
``hidden: true``, and a policy without it is imported as active.

..  note::

    The import is meant for trusted files of administrators and is available
    on the command line only.

..  _yaml-format:

File format
===========

..  code-block:: yaml
    :caption: policies.yaml

    policies:
      - page: 1
        title: 'Site-wide'
        scope: tree
        contentTypes:
          html: deny
          shortcut: deny
        fields:
          pages:
            author: deny
          tt_content:
            subheader: deny
        backendLayouts:
          pagets__default:
            columns:
              3:
                text: deny
          container__my_2cols_container:
            columns:
              201:
                textmedia: allow
      - page: 42
        title: 'Press area'
        scope: page
        hidden: true
        contentTypes:
          html: allow

``page``
    Uid of the page the policy is stored on. Required, unique in the file.

``title``
    Optional title.

``scope``
    ``tree`` (page and descendants, default) or ``page`` (this page only).

``hidden``
    Optional. ``true`` stores the policy disabled.

``contentTypes``
    Content type (``CType``) => ``allow`` | ``deny``.

``fields``
    Table (``pages`` or ``tt_content``) => field => ``allow`` (show) |
    ``deny`` (hide).

``backendLayouts``
    Combined backend layout identifier as stored in ``pages.backend_layout``
    (for example ``pagets__default``), or ``container__<CType>`` for container
    elements => ``columns`` => colPos => content type => ``allow`` | ``deny``.

Settings that are not listed inherit.
