"""Builds the Nuzuln load-test report (one self-contained HTML page) from loadtest/run.ps1 results.

    python loadtest/report.py --out docs/load-test/index.html "قبل=results/A" "بعد=results/B" [--narrative notes.html]

Each "label=folder" is one run of the ladder (one server configuration). The page compares them level by
level: response times, throughput, failures, and the server's CPU and memory. Digits stay Latin.
"""
import argparse
import csv
import html
import json
import math
import pathlib
import statistics

SLO_API_MS = 1000
SLO_ERRORS = 0.01

SCREENS = [
    ('web_page', 'صفحات اللوحة'),
    ('web_login', 'دخول اللوحة'),
    ('teacher', 'تطبيق الأستاذ'),
    ('guardian', 'تطبيق ولي الأمر'),
    ('student', 'تطبيق الطالب'),
    ('sync_pull', 'مزامنة الإدارة'),
    ('device_write', 'تسجيل جهاز (كتابة)'),
]


def load_run(label, folder):
    folder = pathlib.Path(folder)
    meta = json.loads(folder.joinpath('meta.json').read_text(encoding='utf-8-sig'))
    levels = []
    for level in meta['levels']:
        vus = level['vus']
        summary = folder / f'level-{vus}.json'
        if not summary.exists():
            continue
        m = json.loads(summary.read_text(encoding='utf-8-sig'))['metrics']
        d = m['http_req_duration']
        row = {
            'vus': vus,
            'reqs': m['http_reqs']['count'],
            'rps': m['http_reqs']['rate'],
            'avg': d['avg'], 'med': d['med'], 'p90': d['p(90)'], 'p95': d['p(95)'], 'p99': d['p(99)'], 'max': d['max'],
            'failed': m['http_req_failed']['value'],
            'limited': m.get('rate_limited', {}).get('count', 0),
            'screens': {},
        }
        for key, _ in SCREENS:
            sub = m.get(f'http_req_duration{{screen:{key}}}')
            if sub:
                row['screens'][key] = sub['p(95)']
        row.update(system_stats(folder / f'system-{vus}.csv'))
        levels.append(row)
    return {'label': label, 'meta': meta, 'levels': levels}


