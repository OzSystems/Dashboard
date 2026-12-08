// The "Copy emails" buttons on the Users page: ask first, then copy the addresses for pasting into Bcc
(() => {
    const fallback = document.getElementById('copied-emails');

    document.querySelectorAll('[data-copy-emails]').forEach((button) => {
        const label = button.textContent;

        const show = (text) => {
            button.textContent = text;
            setTimeout(() => { button.textContent = label; }, 4000);
        };

        button.addEventListener('click', async () => {
            if (!confirm(`${button.dataset.confirm}\n\nPaste them into Bcc, never To or Cc, so people cannot see each other's addresses.`)) {
                return;
            }

            button.disabled = true;

            try {
                const response = await fetch(button.dataset.copyEmails, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });

                if (!response.ok) {
                    throw new Error(response.status);
                }

                const { emails } = await response.json();
                const text = emails.join(', ');

                try {
                    await navigator.clipboard.writeText(text);
                    fallback.hidden = true;
                    show(`Copied ${emails.length} ${emails.length === 1 ? 'address' : 'addresses'}`);
                } catch {
                    // The browser would not allow it: show them to copy by hand
                    fallback.value = text;
                    fallback.hidden = false;
                    fallback.select();
                    show('Copy them from the box below');
                }
            } catch {
                show('Could not get the addresses. Try again.');
            } finally {
                button.disabled = false;
            }
        });
    });
})();
