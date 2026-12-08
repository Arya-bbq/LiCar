// Плавная прокрутка
document.querySelectorAll('a[href^="#"]').forEach(anchor => {
    anchor.addEventListener('click', function (e) {
        const href = this.getAttribute('href');
        if (href === '#' || href.length < 2) return;
        const target = document.querySelector(href);
        if (target) {
            e.preventDefault();
            target.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
    });
});

// Анимация карточек
const observer = new IntersectionObserver((entries) => {
    entries.forEach(entry => {
        if (entry.isIntersecting) {
            entry.target.style.opacity = '1';
            entry.target.style.transform = 'translateY(0)';
        }
    });
}, { threshold: 0.1 });

document.querySelectorAll('.car-card, .feature-card').forEach(card => {
    card.style.opacity = '0';
    card.style.transform = 'translateY(30px)';
    card.style.transition = 'opacity 0.6s ease, transform 0.6s ease';
    observer.observe(card);
});

// ✅ Надёжное получение локальной даты в формате YYYY-MM-DD
function getLocalDateString() {
    const d = new Date();
    const pad = n => String(n).padStart(2, '0');
    return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
}

const today = getLocalDateString();
const startDateInput = document.getElementById('startDate');
const endDateInput = document.getElementById('endDate');

if (startDateInput) startDateInput.setAttribute('min', today);
if (endDateInput)   endDateInput.setAttribute('min', today);

if (startDateInput && endDateInput) {
    startDateInput.addEventListener('change', function () {
        endDateInput.setAttribute('min', this.value);
        if (endDateInput.value && endDateInput.value < this.value) {
            endDateInput.value = this.value;
        }
    });
}

// ✅ Обработка результата бронирования
(function handleBookingResult() {
    const params = new URLSearchParams(window.location.search);
    const box = document.getElementById('bookingAlert');
    const content = document.getElementById('bookingAlertContent');
    if (!box || !content) return;

    let hasMessage = false;

    if (params.get('booking') === 'success') {
        const id = params.get('id') || '';
        content.className = 'alert alert-success alert-dismissible fade show';
        content.innerHTML = `
            <i class="bi bi-check-circle-fill me-2"></i>
            Бронирование оформлено! Номер заявки: <strong>#${id}</strong>.
            Мы свяжемся с вами в течение 5 минут.
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Закрыть"></button>`;
        hasMessage = true;
    } else if (params.get('booking') === 'error') {
        content.className = 'alert alert-danger alert-dismissible fade show';
        content.innerHTML = `
            <i class="bi bi-exclamation-triangle-fill me-2"></i>
            Не удалось сохранить бронирование. Попробуйте позже или свяжитесь с нами.
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Закрыть"></button>`;
        hasMessage = true;
    } else if (params.get('errors')) {
        const errs = params.get('errors').split('|').filter(Boolean);
        content.className = 'alert alert-warning alert-dismissible fade show';
        content.innerHTML = `
            <i class="bi bi-exclamation-triangle-fill me-2"></i>
            <strong>Проверьте форму:</strong><br>
            ${errs.map(e => '• ' + e).join('<br>')}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Закрыть"></button>`;
        hasMessage = true;
    }

    if (hasMessage) {
        box.style.display = 'block';
        // Прокручиваем к баннеру, чтобы пользователь его точно увидел
        box.scrollIntoView({ behavior: 'smooth', block: 'center' });
        // Убираем параметры из URL, чтобы при перезагрузке сообщение не дублировалось
        window.history.replaceState({}, '', window.location.pathname);
    }
})();

// Защита от двойной отправки формы бронирования
const bookingForm = document.getElementById('bookingForm');
if (bookingForm) {
    bookingForm.addEventListener('submit', function () {
        const btn = this.querySelector('button[type="submit"]');
        if (btn) {
            btn.disabled = true;
            btn.dataset.originalText = btn.innerHTML;
            btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span>Отправка...';
        }
        // На случай, если сервер вернёт ошибку и мы на той же странице — восстановим через 10 сек
        setTimeout(() => {
            const btn2 = document.querySelector('#bookingForm button[type="submit"]');
            if (btn2 && btn2.disabled && btn2.dataset.originalText) {
                btn2.disabled = false;
                btn2.innerHTML = btn2.dataset.originalText;
            }
        }, 10000);
    });
}

// ✅ Актуальный год в копирайте
const yearEl = document.getElementById('copyrightYear');
if (yearEl) yearEl.textContent = new Date().getFullYear();