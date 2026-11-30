..  include:: /Includes.rst.txt

..  _usage:

=====
Usage
=====

Open :guilabel:`Web > Gatekeeper` (TYPO3 v14: :guilabel:`Content > Gatekeeper`)
and select a page in the page tree. The module is available to administrators
only.

The module has two views; switch between them at the top of the module.

..  _usage-site-wide:

Site-wide view
==============

Defaults for the whole site. They are stored as the policy of the site root
page. The view has three tabs:

:guilabel:`Backend layouts & content types`
    *   :guilabel:`All content types`: enable or disable content types for the
        whole site.
    *   One entry per backend layout and per container element, grouped in
        the collapsible sections :guilabel:`Backend layouts` and
        :guilabel:`Containers`. Each column shows its content type groups:
        green = all allowed, red = all denied, orange = mixed. Click a group to
        allow or deny single content types in that column.
    *   Grey content types are disabled site-wide or not allowed in this
        column by the backend layout itself (TYPO3 v14).

:guilabel:`Page fields (pages)` and :guilabel:`Content fields (tt_content)`
    Show or hide fields for editors. Required fields cannot be hidden.

..  figure:: /Images/ModuleColumnRules.jpg
    :alt: Column rules of a backend layout with content type groups per column
    :class: with-shadow
    :zoom: lightbox

    Column rules: content type groups per column of the backend layout "3 Columns"

..  figure:: /Images/ModuleColumnDialog.png
    :alt: Dialog to allow or deny single content types of a group in one column
    :class: with-shadow
    :zoom: lightbox

    Click a group to allow (green) or deny (red) single content types in that column

..  figure:: /Images/ModuleFields.jpg
    :alt: Page fields tab with switches to show or hide fields
    :class: with-shadow
    :zoom: lightbox

    Show or hide page fields, grouped by the tabs of the editing form

The view also lists the pages below the site root that have their own policy.

..  _usage-page:

Page view
=========

Overrides for one page, or for a page and its subpages.

:guilabel:`Policy title`
    Free text to recognise the policy, for example in the List module.

:guilabel:`Scope`
    *   :guilabel:`This page and descendants`: the policy applies to the page
        and all its subpages.
    *   :guilabel:`This page only`: the policy applies to this page only.

Each content type, field and column rule can be set to:

=========  ============================================================
State      Meaning
=========  ============================================================
Inherit    Use the setting of the nearest policy above (or the site-wide
           setting). This is the default.
Allow      Allow the content type, or show the field, on this page.
Deny       Deny the content type, or hide the field, on this page.
=========  ============================================================

The columns :guilabel:`Effective` and :guilabel:`Source` show the resulting
state and where it comes from: this page, an inherited policy, project
PageTSconfig or the TYPO3 default.

..  figure:: /Images/ModulePageView.jpg
    :alt: Page view with policy title, scope and content type settings
    :class: with-shadow
    :zoom: lightbox

    Page view: own policy of a page with title and scope

..  figure:: /Images/ModulePageStates.png
    :alt: Content types with Inherit, Allow and Deny and the effective state
    :class: with-shadow
    :zoom: lightbox

    Each setting shows its own state, the effective state and where it comes from

Click :guilabel:`Save policy` to store the changes. Saving on a page without
own policy creates one.

..  _usage-preview:

Generated PageTSconfig
======================

The tab :guilabel:`Generated PageTSconfig` shows the block
``pagesTsConfig-t3_gatekeeper`` that Gatekeeper adds at runtime to the
PageTSconfig of the page, based on the saved policies. It is loaded after site
and page TSconfig and before user TSconfig.

..  figure:: /Images/ModuleGeneratedTsConfig.jpg
    :alt: Generated PageTSconfig of a page policy
    :class: with-shadow
    :zoom: lightbox

    PageTSconfig generated from the policy of a page

..  _usage-disable:

Disabling a policy
==================

Policies are stored as records of type :guilabel:`Gatekeeper policy` on their
page. To switch a policy off temporarily, hide the record in the List module.
A hidden policy does not apply; the module shows a notice for it. The
configuration field of the record is read only, change policies in the module
or with the :ref:`import command <command-line>`.
