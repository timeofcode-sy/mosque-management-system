/**
 * نزلاً تحت الحمل — مستخدمون متزامنون بمزيجٍ يشبه يومَ دوامٍ حقيقي.
 *
 *   k6 run -e USERS=users.json -e VUS=500 -e BASE_URL=http://127.0.0.1:8088 loadtest/scenario.js
 *
 * كلُّ مستخدمٍ افتراضي (VU) شخصٌ واحد يعمل بدورٍ واحد طوال الاختبار، يفتح شاشةً ثم يقرؤها ثوانيَ:
 *
 *   20%  مدير/مشرف في اللوحة (متصفّح): يدخل مرّةً ثم يتنقّل بين الصفحات
 *   20%  أستاذ في التطبيق: حلقاتُه، جلسةُ اليوم، الإعلانات
 *   30%  وليّ أمر في التطبيق: أبناؤه، حضورُ ابنه وحفظُه وسلوكُه
 *   20%  طالب في التطبيق: حضورُه وحفظُه وترتيبُه ونقاطُه
 *   10%  برنامج الإدارة: مزامنةٌ (sync/pull) وتسجيلُ الجهاز (كتابة)
 *
 * ووقتُ القراءة بين الشاشات 2–6 ثوانٍ: أقسى من الواقع (يقرأ الأبُ الصفحةَ دقيقة)، فالرقمُ الناتج
 * حدٌّ أدنى لما يحتمله الخادم من «متزامنين».
 */
import http from 'k6/http';
import exec from 'k6/execution';
import { check, sleep } from 'k6';
import { Counter } from 'k6/metrics';

const DATA = JSON.parse(open(__ENV.USERS));
const BASE = __ENV.BASE_URL || 'http://127.0.0.1:8088';
const API = `${BASE}/api/v1`;
const VUS = parseInt(__ENV.VUS || '100', 10);
const TODAY = new Date(Date.now() + 3 * 3600 * 1000).toISOString().slice(0, 10); // دمشق UTC+3

const rateLimited = new Counter('rate_limited');

export const options = {
    scenarios: {
        users: {
            executor: 'ramping-vus',
            startVUs: 0,
            stages: [
                { duration: __ENV.RAMP || '30s', target: VUS },
                { duration: __ENV.HOLD || '90s', target: VUS },
                { duration: '10s', target: 0 },
            ],
            gracefulRampDown: '15s',
        },
    },
    summaryTrendStats: ['avg', 'min', 'med', 'p(90)', 'p(95)', 'p(99)', 'max'],
    thresholds: {
        http_req_failed: ['rate<0.01'],
        'http_req_duration{kind:api}': ['p(95)<1000'],
        'http_req_duration{kind:web}': ['p(95)<2000'],
        // لكل شاشةٍ سطرُها في الملخّص، فيُعرف أيُّها يبطؤ أولاً.
        'http_req_duration{screen:web_page}': ['p(95)<2000'],
        'http_req_duration{screen:web_login}': ['p(95)<3000'],
        'http_req_duration{screen:teacher}': ['p(95)<1000'],
        'http_req_duration{screen:guardian}': ['p(95)<1000'],
        'http_req_duration{screen:student}': ['p(95)<1000'],
        'http_req_duration{screen:sync_pull}': ['p(95)<2000'],
        'http_req_duration{screen:device_write}': ['p(95)<1000'],
    },
    noConnectionReuse: false,
    // جلسةُ اللوحة تبقى في كوكيز الـ VU من تكرارٍ إلى تكرار، كما يبقى المتصفّح داخلاً.
    noCookiesReset: true,
    insecureSkipTLSVerify: false,
};

const pick = (list, n) => list[n % list.length];
const think = () => sleep(2 + Math.random() * 4);

function api(path, token, screen, method = 'GET', body = null, okStatuses = []) {
    const params = {
        headers: { Authorization: `Bearer ${token}`, Accept: 'application/json', 'Content-Type': 'application/json' },
        tags: { kind: 'api', screen, name: `${method} ${path.replace(/[0-9a-f-]{36}/g, '{uuid}').replace(/\d{4}-\d{2}-\d{2}/, '{date}').replace(/\?.*/, '')}` },
        responseType: 'none',
        responseCallback: http.expectedStatuses({ min: 200, max: 299 }, ...okStatuses),
    };
    const res = method === 'GET' ? http.get(`${API}${path}`, params) : http.request(method, `${API}${path}`, body, params);
    if (res.status === 429) rateLimited.add(1);
    if (!check(res, { 'api 2xx': (r) => (r.status >= 200 && r.status < 300) || okStatuses.includes(r.status) }) && __ENV.DEBUG) console.warn(`${res.status} ${method} ${path}`);
    return res;
}

