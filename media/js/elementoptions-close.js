/**
 * Close the element options modal after "Save & Close".
 *
 * The options window is loaded in the iframe of a Joomla modal; closing it
 * uses the modal's own dismiss button, exactly like the close cross.
 */
(() => {
    const frame = window.frameElement;
    const modal = frame ? frame.closest('.modal') : null;
    const dismiss = modal ? modal.querySelector('[data-bs-dismiss="modal"]') : null;

    if (dismiss) {
        dismiss.click();
    }
})();
