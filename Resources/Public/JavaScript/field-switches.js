/**
 * Mass actions per palette in the field tabs: site view "Show all" / "Hide all" switch every field switch
 * of that palette; page view sets the Inherit / Show / Hide radio of every field. Required fields have no switch and are not affected.
 */
document.querySelectorAll('form[data-ag-policy-form]').forEach((form) => {
  form.addEventListener('click', (event) => {
    // Page view: tri-state radios per field, "Inherit all" / "Show all" / "Hide all" per palette
    const stateButton = event.target.closest('button[data-ag-palette-state]');
    if (stateButton) {
      stateButton.closest('[data-ag-palette]').querySelectorAll(`.btn-check[value="${stateButton.dataset.agPaletteState}"]:not(:disabled)`).forEach((radio) => {
        radio.checked = true;
      });
      return;
    }
    const button = event.target.closest('button[data-ag-palette-bulk]');
    if (!button) {
      return;
    }
    const checked = button.dataset.agPaletteBulk === 'show';
    button.closest('[data-ag-palette]').querySelectorAll('.form-check-input[role="switch"]:not(:disabled)').forEach((input) => {
      if (input.checked !== checked) {
        input.checked = checked;
        input.dispatchEvent(new Event('change', { bubbles: true }));
      }
    });
  });
});
