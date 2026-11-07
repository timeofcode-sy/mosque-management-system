/**
 * حيويّةُ الموقع العام (layouts/site): ظهورٌ عند التمرير، وعدّادات، والرأسُ وقائمةُ الجوال، وعرضُ التفقّد
 * التفاعلي، وتبويباتُ «لمن نزلاً»، والنسخُ إلى الحافظة، والتحقّقُ الحيّ في الاستمارتين.
 *
 * القاعدةُ كما في hadith.js: كلُّ شيءٍ ظاهرٌ كاملاً في HTML، وهذا الملفُّ وحده يُخفي ما سيظهر بحركة —
 * فإن لم يعمل، أو طلب الزائرُ تقليلَ الحركة، بقيت الصفحةُ كاملةً ثابتة.
 */
const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

function onReady(callback) {
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', callback);
    } else {
        callback();
    }
}

/** يظهر العنصرُ صاعداً حين يبلغه القارئ، بتأخيرٍ من --reveal-delay. */
function reveal() {
    const items = document.querySelectorAll('[data-reveal]');

    if (reducedMotion || !('IntersectionObserver' in window)) {
        items.forEach((item) => item.classList.add('reveal-shown'));
        return;
    }

    const observer = new IntersectionObserver(
        (entries) => {
            for (const entry of entries) {
                if (entry.isIntersecting) {
                    entry.target.classList.replace('reveal-pending', 'reveal-shown');
                    observer.unobserve(entry.target);
                }
            }
        },
        { threshold: 0.12, rootMargin: '0px 0px -40px 0px' },
    );

    for (const item of items) {
        // reveal-pending يُلغي مهلةَ الأمان في site.css: من هنا فصاعداً الظهورُ بيد المراقِب.
        item.classList.add('reveal-pending');
        observer.observe(item);
    }
}

/** الرقمُ النهائيّ في HTML، ويعدّ إليه تصاعديّاً حين يُرى. */
function counters() {
    const items = document.querySelectorAll('[data-count-to]');

    if (reducedMotion || !('IntersectionObserver' in window)) {
        return;
    }

    const format = new Intl.NumberFormat('en-US');

    const run = (element) => {
        const target = Number(element.dataset.countTo) || 0;
        const duration = 1600;
        const start = performance.now();

        const tick = (now) => {
            const progress = Math.min((now - start) / duration, 1);
            const eased = 1 - Math.pow(1 - progress, 4);
            element.textContent = format.format(Math.round(target * eased));

            if (progress < 1) {
                requestAnimationFrame(tick);
            }
        };

        requestAnimationFrame(tick);
    };

    const observer = new IntersectionObserver(
        (entries) => {
            for (const entry of entries) {
                if (entry.isIntersecting) {
                    run(entry.target);
                    observer.unobserve(entry.target);
                }
            }
        },
        { threshold: 0.6 },
    );

    items.forEach((item) => {
        item.textContent = '0';
        observer.observe(item);
    });
}

/** الرأسُ يتقلّص ويظهر ظلُّه بعد أول تمرير، وزرُّ «للأعلى» يظهر بعد شاشةٍ كاملة. */
function header() {
    const bar = document.querySelector('[data-site-header]');
    const toTop = document.querySelector('[data-back-to-top]');
    let ticking = false;

    const update = () => {
        const y = window.scrollY;
        bar?.classList.toggle('is-scrolled', y > 8);
        toTop?.classList.toggle('is-visible', y > window.innerHeight);
        ticking = false;
    };

    window.addEventListener(
        'scroll',
        () => {
            if (!ticking) {
                requestAnimationFrame(update);
                ticking = true;
            }
        },
        { passive: true },
    );

    toTop?.addEventListener('click', (event) => {
        event.preventDefault();
        window.scrollTo({ top: 0, behavior: reducedMotion ? 'auto' : 'smooth' });
        document.getElementById('main-content')?.focus({ preventScroll: true });
    });

    update();
}