def system_stats(path):
    if not path.exists():
        return {}
    rows = [r for r in csv.DictReader(path.open(encoding='utf-8-sig')) if r.get('cpu_total')]
    if len(rows) < 4:
        return {}
    # The hold phase: drop the ramp-up quarter and the ramp-down tail.
    hold = rows[len(rows) // 4: max(len(rows) // 4 + 1, int(len(rows) * 0.9))]
    num = lambda key: [float(r[key]) for r in hold if r[key] not in ('', None)]
    return {
        'cpu': statistics.mean(num('cpu_total')),
        'cpu_max': max(num('cpu_total')),
        'server_cpu': statistics.mean(num('server_cpu')),
        'k6_cpu': statistics.mean(num('k6_cpu')),
        'mem_free_min': min(num('mem_available_mb')),
        'server_mem': max(num('server_mem_mb')),
    }


def capacity(run):
    """The largest level that kept every promise: p95 under 1 s and failures under 1%."""
    ok = [l['vus'] for l in run['levels'] if l['p95'] <= SLO_API_MS and l['failed'] < SLO_ERRORS]
    return max(ok) if ok else None


def nice_max(value):
    if value <= 0:
        return 1
    exp = 10 ** math.floor(math.log10(value))
    for step in (1, 1.2, 1.5, 2, 2.5, 3, 4, 5, 6, 8, 10):
        if value <= step * exp:
            return step * exp
    return 10 * exp


def fmt(value, unit=''):
    if value is None:
        return '—'
    if unit == '%':
        return f'{value * 100:.2f}%'
    if unit == 'ms':
        return f'{value:,.0f} ms' if value < 10000 else f'{value / 1000:,.1f} s'
    if isinstance(value, float):
        return f'{value:,.1f}'
    return f'{value:,}'


def line_chart(chart_id, title, runs, key, unit, ref=None, ref_label=None):
    """An SVG line chart: concurrent users on x (ordinal steps), one line per run, a dashed limit line."""
    levels = sorted({l['vus'] for r in runs for l in r['levels']})
    width, height = 720, 300
    left, right, top, bottom = 64, 108, 20, 46
    plot_w, plot_h = width - left - right, height - top - bottom
    values = [l[key] for r in runs for l in r['levels'] if l.get(key) is not None]
    peak = max(values + ([ref] if ref else [])) if values else 1
    if unit == '%':
        peak = max(peak, 0.02)
    y_max = nice_max(peak * 1.08)
    x = lambda i: left + (plot_w * i / max(1, len(levels) - 1))
    y = lambda v: top + plot_h - plot_h * (v / y_max)
    tick_fmt = (lambda v: f'{v * 100:.0f}%') if unit == '%' else (lambda v: f'{v:,.0f}')

    parts = [f'<svg viewBox="0 0 {width} {height}" role="img" aria-labelledby="{chart_id}-t" class="chart">',
             f'<title id="{chart_id}-t">{html.escape(title)}</title>']
    for i in range(6):
        v = y_max * i / 5
        parts.append(f'<line class="grid" x1="{left}" x2="{left + plot_w}" y1="{y(v):.1f}" y2="{y(v):.1f}"/>')
        parts.append(f'<text class="tick" x="{left - 8}" y="{y(v) + 4:.1f}" text-anchor="end">{tick_fmt(v)}</text>')
    parts.append(f'<line class="axis" x1="{left}" x2="{left + plot_w}" y1="{top + plot_h}" y2="{top + plot_h}"/>')
    for i, vus in enumerate(levels):
        parts.append(f'<text class="tick" x="{x(i):.1f}" y="{top + plot_h + 18}" text-anchor="middle">{vus:,}</text>')
    parts.append(f'<text class="axis-title" x="{left + plot_w / 2:.1f}" y="{height - 6}" text-anchor="middle">المستخدمون المتزامنون</text>')
    if ref is not None and ref <= y_max:
        parts.append(f'<line class="limit" x1="{left}" x2="{left + plot_w}" y1="{y(ref):.1f}" y2="{y(ref):.1f}"/>')
        parts.append(f'<text class="limit-label" x="{left + plot_w + 6}" y="{y(ref) + 4:.1f}">{html.escape(ref_label or "")}</text>')

    for index, run in enumerate(runs):
        pts = [(levels.index(l['vus']), l[key]) for l in run['levels'] if l.get(key) is not None]
        if not pts:
            continue
        path = ' '.join(f'{"M" if j == 0 else "L"}{x(i):.1f},{y(min(v, y_max)):.1f}' for j, (i, v) in enumerate(pts))
        parts.append(f'<path class="line s{index + 1}" d="{path}"/>')
        for i, v in pts:
            parts.append(f'<circle class="dot s{index + 1}" cx="{x(i):.1f}" cy="{y(min(v, y_max)):.1f}" r="4"/>')
        last_i, last_v = pts[-1]
        parts.append(f'<text class="direct s{index + 1}" x="{x(last_i) + 8:.1f}" y="{y(min(last_v, y_max)) + 4:.1f}">{html.escape(run["label"])}</text>')

    # Hover columns: one invisible band per level carrying every run's value.
    band = plot_w / max(1, len(levels) - 1)
    for i, vus in enumerate(levels):
        rows = []
        for run in runs:
            match = next((l for l in run['levels'] if l['vus'] == vus), None)
            rows.append(f'{run["label"]}|{fmt(match.get(key), unit) if match else "—"}')
        data = html.escape(';'.join(rows), quote=True)
        parts.append(f'<rect class="hit" x="{x(i) - band / 2:.1f}" y="{top}" width="{band:.1f}" height="{plot_h}" '
                     f'data-x="{x(i):.1f}" data-title="{vus:,} مستخدم" data-rows="{data}"/>')
    parts.append(f'<line class="crosshair" x1="0" x2="0" y1="{top}" y2="{top + plot_h}" hidden/>')
    parts.append('</svg>')
    legend = ''.join(f'<span class="key"><i class="sw s{i + 1}"></i>{html.escape(r["label"])}</span>' for i, r in enumerate(runs))
    return (f'<figure class="figure" id="{chart_id}"><figcaption><h3>{html.escape(title)}</h3>'
            f'<div class="legend">{legend}</div></figcaption><div class="plot">{"".join(parts)}'
            f'<div class="tip" role="status" hidden></div></div></figure>')


def level_table(run):
    head = ('<tr><th>المستخدمون</th><th>طلب/ثانية</th><th>الوسيط</th><th>p95</th><th>p99</th><th>الأخطاء</th>'
            '<th>معالج الجهاز</th><th>معالج الخادم</th><th>ذاكرة الخادم</th><th>الحكم</th></tr>')
    body = []
    for l in run['levels']:
        verdict = ('<span class="pill bad">انهيار</span>' if l['failed'] > 0.10 or l['p95'] > 10000 else
                   '<span class="pill warn">أخطاء</span>' if l['failed'] >= SLO_ERRORS else
                   '<span class="pill warn">بطء</span>' if l['p95'] > SLO_API_MS else
                   '<span class="pill good">يتحمّل</span>')
        body.append(
            f'<tr><td>{l["vus"]:,}</td><td>{l["rps"]:,.0f}</td><td>{fmt(l["med"], "ms")}</td><td>{fmt(l["p95"], "ms")}</td>'
            f'<td>{fmt(l["p99"], "ms")}</td><td>{fmt(l["failed"], "%")}</td>'
            f'<td>{fmt(l.get("cpu"))}%</td><td>{fmt(l.get("server_cpu"))}%</td>'
            f'<td>{fmt(l.get("server_mem"))} MB</td><td>{verdict}</td></tr>')
    return f'<div class="table-wrap"><table>{head}{"".join(body)}</table></div>'


def screens_table(run):
    head = '<tr><th>الشاشة</th>' + ''.join(f'<th>{l["vus"]:,}</th>' for l in run['levels']) + '</tr>'
    body = []
    for key, name in SCREENS:
        cells = []
        for l in run['levels']:
            v = l['screens'].get(key)
            limit = 2000 if key in ('web_page', 'sync_pull') else 3000 if key == 'web_login' else SLO_API_MS
            cls = '' if v is None else 'ok' if v <= limit else 'slow' if v <= limit * 5 else 'down'
            cells.append(f'<td class="cell {cls}">{fmt(v, "ms")}</td>')
        body.append(f'<tr><th scope="row">{name}</th>{"".join(cells)}</tr>')
    return f'<div class="table-wrap"><table class="screens">{head}{"".join(body)}</table></div>'


STYLE = """
/* Layout: one reading column; charts in a two-up grid that stacks on phones. */
:root {
  --bg: #F3F5F2; --raised: #FFFFFF; --sunken: #E6ECE7; --line: #C9D3CC;
  --ink: #0E2420; --muted: #4D605A; --accent: #134236; --bronze: #6E5440;
  --s1: #2a78d6; --s2: #eb6834; --grid: #E1E6E2; --axis: #9FB0A8;
  --good: #0f7a3a; --good-bg: #DDF0E3; --warn: #8a5a00; --warn-bg: #FBEFD2; --bad: #B42323; --bad-bg: #F8DEDC;
  --display: "Reem Kufi", "IBM Plex Sans Arabic", system-ui, sans-serif;
  --body: "IBM Plex Sans Arabic", "Segoe UI", system-ui, sans-serif;
}
@media (prefers-color-scheme: dark) { :root:not([data-theme="light"]) {
  --bg: #0A241F; --raised: #12352E; --sunken: #071A16; --line: #2C5649;
  --ink: #EEF1EC; --muted: #A8BBB2; --accent: #D6BC9C; --bronze: #D6BC9C;
  --s1: #3987e5; --s2: #d95926; --grid: #1E453C; --axis: #4B7366;
  --good: #7fd9a0; --good-bg: #123F2C; --warn: #f2c66b; --warn-bg: #3D3214; --bad: #ff9a92; --bad-bg: #4A1F1C;
  color-scheme: dark; } }
:root[data-theme="dark"] {
  --bg: #0A241F; --raised: #12352E; --sunken: #071A16; --line: #2C5649;
  --ink: #EEF1EC; --muted: #A8BBB2; --accent: #D6BC9C; --bronze: #D6BC9C;
  --s1: #3987e5; --s2: #d95926; --grid: #1E453C; --axis: #4B7366;
  --good: #7fd9a0; --good-bg: #123F2C; --warn: #f2c66b; --warn-bg: #3D3214; --bad: #ff9a92; --bad-bg: #4A1F1C;
  color-scheme: dark; }
body { background: var(--bg); color: var(--ink); font-family: var(--body); font-size: 15.5px; line-height: 1.75; }
.page { max-width: 1080px; margin-inline: auto; padding-inline: 20px; padding-block: 40px 64px; display: grid; gap: 40px; }
h1, h2, h3 { font-family: var(--display); text-wrap: balance; line-height: 1.3; margin: 0; font-weight: 600; }
h1 { font-size: clamp(28px, 4.4vw, 40px); color: var(--accent); }
h2 { font-size: 23px; }
h3 { font-size: 16px; font-family: var(--body); font-weight: 600; }
p { margin: 0; max-width: 68ch; }
.eyebrow { color: var(--bronze); font-size: 13px; letter-spacing: .02em; font-weight: 600; }
header { display: grid; gap: 10px; }
.lede { color: var(--muted); font-size: 17px; }
section { display: grid; gap: 16px; min-width: 0; }
.tiles { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 12px; }
.tile { background: var(--raised); border: 1px solid var(--line); border-radius: 10px; padding: 16px 18px; display: grid; gap: 4px; }
.tile .label { color: var(--muted); font-size: 13px; }
.tile .value { font-family: var(--display); font-size: 30px; color: var(--ink); line-height: 1.2; }
.tile .note { color: var(--muted); font-size: 13px; }
.grid-2 { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 460px), 1fr)); gap: 16px; }
.figure { margin: 0; background: var(--raised); border: 1px solid var(--line); border-radius: 10px; padding: 14px 14px 8px; display: grid; gap: 8px; min-width: 0; }
.figure figcaption { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 8px 16px; align-items: baseline; }
.legend { display: flex; gap: 14px; flex-wrap: wrap; font-size: 13px; color: var(--muted); }
.key { display: inline-flex; gap: 6px; align-items: center; }
.sw { width: 14px; height: 3px; border-radius: 2px; display: inline-block; }
.sw.s1 { background: var(--s1); } .sw.s2 { background: var(--s2); }
.plot { position: relative; direction: ltr; }
.chart { width: 100%; height: auto; display: block; font-family: var(--body); }
.chart .grid { stroke: var(--grid); stroke-width: 1; }
.chart .axis { stroke: var(--axis); stroke-width: 1; }
.chart .tick { fill: var(--muted); font-size: 11px; font-variant-numeric: tabular-nums; }
.chart .axis-title { fill: var(--muted); font-size: 12px; }
.chart .limit { stroke: var(--bad); stroke-width: 1.5; stroke-dasharray: 5 4; }
.chart .limit-label { fill: var(--bad); font-size: 11px; }
.chart .line { fill: none; stroke-width: 2; stroke-linejoin: round; stroke-linecap: round; }
.chart .line.s1, .chart .dot.s1 { stroke: var(--s1); } .chart .line.s2, .chart .dot.s2 { stroke: var(--s2); }
.chart .dot { fill: var(--raised); stroke-width: 2; }
.chart .direct { font-size: 12px; font-weight: 600; fill: var(--ink); }
.chart .hit { fill: transparent; cursor: crosshair; }
.chart .crosshair { stroke: var(--axis); stroke-width: 1; }
.tip { position: absolute; top: 8px; background: var(--raised); color: var(--ink); border: 1px solid var(--line); border-radius: 8px;
  padding: 8px 10px; font-size: 12.5px; box-shadow: 0 6px 18px rgba(0,0,0,.14); pointer-events: none; direction: rtl; min-width: 150px; }
.tip strong { display: block; margin-bottom: 2px; }
.tip .row { display: flex; justify-content: space-between; gap: 12px; font-variant-numeric: tabular-nums; }
.tip .row span:last-child { direction: ltr; unicode-bidi: isolate; }
.table-wrap { overflow-x: auto; border: 1px solid var(--line); border-radius: 10px; background: var(--raised); }
table { border-collapse: collapse; width: 100%; font-variant-numeric: tabular-nums; font-size: 14px; }
th, td { padding: 9px 12px; text-align: right; border-bottom: 1px solid var(--line); white-space: nowrap; }
td { unicode-bidi: plaintext; }
tr:last-child td, tr:last-child th { border-bottom: 0; }
thead th, tr:first-child th { background: var(--sunken); color: var(--muted); font-weight: 600; font-size: 13px; }
.screens th[scope="row"] { font-weight: 500; }
.cell.ok { color: var(--good); } .cell.slow { color: var(--warn); background: var(--warn-bg); } .cell.down { color: var(--bad); background: var(--bad-bg); font-weight: 600; }
.pill { font-size: 12.5px; font-weight: 600; padding: 2px 10px; border-radius: 999px; }
.pill.good { color: var(--good); background: var(--good-bg); } .pill.warn { color: var(--warn); background: var(--warn-bg); } .pill.bad { color: var(--bad); background: var(--bad-bg); }
.facts { display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 8px 24px; margin: 0; }
.facts div { display: grid; gap: 2px; border-top: 1px solid var(--line); padding-top: 8px; min-width: 0; }
.facts dt { color: var(--muted); font-size: 13px; } .facts dd { margin: 0; }
.prose { display: grid; gap: 12px; }
.prose ul, .prose ol { margin: 0; padding-inline-start: 22px; display: grid; gap: 6px; max-width: 72ch; }
code { font-family: ui-monospace, "Cascadia Code", Consolas, monospace; font-size: .9em; background: var(--sunken); padding: 1px 5px; border-radius: 4px; direction: ltr; unicode-bidi: embed; }
footer { color: var(--muted); font-size: 13px; border-top: 1px solid var(--line); padding-top: 16px; }
"""

SCRIPT = """
document.querySelectorAll('.figure').forEach(function (fig) {
  var svg = fig.querySelector('svg'), tip = fig.querySelector('.tip'), cross = svg.querySelector('.crosshair');
  function show(rect) {
    var rows = rect.dataset.rows.split(';').map(function (r) { var p = r.split('|');
      return '<div class="row"><span>' + p[0] + '</span><span>' + p[1] + '</span></div>'; }).join('');
    tip.innerHTML = '<strong>' + rect.dataset.title + '</strong>' + rows;
    tip.hidden = false;
    var x = parseFloat(rect.dataset.x), box = svg.viewBox.baseVal, scale = svg.clientWidth / box.width;
    cross.setAttribute('x1', x); cross.setAttribute('x2', x); cross.hidden = false;
    var px = x * scale, w = tip.offsetWidth;
    tip.style.left = Math.max(0, Math.min(svg.clientWidth - w, px > svg.clientWidth / 2 ? px - w - 12 : px + 12)) + 'px';
  }
  function hide() { tip.hidden = true; cross.hidden = true; }
  svg.querySelectorAll('.hit').forEach(function (r) {
    r.addEventListener('mouseenter', function () { show(r); });
    r.addEventListener('click', function () { show(r); });
  });
  svg.addEventListener('mouseleave', hide);
});
"""


def build(runs, narrative):
    first = runs[0]['meta']
    tiles = []
    for index, run in enumerate(runs):
        cap = capacity(run)
        at = next((l for l in run['levels'] if l['vus'] == 500), None)
        tiles.append(
            f'<div class="tile"><span class="label"><i class="sw s{index + 1}"></i> {html.escape(run["label"])}: يتحمّل حتى</span>'
            f'<span class="value">{fmt(cap) if cap else "أقلّ من " + fmt(run["levels"][0]["vus"])} مستخدم</span>'
            f'<span class="note">متزامنين بزمن p95 دون ثانية وأخطاء دون 1%</span></div>')
        if at:
            tiles.append(
                f'<div class="tile"><span class="label"><i class="sw s{index + 1}"></i> {html.escape(run["label"])}: عند 500 مستخدم</span>'
                f'<span class="value"><bdi>{fmt(at["failed"], "%")}</bdi> أخطاء</span>'
                f'<span class="note">p95 <bdi>{fmt(at["p95"], "ms")}</bdi> · {at["reqs"]:,} طلباً في المستوى</span></div>')

    charts = [
        line_chart('p95', 'زمن الاستجابة p95 (95% من الطلبات أسرع منه)', runs, 'p95', 'ms', SLO_API_MS, 'حدّ الثانية'),
        line_chart('med', 'الزمن الوسيط للطلب', runs, 'med', 'ms'),
        line_chart('rps', 'الإنتاجية (طلب في الثانية)', runs, 'rps', ''),
        line_chart('err', 'نسبة الطلبات الفاشلة', runs, 'failed', '%', SLO_ERRORS, 'حدّ 1%'),
    ]
    if any('cpu' in l for r in runs for l in r['levels']):
        charts += [line_chart('cpu', 'استهلاك معالج الجهاز كلّه (%)', runs, 'cpu', ''),
                   line_chart('mem', 'ذاكرة الخادم (Apache مع PHP) بالميغابايت', runs, 'server_mem', '')]

    tables = ''.join(
        f'<section><h2>{html.escape(r["label"])}: المستويات واحداً واحداً</h2>{level_table(r)}'
        f'<h3>زمن p95 لكل شاشة</h3>{screens_table(r)}</section>' for r in runs)

    facts = [
        ('الجهاز', f'{first["cpu"]} · {first["cores"]} أنوية / {first["threads"]} خيطاً · {first["memory_gb"]} GB'),
        ('الخادم', 'Apache 2.4 (mpm_winnt، 400 خيط) + PHP 8.4 مع OPcache · Laravel 13 · SQLite بوضع WAL'),
        ('البيانات', 'نسخة العرض: 3 معاهد · 151 طالباً · 263 أستاذاً · 302 وليّ أمر · 22,627 تسميعاً'),
        ('كل مستوى', f'صعودٌ {first["ramp"]} ثم ثباتٌ {first["hold"]} ثم نزول 10 ثوانٍ'),
        ('أداة القياس', f'{first["k6"]} على الجهاز نفسه'),
        ('العنوان', first['base_url']),
    ]
    facts_html = ''.join(f'<div><dt>{k}</dt><dd>{html.escape(str(v))}</dd></div>' for k, v in facts)

    return f"""<title>قدرة نزلاً على التحمّل</title>
<meta charset="utf-8">
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans+Arabic:wght@400;500;600&family=Reem+Kufi:wght@500;600&display=swap">
<style>{STYLE}</style>
<div class="page" dir="rtl" lang="ar">
<header>
  <span class="eyebrow">اختبار الحمل بـ k6 · {html.escape(first["started"][:10])}</span>
  <h1>قدرة نزلاً على التحمّل</h1>
  <p class="lede">كم مستخدماً يعمل في اللوحة والتطبيقات في الوقت نفسه قبل أن يبطؤ النظام؟ حاكينا 100 ثم 200 ثم 500 ثم 1,000 مستخدم وما فوقها،
  بمزيجٍ يشبه يومَ دوام: مديرون في اللوحة، وأساتذة وأولياء أمور وطلاب في التطبيق، وبرنامج الإدارة يزامن.</p>
</header>
<section><div class="tiles">{''.join(tiles)}</div></section>
{narrative}
<section><h2>المخططات</h2><p>كل نقطة مستوى من مستويات الاختبار. مرّر المؤشر (أو انقر) على أي مستوى لترى قيمه.</p>
<div class="grid-2">{''.join(charts)}</div></section>
{tables}
<section><h2>بيئة الاختبار</h2><dl class="facts">{facts_html}</dl>
<p>المستخدمون الافتراضيون: 20% في اللوحة، 20% أساتذة، 30% أولياء أمور، 20% طلاب، 10% برنامج الإدارة (مزامنة وكتابة).
كل مستخدم يفتح شاشة ثم يقرؤها 2 إلى 6 ثوانٍ، وهذا أقسى من الاستعمال الحقيقي، فالأرقام هنا حدٌّ أدنى.</p></section>
<footer>أُنشئت الصفحة بـ <code>loadtest/report.py</code> من نتائج <code>loadtest/run.ps1</code>. السيناريو في <code>loadtest/scenario.js</code>.</footer>
</div>
<script>{SCRIPT}</script>
"""


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument('runs', nargs='+', help='label=results-folder')
    parser.add_argument('--out', required=True)
    parser.add_argument('--narrative', help='an HTML fragment with findings, placed under the tiles')
    parser.add_argument('--data', help='also write the parsed numbers here as JSON')
    args = parser.parse_args()

    runs = [load_run(*spec.split('=', 1)) for spec in args.runs]
    narrative = pathlib.Path(args.narrative).read_text(encoding='utf-8') if args.narrative else ''
    out = pathlib.Path(args.out)
    out.parent.mkdir(parents=True, exist_ok=True)
    out.write_text(build(runs, narrative), encoding='utf-8')
    if args.data:
        pathlib.Path(args.data).write_text(json.dumps(runs, ensure_ascii=False, indent=1), encoding='utf-8')
    for run in runs:
        print(run['label'], 'capacity:', capacity(run), 'levels:', [l['vus'] for l in run['levels']])


if __name__ == '__main__':
    main()
