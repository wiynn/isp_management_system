document.addEventListener('DOMContentLoaded', () => {

    // --- 1. Proof of Payment Image Lightbox Modal ---
    const thumbnails = document.querySelectorAll('.proof-thumbnail');
    if (thumbnails.length > 0) {
        // Create modal overlay dynamically
        const modal = document.createElement('div');
        modal.className = 'image-modal-overlay';
        modal.innerHTML = `
            <div class="image-modal-content">
                <span class="image-modal-close">&times;</span>
                <img id="modal-img" src="" alt="Proof Preview">
            </div>
        `;
        document.body.appendChild(modal);

        const modalImg = document.getElementById('modal-img');
        const closeBtn = modal.querySelector('.image-modal-close');

        thumbnails.forEach(img => {
            img.addEventListener('click', (e) => {
                e.preventDefault();
                modalImg.src = img.src;
                modal.classList.add('active');
            });
        });

        const closeModal = () => modal.classList.remove('active');
        closeBtn.addEventListener('click', closeModal);
        modal.addEventListener('click', (e) => {
            if (e.target === modal) closeModal();
        });
    }

    // --- 2. Dynamic Table Search Filter ---
    const searchInputs = document.querySelectorAll('[data-table-search]');
    searchInputs.forEach(input => {
        const targetTable = document.querySelector(input.dataset.tableSearch);
        if (!targetTable) return;

        input.addEventListener('keyup', () => {
            const query = input.value.toLowerCase();
            const rows = targetTable.querySelectorAll('tbody tr');

            rows.forEach(row => {
                const text = row.textContent.toLowerCase();
                row.style.display = text.includes(query) ? '' : 'none';
            });
        });
    });

    // --- 3. Payment Method Selection Toggle ---
    const paymentRadios = document.querySelectorAll('input[name="payment_method"]');
    const proofSection = document.getElementById('proof_section');
    const proofInput = document.getElementById('payment_proof');

    if (paymentRadios.length > 0 && proofSection && proofInput) {
        const toggleProof = () => {
            const selected = document.querySelector('input[name="payment_method"]:checked');
            if (selected && (selected.value === 'GCash' || selected.value === 'Maya')) {
                proofSection.style.display = 'block';
                proofInput.required = true;
            } else {
                proofSection.style.display = 'none';
                proofInput.required = false;
            }
        };

        paymentRadios.forEach(radio => radio.addEventListener('change', toggleProof));
        toggleProof(); // Initial state run
    }

    // --- 4. Password Confirmation Validation ---
    const registerForm = document.querySelector('form[action="register.php"]');
    if (registerForm) {
        registerForm.addEventListener('submit', (e) => {
            const pass = registerForm.querySelector('input[name="password"]').value;
            const confirm = registerForm.querySelector('input[name="confirm_password"]').value;

            if (pass !== confirm) {
                e.preventDefault();
                alert('Passwords do not match. Please verify your entries.');
            }
        });
    }
});

document.addEventListener('DOMContentLoaded', () => {

    // --- 5. Modal system (open / prefill / close / print) ---
    // Triggers:  data-open="modalId"
    //   data-f-NAME="value"  -> sets the form field name="NAME" inside the modal
    //   data-t-NAME="text"   -> sets text of [data-text="NAME"]
    //   data-h-NAME="url"    -> sets href of [data-href="NAME"]
    //   data-mode="edit"     -> hides elements marked [data-edit-hide]
    const openModal = (trigger) => {
        const modal = document.getElementById(trigger.dataset.open);
        if (!modal) return;

        modal.querySelectorAll('form').forEach(f => f.reset());

        Object.keys(trigger.dataset).forEach(key => {
            const m = key.match(/^([fth])([A-Z].*)$/);
            if (!m) return;
            const name = m[2].charAt(0).toLowerCase() + m[2].slice(1);
            const value = trigger.dataset[key];

            if (m[1] === 'f') {
                const field = modal.querySelector('[name="' + name + '"]');
                if (field) field.value = value;
            } else if (m[1] === 't') {
                modal.querySelectorAll('[data-text="' + name + '"]').forEach(el => { el.textContent = value; });
            } else {
                modal.querySelectorAll('[data-href="' + name + '"]').forEach(el => el.setAttribute('href', value));
            }
        });

        modal.querySelectorAll('[data-edit-hide]').forEach(el => { el.hidden = trigger.dataset.mode === 'edit'; });

        modal.hidden = false;
        document.body.classList.add('m');

        const first = modal.querySelector('input:not([type=hidden]):not([disabled]), select, textarea');
        if (first) first.focus();
    };

    const closeModals = () => {
        document.querySelectorAll('.ov:not([hidden])').forEach(m => { m.hidden = true; });
        document.body.classList.remove('m');
    };

    document.addEventListener('click', (e) => {
        const trigger = e.target.closest('[data-open]');
        if (trigger) { e.preventDefault(); openModal(trigger); return; }

        if (e.target.closest('[data-close]')) { closeModals(); return; }
        if (e.target.classList && e.target.classList.contains('ov')) { closeModals(); return; }
        if (e.target.closest('[data-print]')) { window.print(); }
    });

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') closeModals();
        if ((e.key === 'Enter' || e.key === ' ') && e.target.matches && e.target.matches('[data-open][role="button"]')) {
            e.preventDefault();
            openModal(e.target);
        }
    });

    // A modal rendered open by the server (e.g. subscriber history) locks the page like the others
    if (document.querySelector('.ov:not([hidden])')) document.body.classList.add('m');
});