/** قائمةُ الجوال: <dialog> يحبس التركيز ويُغلق بـ Esc، ونضيف الإغلاقَ بالنقر خارجها. */
function menu() {
    const dialog = document.querySelector('[data-menu]');
    const opener = document.querySelector('[data-menu-open]');

    if (!dialog || !opener || typeof dialog.showModal !== 'function') {
        return;
    }

    // الروابطُ من الشريط العلوي نفسه، تُبنى مرّةً عند أول فتح.
    const fill = () => {
        const links = dialog.querySelector('[data-menu-links]');

        if (!links || links.children.length > 0) {
            return;
        }

        const chevron = dialog.querySelector('[data-menu-chevron] svg');

        document.querySelectorAll('[data-test="site-nav"] a').forEach((source, index) => {
            const link = document.createElement('a');
            link.href = source.href;
            link.className = source.classList.contains('is-current') ? 'site-drawer__link is-current' : 'site-drawer__link';
            link.style.setProperty('--i', String(index));

            if (source.hasAttribute('aria-current')) {
                link.setAttribute('aria-current', 'page');
            }

            link.append(source.textContent.trim());

            if (chevron) {
                link.append(chevron.cloneNode(true));
            }

            links.append(link);
        });

        const account = document.querySelector('[data-site-header] .nz-btn');

        if (account) {
            const button = account.cloneNode(true);
            button.classList.remove('nz-btn--sm');
            button.classList.add('w-full');
            dialog.querySelector('[data-menu-account]')?.append(button);
        }
    };

    opener.addEventListener('click', () => {
        fill();
        dialog.showModal();
        opener.setAttribute('aria-expanded', 'true');
    });

    dialog.addEventListener('close', () => opener.setAttribute('aria-expanded', 'false'));
    dialog.querySelector('[data-menu-close]')?.addEventListener('click', () => dialog.close());
    dialog.addEventListener('click', (event) => {
        if (event.target === dialog) {
            dialog.close();
        }
    });

    // من كبّر النافذة والقائمةُ مفتوحة يجد الشريطَ العلوي بدلها.
    window.matchMedia('(min-width: 1024px)').addEventListener('change', (query) => {
        if (query.matches && dialog.open) {
            dialog.close();
        }
    });
}

/**
 * مجموعةُ أزرار role=radio: نقرةٌ تختار، والأسهمُ تتنقّل وتختار كما في أيّ مجموعة اختيار.
 */
function radioGroup(group, onChange) {
    const radios = [...group.querySelectorAll('[role="radio"]')];

    const select = (radio, focus = false) => {
        radios.forEach((item) => {
            const checked = item === radio;
            item.setAttribute('aria-checked', String(checked));
            item.tabIndex = checked ? 0 : -1;
        });

        if (focus) {
            radio.focus();
        }

        onChange?.(radio);
    };

    radios.forEach((radio, index) => {
        radio.addEventListener('click', () => select(radio));
        radio.addEventListener('keydown', (event) => {
            // الاتجاهُ من اليمين: السهمُ الأيسر إلى التالي.
            const step = { ArrowLeft: 1, ArrowDown: 1, ArrowRight: -1, ArrowUp: -1 }[event.key];

            if (step) {
                event.preventDefault();
                select(radios[(index + step + radios.length) % radios.length], true);
            }
        });
    });
}

/** عرضُ التفقّد في الرئيسية: الحالةُ تتغيّر بالنقر، والملخّصُ يُعاد عدُّه. */
function attendanceDemo() {
    document.querySelectorAll('[data-attendance-demo]').forEach((demo) => {
        const recount = () => {
            demo.querySelectorAll('[data-count-of]').forEach((counter) => {
                const status = counter.dataset.countOf;
                const total = demo.querySelectorAll(`[data-status="${status}"][aria-checked="true"]`).length;

                if (counter.textContent !== String(total)) {
                    counter.textContent = String(total);
                    counter.parentElement?.classList.remove('is-bumped');
                    void counter.parentElement?.offsetWidth;
                    counter.parentElement?.classList.add('is-bumped');
                }
            });
        };

        demo.querySelectorAll('[role="radiogroup"]').forEach((group) => {
            radioGroup(group, (radio) => {
                const row = radio.closest('[data-attendance-row]');
                row?.classList.remove('is-flashed');
                void row?.offsetWidth;
                row?.classList.add('is-flashed');
                recount();
            });
        });
    });
}

/** تبويباتُ «لمن نزلاً»: بلا JS تظهر الألواحُ كلُّها متتالية والقائمةُ مخفيّة. */
function tabs() {
    document.querySelectorAll('[data-tabs]').forEach((container) => {
        const list = container.querySelector('[data-tablist]');
        const tabs = [...container.querySelectorAll('[role="tab"]')];
        const panels = tabs.map((tab) => document.getElementById(tab.getAttribute('aria-controls')));

        if (!list || tabs.length === 0) {
            return;
        }

        list.hidden = false;
        container.classList.add('is-enhanced');

        const activate = (tab, focus = false) => {
            tabs.forEach((item, index) => {
                const selected = item === tab;
                item.setAttribute('aria-selected', String(selected));
                item.tabIndex = selected ? 0 : -1;
                panels[index].hidden = !selected;

                if (selected) {
                    panels[index].classList.remove('is-entering');
                    void panels[index].offsetWidth;
                    panels[index].classList.remove('reveal-pending');
                    panels[index].classList.add('is-entering', 'reveal-shown');
                }
            });

            if (focus) {
                tab.focus();
            }
        };

        tabs.forEach((tab, index) => {
            tab.addEventListener('click', () => activate(tab));
            tab.addEventListener('keydown', (event) => {
                const step = { ArrowLeft: 1, ArrowRight: -1 }[event.key];

                if (step) {
                    event.preventDefault();
                    activate(tabs[(index + step + tabs.length) % tabs.length], true);
                } else if (event.key === 'Home' || event.key === 'End') {
                    event.preventDefault();
                    activate(event.key === 'Home' ? tabs[0] : tabs[tabs.length - 1], true);
                }
            });
        });

        activate(tabs.find((tab) => tab.getAttribute('aria-selected') === 'true') ?? tabs[0]);
    });
}

