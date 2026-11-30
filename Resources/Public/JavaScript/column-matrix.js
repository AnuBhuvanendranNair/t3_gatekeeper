import Modal from '@typo3/backend/modal.js';

/**
 * Backend layout columns of the site view.
 *
 * Each column holds a hidden store of buttons, one per content type: data-ag-cell="layout|colPos|CType",
 * aria-pressed="true|false" for the allowed state, or data-ag-stored for content types locked because they
 * are disabled site-wide. The column shows one summary chip per content type group (green/red/orange);
 * clicking a chip opens a modal with the content types of that group as tags. "Apply" writes the
 * modal state back to the store. On submit all denied cells are serialized into one hidden field,
 * so large layouts do not hit max_input_vars.
 *
 * Page view ("page mode"): buttons carry data-ag-state="inherit|allow|deny" plus data-ag-inherited="allow|deny"
 * (state resolved from the ancestors) and data-ag-source. Tags cycle Inherit -> Allow -> Deny. Content types
 * denied for the whole page carry data-ag-page-locked. On submit the own states (not "inherit") of the page's
 * backend layout are serialized into "columnStates".
 *
 * The modal is rendered by the top frame, so it only uses core classes (badge-*, Bootstrap utilities).
 */
const form = document.querySelector('form[data-ag-policy-form]');

