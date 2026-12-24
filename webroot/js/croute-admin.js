/*!
 * Croute menu editor (MIT).
 * Tree: drag & drop with SortableJS; after each move the tree is reloaded,
 * so positions and buttons stay right. Item form: shows the fields of the
 * chosen type and data source.
 */
(() => {
  'use strict';

  const initTree = (tree) => {
    if (typeof Sortable === 'undefined') {
      return;
    }
    const url = tree.dataset.moveUrl;
    const token = tree.dataset.csrfToken;

    const reload = () => fetch(window.location.href, { credentials: 'same-origin' })
      .then((response) => response.text())
      .then((html) => {
        const fresh = new DOMParser().parseFromString(html, 'text/html').querySelector('[data-croute-tree]');
        if (!fresh) {
          window.location.reload();
          return;
        }
        tree.replaceWith(fresh);
        initTree(fresh);
      });

    tree.querySelectorAll('.croute-tree-list').forEach((list) => {
      Sortable.create(list, {
        group: 'croute',
        handle: '.croute-handle',
        animation: 150,
        fallbackOnBody: true,
        swapThreshold: 0.65,
        emptyInsertThreshold: 10,
        ghostClass: 'croute-ghost',
        onEnd: (event) => {
          if (event.from === event.to && event.oldIndex === event.newIndex) {
            return;
          }
          const body = new FormData();
          body.append('parent_id', event.to.dataset.parent || '');
          body.append('position', String(event.newIndex));
          tree.classList.add('croute-busy');
          fetch(url.replace('__ID__', event.item.dataset.id), {
            method: 'POST',
            body,
            credentials: 'same-origin',
            headers: {
              'X-CSRF-Token': token,
              'X-Requested-With': 'XMLHttpRequest',
              Accept: 'application/json',
            },
          })
            .then((response) => {
              if (!response.ok) {
                throw new Error(String(response.status));
              }
              return reload();
            })
            .catch(() => {
              window.alert(tree.dataset.error);
              window.location.reload();
            });
        },
      });
    });
  };

  // Shows the fieldsets of the selected value, disables the others so
  // they are not submitted.
  const initSwitch = (select, attribute) => {
    const form = select.form;
    const update = () => {
      form.querySelectorAll(`[${attribute}]`).forEach((fieldset) => {
        const show = fieldset.getAttribute(attribute).split(' ').includes(select.value);
        fieldset.hidden = !show;
        fieldset.disabled = !show;
      });
    };
    select.addEventListener('change', update);
    update();
  };

  // Buttons that post (element croute/post_button): ask first. With the
  // Cronyx theme through its dialog (SweetAlert2 when loaded), else confirm().
  document.addEventListener('submit', (event) => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement) || !form.hasAttribute('data-croute-confirm')) {
      return;
    }
    event.preventDefault();
    const message = form.getAttribute('data-croute-confirm');
    const cronyx = window.Cronyx || {};
    const ask = typeof cronyx.confirm === 'function'
      ? Promise.resolve(cronyx.confirm(message, { danger: true }))
      : Promise.resolve(window.confirm(message));
    ask.then((confirmed) => {
      if (confirmed) {
        // submit() fires no submit event: no second question.
        form.submit();
      }
    });
  });

  const init = () => {
    document.querySelectorAll('[data-croute-tree]').forEach(initTree);
    document.querySelectorAll('[data-croute-type-select]').forEach((select) => initSwitch(select, 'data-croute-types'));
    document.querySelectorAll('[data-croute-source-select]').forEach((select) => initSwitch(select, 'data-croute-source'));
  };

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
