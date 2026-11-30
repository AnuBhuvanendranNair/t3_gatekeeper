..  include:: /Includes.rst.txt

..  _known-problems:

==============
Known problems
==============

*   The integration into the new content element wizard and the analysis of
    PageTSconfig sources use core classes marked ``@internal``
    (``NewContentElementController``, TypoScript include tree). They are
    tested with TYPO3 13.4.36 and 14.3.12. Check the extension after TYPO3
    updates.
*   Workspaces are not tested.
*   Column restrictions that b13/container defines itself are not shown as
    locked in the module.
*   The backend module is available in English only.

Please report issues on
`GitHub <https://github.com/AnuBhuvanendranNair/t3_gatekeeper/issues>`__.