let toastTimer;

function toast(message) {
    const element = document.querySelector('[data-toast]');

    if (!element) {
        return;
    }

    element.textContent = message;
    element.classList.add('is-visible');
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => element.classList.remove('is-visible'), 2200);
}

/** زرُّ النسخ بجانب الهاتف والبريد. */
function copyButtons() {
    document.querySelectorAll('[data-copy]').forEach((button) => {
        button.addEventListener('click', async () => {
            try {
                await navigator.clipboard.writeText(button.dataset.copy);
                button.classList.add('is-copied');
                setTimeout(() => button.classList.remove('is-copied'), 1600);
                toast('نُسخ إلى الحافظة');
            } catch {
                toast(button.dataset.copy);
            }
        });
    });
}

/**
 * مثالُ الرقم في حقل الهاتف سوريّ، فلا يبقى حين تُختار دولةٌ أخرى.
 */
function phoneFields() {
    document.querySelectorAll('[data-phone-country]').forEach((country) => {
        const input = country.parentElement.querySelector('input');

        country.addEventListener('change', () => {
            input.placeholder = country.value === country.dataset.phoneCountry ? input.dataset.example : '';
        });
    });
}

/**
 * التحقّقُ الحيّ: يُقال الخطأ حين يغادر الزائرُ الحقلَ لا وهو يكتب، ويُمحى حين يُصلحه. ورسالةُ الخطأ من
 * data-error، والخادمُ يتحقّق من جديد على أيّ حال. وزرُّ الإرسال يقول «جارٍ الإرسال…» ولا يُنقر مرّتين.
 */
function liveForms() {
    document.querySelectorAll('[data-live-form]').forEach((form) => {
        const hintFor = (field) => {
            const wrapper = field.closest('.nz-field');
            let hint = wrapper?.querySelector('[data-field-error], .nz-field__hint');

            if (!hint && wrapper) {
                hint = document.createElement('span');
                hint.className = 'nz-field__hint';
                hint.id = `${field.id || field.name}-error`;
                wrapper.append(hint);
                field.setAttribute('aria-describedby', hint.id);
            }

            return hint;
        };

        const check = (field) => {
            const wrapper = field.closest('.nz-field');
            const valid = field.checkValidity();

            wrapper?.classList.toggle('nz-field--error', !valid);
            wrapper?.classList.toggle('is-valid', valid && field.value.trim() !== '');

            if (valid) {
                field.removeAttribute('aria-invalid');
            } else {
                field.setAttribute('aria-invalid', 'true');
            }

            const hint = hintFor(field);

            if (hint) {
                hint.textContent = valid ? '' : field.dataset.error || field.validationMessage;
            }

            return valid;
        };

        const fields = [...form.querySelectorAll('input:not([type="hidden"]):not([name="website"]), select:not([data-phone-country]), textarea')];

        fields.forEach((field) => {
            field.addEventListener('blur', () => field.value !== '' && check(field));
            field.addEventListener('input', () => field.getAttribute('aria-invalid') === 'true' && check(field));
            field.addEventListener('change', () => field.type === 'radio' || field.tagName === 'SELECT' ? check(field) : null);
        });

        form.querySelectorAll('[data-char-count]').forEach((counter) => {
            const field = form.querySelector(`#${counter.dataset.charCount}`);
            const update = () => (counter.textContent = `${field.value.length} / ${field.maxLength}`);
            field?.addEventListener('input', update);
            update();
        });

        form.addEventListener('submit', (event) => {
            const invalid = fields.filter((field) => !check(field));

            if (invalid.length > 0) {
                event.preventDefault();
                invalid[0].focus();
                return;
            }

            const button = form.querySelector('[data-submitting]');

            if (button) {
                button.disabled = true;
                button.classList.add('is-submitting');
                const label = button.querySelector('span') ?? button;
                label.textContent = button.dataset.submitting;
            }
        });
    });
}

/** بعد الإرسال يعود الزائرُ إلى أعلى الصفحة: نوصله إلى رسالة النجاح أو إلى الأخطاء. */
function scrollToResult() {
    const target = document.querySelector('[data-scroll-on-load]');

    if (target) {
        target.scrollIntoView({ block: 'center', behavior: reducedMotion ? 'auto' : 'smooth' });
        target.querySelector('[aria-invalid="true"]')?.focus({ preventScroll: true });
    }
}

onReady(() => {
    reveal();
    counters();
    header();
    menu();
    attendanceDemo();
    tabs();
    copyButtons();
    phoneFields();
    liveForms();
    scrollToResult();
});
