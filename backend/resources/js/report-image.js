import { domToPng } from 'modern-screenshot';

/**
 * «حفظ صورة» في صفحات التقارير: تُرسم الورقةُ نفسُها (`.sheet`) صورةَ PNG بأربعة أضعاف الدقّة وتُنزَّل —
 * لمن يرسل التقرير في واتساب بدل ملف PDF. شريطُ الأدوات خارج الورقة فلا يظهر فيها.
 */
const SCALE = 4;

/** حدودُ لوحة الرسم في المتصفّح: تقريرٌ طويل تُخفَّض دقّتُه بقدر ما تسعه، ولا يخرج فارغاً. */
const MAX_SIDE = 16000;

/** Safari على الآيفون والآيباد لا يرسم فوق 16.7 مليون نقطة. */
const isIos = /iP(hone|ad|od)/.test(navigator.userAgent) || (navigator.userAgent.includes('Macintosh') && navigator.maxTouchPoints > 1);
const MAX_AREA = isIos ? 16_700_000 : 120_000_000;

const scaleFor = ({ offsetWidth: width, offsetHeight: height }) =>
    Math.max(1, Math.min(SCALE, MAX_SIDE / Math.max(width, height), Math.sqrt(MAX_AREA / (width * height))));

document.addEventListener('click', async (event) => {
    const button = event.target.closest('[data-report-image]');

    if (!button) {
        return;
    }

    const sheet = document.querySelector('.sheet');

    if (!sheet) {
        return;
    }

    const label = button.textContent;
    button.disabled = true;
    button.textContent = 'جارٍ التحضير…';

    try {
        await document.fonts.ready;

        const dataUrl = await domToPng(sheet, {
            scale: scaleFor(sheet),
            backgroundColor: '#ffffff',
            // الهامشُ السفلي في الورقة محجوزٌ لتذييل الطباعة الثابت، ولا تذييلَ في الصورة.
            style: { margin: '0', paddingBottom: '2rem', boxShadow: 'none' },
        });

        const link = document.createElement('a');
        link.download = `${button.dataset.reportImage.replace(/[\\/:*?"<>|]+/g, '-')}.png`;
        link.href = dataUrl;
        link.click();
    } catch (error) {
        console.error(error);
        window.alert('تعذّر حفظ الصورة. جرّب «طباعة / حفظ PDF».');
    } finally {
        button.disabled = false;
        button.textContent = label;
    }
});
