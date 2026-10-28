/**
 * الحديثُ يظهر كلمةً بعد كلمة (nuzul-kit.css) حين يبلغه القارئ — في الموقع يقع أسفل الصفحة،
 * فلو بدأ عند التحميل لانتهى قبل أن يُرى.
 *
 * يُخفى أولاً هنا لا في HTML: فإن لم يعمل هذا الملف بقي الحديثُ ظاهراً كاملاً.
 */
function reveal() {
    const quotes = document.querySelectorAll('[data-hadith]:not(.is-pending):not(.is-shown)');

    if (quotes.length === 0 || !('IntersectionObserver' in window)) {
        return;
    }

    const observer = new IntersectionObserver(
        (entries) => {
            for (const entry of entries) {
                if (entry.isIntersecting) {
                    entry.target.classList.replace('is-pending', 'is-shown');
                    observer.unobserve(entry.target);
                }
            }
        },
        { threshold: 0.4 },
    );

    for (const quote of quotes) {
        quote.classList.add('is-pending');
        observer.observe(quote);
    }
}

document.addEventListener('DOMContentLoaded', reveal);
// اللوحة تتنقّل بـ wire:navigate فلا يُعاد تحميل الصفحة.
document.addEventListener('livewire:navigated', reveal);
