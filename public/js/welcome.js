// The welcome popup. "I understand" is saved to the account and is the only thing that stops it. Closing it (the cross,
// Escape, or following one of its links) only hides it until the next page or reload.
(() => {
    const dialog = document.getElementById('welcome');

    dialog.querySelectorAll('[data-welcome-close]').forEach((element) => {
        element.addEventListener('click', () => dialog.close());
    });

    dialog.showModal();
})();
