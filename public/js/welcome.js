// The welcome popup. "I understand" is saved to the account. Closing it (the cross, Escape, or following one of its
// links) only hides it until the browser tab is closed, so it is back on the next visit.
(function () {
    const dialog = document.getElementById('welcome');
    const key = 'welcome-closed-' + dialog.dataset.member;

    const closed = () => {
        try { return sessionStorage.getItem(key) !== null; } catch { return false; }
    };
    const remember = () => {
        try { sessionStorage.setItem(key, '1'); } catch { /* storage is off: it shows again on the next page */ }
    };

    dialog.addEventListener('close', remember);
    dialog.querySelectorAll('[data-welcome-close]').forEach((element) => {
        element.addEventListener('click', () => {
            remember(); // now, as a link may leave the page before the close event
            dialog.close();
        });
    });

    if (!closed()) {
        dialog.showModal();
    }
})();
