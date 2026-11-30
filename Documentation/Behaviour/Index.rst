..  include:: /Includes.rst.txt

..  _behaviour:

==================
How policies apply
==================

..  _behaviour-inheritance:

Inheritance
===========

The effective setting of a page is resolved along its rootline, from the site
root down to the page. The nearest explicit setting (:guilabel:`Allow` or
:guilabel:`Deny`) wins; :guilabel:`Inherit` passes the setting from above
through. Policies with scope :guilabel:`This page only` are ignored for
subpages.

Page rules and column rules are separate:

*   A page-wide :guilabel:`Allow` lifts a page-wide :guilabel:`Deny` of an
    ancestor, but not a column deny. To allow a content type in a column
    again, set the column rule of that page to :guilabel:`Allow`.
*   A page-wide :guilabel:`Deny` always wins over a column
    :guilabel:`Allow`.

..  _behaviour-enforcement:

Enforcement
===========

Policies are applied in three places:

New content element wizard
    Denied content types are not offered, per page and per column.

Editing form (FormEngine)
    Denied content types are removed from the content type field; hidden
    fields are not shown. A record that already has a denied content type
    keeps it, so it stays editable.

DataHandler
    Creating, copying, moving and localizing content elements and changing
    their content type or column is blocked when the content type is denied
    at the target. This also applies to content created together with a new
    page in the same request, to page copies, to administrators and, by
    default, to CLI runs (see :ref:`configuration`).

Denied actions are not executed. They are reported as DataHandler errors:
as flash message in the Page and List module and as entry in the system log.

..  _behaviour-existing-content:

Existing content
================

Records are only checked when they are created, copied, moved or localized,
or when their content type or column changes. Content that existed before a
policy was saved keeps its content type and can still be edited.

..  _behaviour-tsconfig:

Generated PageTSconfig
======================

Gatekeeper adds the block ``pagesTsConfig-t3_gatekeeper`` to the PageTSconfig
of every page with an effective policy, for example:

..  code-block:: typoscript

    TCEFORM.tt_content.CType.removeItems := addToList(html,form_formframework)
    TCEFORM.pages.author.disabled = 1
    TCEFORM.tt_content.subheader.disabled = 1

Fields hidden by a policy stay hidden even if later TSconfig (user TSconfig,
type specific ``TCEFORM``) enables them again.

..  _behaviour-not-security:

Not a security layer
====================

Gatekeeper controls what editors see and create. It does not grant or revoke
access rights. Use backend user and group permissions for access control; the
module shows the group access lists of content types and exclude fields for
information.
