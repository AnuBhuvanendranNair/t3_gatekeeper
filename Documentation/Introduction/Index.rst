..  include:: /Includes.rst.txt

..  _introduction:

============
Introduction
============

..  _what-it-does:

What does it do?
================

Gatekeeper lets administrators shape the editing interface for editors from a
single backend module. For a whole site or for a page tree they decide:

*   which **content types** editors can create,
*   which **fields** of pages and content elements editors see,
*   which content types are allowed in which **column of a backend layout**
    (including columns of `b13/container <https://extensions.typo3.org/extension/container>`__
    elements).

Gatekeeper turns these decisions into PageTSconfig at runtime and enforces
them in the new content element wizard, the editing form and the DataHandler.

..  figure:: /Images/ModuleSiteWide.jpg
    :alt: Gatekeeper backend module, site-wide view
    :class: with-shadow
    :zoom: lightbox

    The Gatekeeper module with the site-wide settings of a site

..  important::

    Gatekeeper simplifies the editing interface. It does **not** replace TYPO3
    access rights. Backend user and group permissions stay in place and are
    respected.

..  _features:

Features
========

Content types
    Enable or disable content types site-wide or for a page (tree). Disabled
    types are removed from the new content element wizard and the content type
    field.

Fields
    Hide fields of ``pages`` and ``tt_content``. Hidden fields stay hidden even
    if later TSconfig (user TSconfig, type specific ``TCEFORM``) enables them
    again.

Backend layout columns
    Allow or deny content types per column of every backend layout, including
    the columns of container elements.

Inheritance
    A policy applies to a page and its subpages, or to a single page. Each
    setting shows the state it inherits and where it comes from.

Enforcement
    Policies apply in the new content element wizard, in FormEngine (content
    type field) and in the DataHandler (create, change type, move, copy,
    localize). They apply to administrators as well. Existing content keeps its
    content type.

TYPO3 v14 column restrictions
    Content types a backend layout column does not allow
    (``allowedContentTypes`` / ``disallowedContentTypes`` or the
    content_defender syntax ``allowed.CType``) are shown as locked in the
    module.

Config as code
    Export and import all policies as YAML for deployments.

Transparency
    The module shows the PageTSconfig a policy produces, restrictions coming
    from other TSconfig sources, and which backend groups have access to a
    content type or field.
