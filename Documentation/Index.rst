..  include:: /Includes.rst.txt

==========
Gatekeeper
==========

:Extension key:
    t3_gatekeeper

:Package name:
    anubit/gatekeeper

:Version:
    |release|

:Language:
    en

:Author:
    Anu Bhuvanendran Nair

:License:
    This document is published under the
    `Creative Commons BY 4.0 <https://creativecommons.org/licenses/by/4.0/>`__
    license.

:Rendered:
    |today|

----

Visual policy layer for the TYPO3 backend editing experience. Administrators
decide in one backend module which content types, fields and backend layout
columns editors get to see and use, per site and per page tree, without
writing PageTSconfig by hand.

----

..  card-grid::
    :columns: 1
    :columns-md: 2
    :gap: 4
    :class: pb-4
    :card-height: 100

    ..  card:: :ref:`Introduction <introduction>`

        What Gatekeeper does, what it does not do, and its features.

    ..  card:: :ref:`Installation <installation>`

        Requirements and installation with Composer.

    ..  card:: :ref:`Usage <usage>`

        Working with the backend module: site-wide settings and page
        policies.

    ..  card:: :ref:`Configuration <configuration>`

        Extension settings.

    ..  card:: :ref:`Command line <command-line>`

        Export and import policies as YAML (config as code).

    ..  card:: :ref:`How policies apply <behaviour>`

        Inheritance, enforcement and the generated PageTSconfig.

..  toctree::
    :maxdepth: 2
    :titlesonly:
    :hidden:

    Introduction/Index
    Installation/Index
    Usage/Index
    Configuration/Index
    CommandLine/Index
    Behaviour/Index
    Developer/Index
    KnownProblems/Index
