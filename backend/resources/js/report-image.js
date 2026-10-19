import { domToPng } from 'modern-screenshot';

/**
 * «حفظ صورة» في صفحات التقارير: تُرسم الورقةُ نفسُها (`.sheet`) صورةَ PNG بضعف الدقّة وتُنزَّل —
 * لمن يرسل التقرير في واتساب بدل ملف PDF. شريطُ الأدوات خارج الورقة فلا يظهر فيها.
 */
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
            scale: 2,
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
