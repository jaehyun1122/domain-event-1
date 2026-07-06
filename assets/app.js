(() => {
    const form = document.querySelector('#joinForm');
    if (!form) return;

    const email = form.elements.email;
    const agreement = form.elements.agree;
    const message = document.querySelector('#formMessage');
    const button = form.querySelector('button[type="submit"]');
    const buttonLabel = button.querySelector('span');
    const defaultLabel = buttonLabel.textContent;
    let countdownTimer = null;
    let requestInProgress = false;

    const showMessage = (text, type = '') => {
        message.textContent = text;
        message.className = 'form-message';
        if (type) message.classList.add(`is-${type}`);
    };

    const stopCountdown = () => {
        if (countdownTimer) window.clearInterval(countdownTimer);
        countdownTimer = null;
    };

    const startCountdown = (seconds) => {
        stopCountdown();
        let remaining = Math.max(1, Number(seconds) || 300);
        button.disabled = true;

        const render = () => {
            const minutes = Math.floor(remaining / 60);
            const secs = String(remaining % 60).padStart(2, '0');
            buttonLabel.textContent = `재요청 ${minutes}:${secs}`;
            if (remaining <= 0) {
                stopCountdown();
                button.disabled = false;
                buttonLabel.textContent = defaultLabel;
                showMessage('인증 이메일을 다시 요청할 수 있습니다.');
                return;
            }
            remaining -= 1;
        };

        render();
        countdownTimer = window.setInterval(render, 1000);
    };

    email.addEventListener('blur', () => {
        email.value = email.value.trim().toLowerCase();
    });

    email.addEventListener('input', () => {
        if (email.validity.typeMismatch) {
            email.setCustomValidity('올바른 이메일 주소를 입력해 주세요.');
        } else {
            email.setCustomValidity('');
        }
        if (message.classList.contains('is-error')) showMessage('');
    });

    agreement.addEventListener('change', () => {
        if (message.classList.contains('is-error')) showMessage('');
    });

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (requestInProgress || countdownTimer) return;

        email.value = email.value.trim().toLowerCase();
        if (!form.reportValidity()) return;

        requestInProgress = true;
        form.setAttribute('aria-busy', 'true');
        button.disabled = true;
        buttonLabel.textContent = '메일 발송 중...';
        showMessage('잠시만 기다려 주세요.');

        try {
            const response = await fetch(form.action, {
                method: 'POST',
                body: new FormData(form),
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });
            const data = await response.json().catch(() => null);
            if (!data || typeof data.status === 'undefined') {
                throw new Error('INVALID_RESPONSE');
            }

            showMessage(data.msg || '요청을 처리했습니다.', data.status === 1 ? 'success' : 'error');
            if (data.status === 1) {
                email.value = '';
                agreement.checked = false;
                buttonLabel.textContent = '이메일을 확인해 주세요';
            } else if (data.result?.retry_after) {
                startCountdown(data.result.retry_after);
            }
        } catch {
            showMessage('네트워크 오류가 발생했습니다. 연결을 확인하고 다시 시도해 주세요.', 'error');
        } finally {
            requestInProgress = false;
            form.removeAttribute('aria-busy');
            if (!countdownTimer) {
                button.disabled = false;
                window.setTimeout(() => {
                    if (!requestInProgress && !countdownTimer) buttonLabel.textContent = defaultLabel;
                }, 1800);
            }
        }
    });
})();