if (form) {
  const labels = JSON.parse(form.dataset.agLabels || '{}');
  const isPageTag = (tag) => tag.hasAttribute('data-ag-state');
  const isLocked = (tag) => tag.hasAttribute('data-ag-stored') || tag.hasAttribute('data-ag-page-locked');
  const effectiveAllowed = (state, inherited) => (state === 'inherit' ? inherited === 'allow' : state === 'allow');
  const isAllowed = (tag) => {
    if (isLocked(tag)) {
      return false;
    }
    return isPageTag(tag)
      ? effectiveAllowed(tag.dataset.agState, tag.dataset.agInherited)
      : tag.getAttribute('aria-pressed') === 'true';
  };
  const nextState = { inherit: 'allow', allow: 'deny', deny: 'inherit' };

  const element = (tagName, className = '', text = '') => {
    const node = document.createElement(tagName);
    node.className = className;
    node.textContent = text;
    return node;
  };

  const updateSummary = (cell) => {
    cell.querySelectorAll('[data-ag-group]').forEach((chip) => {
      chip.dataset.agGroupLabel ??= chip.textContent.trim();
      const tags = [...cell.querySelectorAll(`[data-ag-group-store="${chip.dataset.agGroup}"] [data-ag-cell]`)];
      const denied = tags.filter((tag) => !isAllowed(tag)).map((tag) => tag.dataset.agLabel);
      const allowedCount = tags.length - denied.length;
      const state = denied.length === 0 ? 'all' : (allowedCount === 0 ? 'none' : 'mixed');
      chip.classList.remove('badge-success', 'badge-danger', 'badge-warning');
      chip.classList.add({ all: 'badge-success', none: 'badge-danger', mixed: 'badge-warning' }[state]);
      const hasOwnRules = tags.some((tag) => isPageTag(tag) && tag.dataset.agState !== 'inherit');
      chip.textContent = `${{ all: '✓', none: '✕', mixed: '◐' }[state]} ${chip.dataset.agGroupLabel} ${allowedCount}/${tags.length}${hasOwnRules ? ' ●' : ''}`;
      chip.title = (denied.length > 0 ? labels.deniedList.replace('%s', denied.join(', ')) : labels.noneDenied)
        + (hasOwnRules ? ` · ${labels.ownRules}` : '');
    });
  };

  const openEditor = (cell, groupKey) => {
    const store = cell.querySelector('[data-ag-store]');
    const content = element('div');
    const pageMode = store.querySelector('[data-ag-state]') !== null;
    content.append(element('p', 'text-body-secondary', pageMode ? labels.pageModalHelp : labels.modalHelp));
    const entries = [];

    store.querySelectorAll(`[data-ag-group-store="${groupKey}"]`).forEach((groupStore) => {
      const groupEntries = [];
      const section = element('section');
      const header = element('div', 'd-flex flex-wrap align-items-center gap-2 mb-2');
      const bulk = element('div', 'btn-group btn-group-sm ms-auto');
      const tagList = element('div', 'd-flex flex-wrap gap-2');

      groupStore.querySelectorAll('[data-ag-cell]').forEach((original) => {
        const tag = element('button', 'badge');
        tag.type = 'button';
        // CSSOM is allowed by the backend CSP, style attributes are not
        tag.style.border = '0';
        tag.style.cursor = 'pointer';
        tag.style.fontSize = '13px';
        tag.style.lineHeight = '1.4';
        tag.style.padding = '6px 12px';
        const entry = {
          original,
          locked: isLocked(original),
          allowed: isAllowed(original),
          state: original.dataset.agState ?? null,
          inherited: original.dataset.agInherited ?? 'allow',
        };
        entry.render = () => {
          if (entry.state !== null) {
            entry.allowed = effectiveAllowed(entry.state, entry.inherited);
          }
          const inheritedText = labels.inherited.replace('%s', `${entry.inherited === 'allow' ? '✓' : '✕'} ${original.dataset.agSource ?? ''}`);
          if (entry.locked) {
            tag.className = 'badge badge-default';
            tag.textContent = `\u{1F512} ${original.dataset.agLabel}`;
            tag.title = `${original.dataset.agValue} · ${original.hasAttribute('data-ag-layout-locked') ? labels.layoutLocked : (pageMode ? labels.pageLocked : labels.locked)}`;
          } else if (entry.state === 'inherit') {
            // Outlined: shows the inherited state, nothing stored on this page
            tag.className = 'badge';
            tag.style.background = 'transparent';
            tag.style.color = 'inherit';
            tag.style.border = `2px dashed ${entry.allowed ? 'var(--bs-success)' : 'var(--bs-danger)'}`;
            tag.textContent = `${entry.allowed ? '✓' : '✕'} ${original.dataset.agLabel}`;
            tag.title = `${original.dataset.agValue} · ${inheritedText}`;
          } else {
            tag.style.background = '';
            tag.style.color = '';
            tag.style.border = '0';
            tag.className = `badge ${entry.allowed ? 'badge-success' : 'badge-danger'}`;
            tag.textContent = `${entry.allowed ? '✓' : '✕'} ${original.dataset.agLabel}`;
            tag.title = original.dataset.agValue + (entry.state !== null ? ` · ${inheritedText}` : '');
          }
          tag.setAttribute('aria-pressed', entry.allowed ? 'true' : 'false');
        };
        if (entry.locked) {
          tag.disabled = true;
          tag.style.cursor = 'not-allowed';
        } else {
          tag.addEventListener('click', () => {
            if (entry.state !== null) {
              entry.state = nextState[entry.state];
            } else {
              entry.allowed = !entry.allowed;
            }
            entry.render();
          });
        }
        entry.render();
        entries.push(entry);
        groupEntries.push(entry);
        tagList.append(tag);
      });

      const bulkActions = pageMode
        ? [['inheritAll', 'inherit'], ['allowAll', 'allow'], ['denyAll', 'deny']]
        : [['allowAll', 'allow'], ['denyAll', 'deny']];
      bulkActions.forEach(([labelKey, state]) => {
        const button = element('button', 'btn btn-default', labels[labelKey]);
        button.type = 'button';
        button.addEventListener('click', () => {
          groupEntries.filter((entry) => !entry.locked).forEach((entry) => {
            if (entry.state !== null) {
              entry.state = state;
            } else {
              entry.allowed = state === 'allow';
            }
            entry.render();
          });
        });
        bulk.append(button);
      });
      header.append(bulk);
      section.append(header, tagList);
      content.append(section);
    });

    const groupLabel = store.querySelector(`[data-ag-group-store="${groupKey}"]`)?.dataset.agGroupLabel ?? '';
    Modal.advanced({
      title: `${store.dataset.agColumnTitle} · ${groupLabel}`,
      content,
      size: Modal.sizes?.default ?? 'default',
      buttons: [
        {
          text: labels.cancel,
          btnClass: 'btn-default',
          name: 'cancel',
          trigger: (event, currentModal) => currentModal.hideModal(),
        },
        {
          text: labels.apply,
          btnClass: 'btn-primary',
          name: 'apply',
          trigger: (event, currentModal) => {
            entries.filter((entry) => !entry.locked).forEach((entry) => {
              // The wizard may list a content type in several groups: keep all of its tags in sync
              cell.querySelectorAll(`[data-ag-cell="${CSS.escape(entry.original.dataset.agCell)}"]`).forEach((tag) => {
                if (entry.state !== null) {
                  tag.dataset.agState = entry.state;
                } else {
                  tag.setAttribute('aria-pressed', entry.allowed ? 'true' : 'false');
                }
              });
            });
            updateSummary(cell);
            currentModal.hideModal();
          },
        },
      ],
    });
  };

  form.querySelectorAll('.ag-layout-cell').forEach(updateSummary);

  form.addEventListener('click', (event) => {
    const chip = event.target.closest('[data-ag-group]');
    if (chip && !chip.disabled) {
      openEditor(chip.closest('.ag-layout-cell'), chip.dataset.agGroup);
    }
  });

  form.addEventListener('submit', () => {
    const denied = [];
    form.querySelectorAll('[data-ag-cell]:not([data-ag-state])').forEach((cell) => {
      const isDenied = isLocked(cell) ? cell.dataset.agStored === 'deny' : cell.getAttribute('aria-pressed') !== 'true';
      if (isDenied) {
        denied.push(cell.dataset.agCell.split('|'));
      }
    });
    const field = form.querySelector('[data-ag-columns-denied]');
    if (field) {
      field.name = 'columnsDenied';
      field.value = JSON.stringify(denied);
    }
    const statesField = form.querySelector('[data-ag-column-states]');
    if (statesField) {
      // A content type listed in several wizard groups has several (synced) tags: store it once
      const states = new Map();
      form.querySelectorAll('[data-ag-state]').forEach((tag) => {
        if (tag.dataset.agState !== 'inherit') {
          states.set(tag.dataset.agCell, [...tag.dataset.agCell.split('|'), tag.dataset.agState]);
        }
      });
      statesField.name = 'columnStates';
      statesField.value = JSON.stringify([...states.values()]);
      const layoutField = document.createElement('input');
      layoutField.type = 'hidden';
      layoutField.name = 'columnLayout';
      layoutField.value = statesField.dataset.agLayout;
      form.append(layoutField);
    }
  });
}

/**
 * Layout navigation groups (<details>): open the group of the active layout, also when a stored tab is
 * restored (data-store-last-tab) or a tab is shown programmatically.
 */
const openGroupOfActiveTab = () => {
  document.querySelectorAll('.ag-nav-group .nav-link.active').forEach((tab) => {
    tab.closest('details.ag-nav-group')?.setAttribute('open', 'open');
  });
};
document.addEventListener('shown.bs.tab', openGroupOfActiveTab);
document.addEventListener('typo3:tab:shown', openGroupOfActiveTab);
window.setTimeout(openGroupOfActiveTab, 0);
