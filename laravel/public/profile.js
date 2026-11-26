for (const trigger of document.querySelectorAll('[data-profile-dialog]')) {
    const dialog = document.getElementById(trigger.getAttribute('aria-controls'));

    trigger.addEventListener('click', () => dialog.showModal());
    dialog.addEventListener('close', () => trigger.focus({preventScroll: true}));
}

const allowedTypes = ['image/jpeg', 'image/png', 'image/webp'];

for (const form of document.querySelectorAll('[data-profile-image]')) {
    const fileInput = form.querySelector('input[type="file"]');
    const preview = form.querySelector('img');
    let previewUrl = null;

    function clearPreview() {
        if (previewUrl) URL.revokeObjectURL(previewUrl);
        previewUrl = null;
        preview.hidden = true;
        preview.removeAttribute('src');
    }

    fileInput.addEventListener('change', () => {
        clearPreview();
        const [file] = fileInput.files;
        if (!file || !allowedTypes.includes(file.type) || file.size > 4 * 1024 * 1024) return;

        previewUrl = URL.createObjectURL(file);
        preview.src = previewUrl;
        preview.hidden = false;
    });

    preview.addEventListener('error', clearPreview);
    form.closest('dialog').addEventListener('close', () => {
        fileInput.value = '';
        clearPreview();
    });
}

document.querySelector('[data-profile-reopen]')?.showModal();
