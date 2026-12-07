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

// ✅ Локальная дата, а не UTC
function getLocalDateString() {
    const d = new Date();
    // en-CA даёт формат YYYY-MM-DD
    return d.toLocaleDateString('en-CA');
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

    if (params.get('booking') === 'success') {
        const id = params.get('id') || '';
        content.className = 'alert alert-success';
        content.innerHTML = `<i class="bi bi-check-circle-fill me-2"></i>
            Бронирование оформлено! Номер заявки: <strong>#${id}</strong>.
            Мы свяжемся с вами в течение 5 минут.`;
        box.style.display = 'block';
    } else if (params.get('booking') === 'error') {
        content.className = 'alert alert-danger';
        content.innerHTML = `<i class="bi bi-exclamation-triangle-fill me-2"></i>
            Не удалось сохранить бронирование. Попробуйте позже или свяжитесь с нами.`;
        box.style.display = 'block';
    } else if (params.get('errors')) {
        const errs = params.get('errors').split('|');
        content.className = 'alert alert-warning';
        content.innerHTML = `<i class="bi bi-exclamation-triangle-fill me-2"></i>
            <strong>Проверьте форму:</strong><br>${errs.map(e => '• ' + e).join('<br>')}`;
        box.style.display = 'block';
    }

    if (box.style.display === 'block') {
        // Убираем параметры из URL, чтобы при перезагрузке не дублировалось
        window.history.replaceState({}, '', window.location.pathname + '#booking');
    }
})();