function web(path) {
    const res = http.get(`${BASE}${path}`, { tags: { kind: 'web', screen: 'web_page', name: `GET ${path}` }, responseType: 'none', redirects: 0 });
    if (!check(res, { 'page 200': (r) => r.status === 200 }) && __ENV.DEBUG) console.warn(`${res.status} GET ${path} -> ${res.headers.Location || ''}`);
    return res;
}

const WEB_PAGES = ['/dashboard', '/students', '/attendance', '/circles', '/reports', '/excuses', '/teachers', '/credentials', '/stats', '/announcements'];

function webUser(n) {
    // الدخولُ مرّةً لكل مستخدم، ثم جلستُه في كوكيز الـ VU.
    if (exec.vu.iterationInInstance === 0) {
        const account = pick(DATA.web, n);
        const page = http.get(`${BASE}/login`, { tags: { kind: 'web', screen: 'web_login', name: 'GET /login' } });
        const token = (page.body || '').match(/name="_token"\s+value="([^"]+)"/);
        const res = http.post(`${BASE}/login`, { _token: token ? token[1] : '', username: account.username, password: account.password }, {
            tags: { kind: 'web', screen: 'web_login', name: 'POST /login' }, responseType: 'none', redirects: 0,
        });
        check(res, { 'login redirects': (r) => r.status === 302 && !String(r.headers.Location || '').includes('/login') });
        think();
    }
    web(pick(WEB_PAGES, exec.vu.iterationInInstance + n));
    think();
}

function teacher(n) {
    const { token } = pick(DATA.teachers, n);
    const step = exec.vu.iterationInInstance % 4;
    if (step === 0) api('/bootstrap', token, 'teacher');
    if (step === 1) api('/teacher/circles', token, 'teacher');
    // 404 جوابٌ صحيح: لا دوامَ لحلقته اليوم، وهو ما يعرضه التطبيق.
    if (step === 2) api(`/teacher/sessions/${TODAY}`, token, 'teacher', 'GET', null, [404]);
    if (step === 3) api('/teacher/announcements', token, 'teacher');
    think();
}

function guardian(n) {
    const { token, child } = pick(DATA.guardians, n);
    const screens = ['/guardian/children', `/guardian/children/${child}/attendance`, `/guardian/children/${child}/progress`,
        `/guardian/children/${child}/behavior`, `/guardian/children/${child}/recitations`, '/guardian/announcements'];
    api(pick(screens, exec.vu.iterationInInstance), token, 'guardian');
    think();
}

function student(n) {
    const { token } = pick(DATA.students, n);
    const screens = ['/student/me/attendance', '/student/me/progress', '/student/me/standing', '/student/me/points', '/student/me/recitations'];
    api(pick(screens, exec.vu.iterationInInstance), token, 'student');
    think();
}

function adminDesktop(n) {
    // ✅ م.11.9c — في per_institute لكل ملفٍّ تيّارُه وعدّادُه، فلكل حسابٍ موضعُ سحبه.
    const { token, since } = pick(DATA.admins, n);
    const device = `00000000-0000-4000-8000-${String(n).padStart(12, '0')}`;
    if (exec.vu.iterationInInstance % 3 === 0) {
        api('/devices/register', token, 'device_write', 'POST', JSON.stringify({
            device_uuid: device, app: 'admin_desktop', platform: 'windows', app_version: '1.0.0-beta.10',
        }));
    } else {
        api(`/sync/pull?since=${since ?? DATA.since}&app=admin_desktop&device_uuid=${device}`, token, 'sync_pull');
    }
    think();
}

export default function () {
    const n = exec.vu.idInTest;
    switch (n % 10) {
        case 0: case 1: return webUser(n);
        case 2: case 3: return teacher(n);
        case 4: case 5: case 6: return guardian(n);
        case 7: case 8: return student(n);
        default: return adminDesktop(n);
    }
}
