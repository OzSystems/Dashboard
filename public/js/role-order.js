// Reordering on the Roles page: drag a row, or use its up/down buttons. Nothing is kept until "Save order".
(function () {
    const form = document.getElementById('role-order');
    if (!form) return;

    const body = form.querySelector('tbody');
    const bar = form.querySelector('.order-bar');
    const status = form.querySelector('.order-status');
    const rows = () => Array.from(body.querySelectorAll('tr'));
    const order = () => rows().map((row) => row.dataset.id).join(',');
    const original = order();
    let dragged = null;
    let saving = false;

    function refresh() {
        const list = rows();
        list.forEach((row, index) => {
            row.querySelector('[data-move="up"]').disabled = index === 0;
            row.querySelector('[data-move="down"]').disabled = index === list.length - 1;
        });
        bar.hidden = order() === original;
    }

    body.addEventListener('click', (event) => {
        const button = event.target.closest('[data-move]');
        if (!button) return;

        const row = button.closest('tr');
        if (button.dataset.move === 'up' && row.previousElementSibling) {
            body.insertBefore(row, row.previousElementSibling);
        } else if (button.dataset.move === 'down' && row.nextElementSibling) {
            body.insertBefore(row.nextElementSibling, row);
        }
        refresh();

        // Keep the keyboard on this row, even when it reaches the top or bottom
        (button.disabled ? row.querySelector('[data-move]:not(:disabled)') : button)?.focus();
        status.textContent = `${row.dataset.name} is now ${rows().indexOf(row) + 1} of ${rows().length}`;
    });

    body.addEventListener('dragstart', (event) => {
        dragged = event.target.closest('tr');
        if (!dragged) return;
        event.dataTransfer.effectAllowed = 'move';
        event.dataTransfer.setData('text/plain', dragged.dataset.id);
        dragged.classList.add('dragging');
    });

    body.addEventListener('dragover', (event) => {
        if (!dragged) return;
        event.preventDefault();

        const over = event.target.closest('tr');
        if (!over || over === dragged) return;

        const box = over.getBoundingClientRect();
        const after = event.clientY > box.top + box.height / 2;
        body.insertBefore(dragged, after ? over.nextElementSibling : over);
    });

    body.addEventListener('drop', (event) => {
        if (dragged) event.preventDefault();
    });

    body.addEventListener('dragend', () => {
        dragged?.classList.remove('dragging');
        dragged = null;
        refresh();
    });

    form.querySelector('[data-reset]').addEventListener('click', () => {
        original.split(',').forEach((id) => body.appendChild(body.querySelector(`tr[data-id="${id}"]`)));
        refresh();
    });

    form.addEventListener('submit', () => { saving = true; });

    window.addEventListener('beforeunload', (event) => {
        if (!saving && order() !== original) event.preventDefault();
    });

    refresh();
})();
