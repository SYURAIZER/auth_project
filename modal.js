// modal.js v3.1 — добавлена confirmForm() для подтверждения форм
(function () {
    function ensureModal() {
        if (document.getElementById('globalModal')) return;
        const el = document.createElement('div');
        el.id = 'globalModal';
        el.className = 'global-modal-overlay';
        el.innerHTML = `<div class="global-modal">
            <div class="global-modal-icon" id="gmIcon">⚠️</div>
            <h3 class="global-modal-title" id="gmTitle">Подтверждение</h3>
            <div class="global-modal-text" id="gmText" style="margin-bottom: 20px;"></div>
            <div class="global-modal-input-wrap" id="gmInputWrap" style="display:none;">
                <input type="text" id="gmInput" class="global-modal-input">
            </div>
            <div class="global-modal-actions">
                <button type="button" class="gm-btn gm-btn-cancel" id="gmCancel">Закрыть</button>
                <button type="button" class="gm-btn gm-btn-ok" id="gmOk" style="display:none;">Подтвердить</button>
            </div>
        </div>`;
        document.body.appendChild(el);
    }

    window.showModal = function (opts) {
        ensureModal();
        const overlay   = document.getElementById('globalModal');
        const iconEl    = document.getElementById('gmIcon');
        const titleEl   = document.getElementById('gmTitle');
        const textEl    = document.getElementById('gmText');
        const inputWr   = document.getElementById('gmInputWrap');
        const inputEl   = document.getElementById('gmInput');
        const okBtn     = document.getElementById('gmOk');
        const cancelBtn = document.getElementById('gmCancel');

        iconEl.textContent  = opts.icon  || 'ℹ️';
        titleEl.textContent = opts.title || 'Информация';

        if (opts.isHtml) {
            textEl.innerHTML = opts.text || '';
        } else {
            textEl.textContent = opts.text || '';
        }

        overlay.classList.remove('danger', 'success', 'info');
        overlay.classList.add(opts.type || 'info');

        if (opts.showInput) {
            inputWr.style.display = 'block';
            inputEl.value = '';
            inputEl.placeholder = opts.inputPlaceholder || '';
            inputEl.type = opts.inputType || 'text';
            setTimeout(() => inputEl.focus(), 100);
        } else {
            inputWr.style.display = 'none';
        }

        if (opts.onConfirm) {
            okBtn.style.display = 'inline-block';
            okBtn.onclick = () => {
                const val = opts.showInput ? inputEl.value : null;
                closeModal();
                opts.onConfirm(val);
            };
        } else {
            okBtn.style.display = 'none';
        }

        cancelBtn.textContent = opts.onConfirm ? 'Отмена' : 'Закрыть';
        cancelBtn.onclick = closeModal;
        inputEl.onkeydown = e => { if (e.key === 'Enter' && opts.onConfirm) okBtn.click(); };
        overlay.onclick = e => { if (e.target === overlay) closeModal(); };

        overlay.classList.add('active');
    };

    // === НОВОЕ: подтверждение для <form onsubmit="return confirmForm(this)"> ===
    window.confirmForm = function (form) {
        // Повторный вызов после подтверждения — пропускаем
        if (form.dataset.confirmed === '1') {
            form.dataset.confirmed = '0';
            return true;
        }

        const text = form.dataset.confirm || 'Выполнить это действие?';
        const type = form.dataset.confirmType || 'info';

        window.showModal({
            icon:  type === 'danger' ? '⚠️' : 'ℹ️',
            title: type === 'danger' ? 'Опасное действие' : 'Подтверждение',
            text:  text,
            type:  type,
            onConfirm: () => {
                form.dataset.confirmed = '1';
                form.submit();
            }
        });

        return false; // блокируем отправку, пока пользователь не подтвердил
    };

    function closeModal() {
        const overlay = document.getElementById('globalModal');
        if (overlay) overlay.classList.remove('active');
    }

    // Закрытие по Esc
    document.addEventListener('keydown', e => {
        if (e.key === 'Escape') closeModal();
    });
})();