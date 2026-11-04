"""Builds the human-review pack in docs/review/ from the live code: the system overview, the database
report (data dictionary) and the ERD diagrams, each in English and in English with Arabic notes, as
HTML + PDF (and the diagrams as SVG + PNG).

    python -I scripts/review/generate_review.py            # migrate a scratch SQLite, dump, render
    python -I scripts/review/generate_review.py --no-render # HTML only (no Chrome)

Needs PHP (backend/vendor installed), Chrome or Edge, and network access to cdn.jsdelivr.net
(Mermaid draws the diagrams in the browser). Nothing touches the real database.
"""

from __future__ import annotations

import argparse
import html
import json
import os
import re
import shutil
import subprocess
import sys
import tempfile
from collections import Counter, defaultdict
from datetime import date
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))
import catalog  # noqa: E402
import narrative  # noqa: E402

ROOT = Path(__file__).resolve().parents[2]
BACKEND = ROOT / 'backend'
OUT = ROOT / 'docs' / 'review'
MERMAID = 'https://cdn.jsdelivr.net/npm/mermaid@11/dist/mermaid.min.js'
BROWSERS = [
    r'C:\Program Files\Google\Chrome\Application\chrome.exe',
    r'C:\Program Files (x86)\Microsoft\Edge\Application\msedge.exe',
    '/usr/bin/google-chrome', '/usr/bin/chromium',
]


# --------------------------------------------------------------------------- facts from the code

def artisan(args: list[str], env: dict) -> str:
    result = subprocess.run(['php', 'artisan', *args], cwd=BACKEND, env=env, capture_output=True, text=True, encoding='utf-8')
    if result.returncode != 0:
        raise SystemExit(f'php artisan {" ".join(args)} failed:\n{result.stdout}\n{result.stderr}')
    return result.stdout


def collect(work: Path) -> dict:
    db = work / 'schema.sqlite'
    db.write_bytes(b'')
    env = {**os.environ, 'DB_CONNECTION': 'sqlite', 'DB_DATABASE': str(db), 'OUT': str(work / 'schema.json')}
    artisan(['migrate', '--force', '--no-interaction'], env)
    dump = (Path(__file__).parent / 'dump_schema.php').as_posix()
    artisan(['tinker', '--execute', f"require '{dump}';"], env)
    facts = json.loads((work / 'schema.json').read_text(encoding='utf-8'))
    facts['routes'] = json.loads(artisan(['route:list', '--json'], env))
    facts['schedule'] = [line.strip() for line in artisan(['schedule:list'], env).splitlines() if line.strip()]
    facts['version'] = latest_version()
    return facts


def latest_version() -> str:
    text = (ROOT / 'docs' / 'VERSION.md').read_text(encoding='utf-8')
    match = re.search(r'^### (\S+) - build (\d+) - (\S+)', text, re.M)
    return f'{match.group(1)} (build {match.group(2)}, {match.group(3)})' if match else 'unknown'


# --------------------------------------------------------------------------- helpers

def esc(value) -> str:
    return html.escape('' if value is None else str(value))


def domain_of() -> dict[str, str]:
    owner = {}
    for key, (*_, tables) in catalog.DOMAINS.items():
        for table in tables:
            owner[table] = key
    return owner


def check_catalog(tables: dict) -> list[str]:
    owner = domain_of()
    problems = [f'table without a domain: {t}' for t in tables if t not in owner]
    problems += [f'table without a description: {t}' for t in tables if t not in catalog.TABLES]
    problems += [f'catalogued table not in the schema: {t}' for t in owner if t not in tables]
    columns = {c['name'] for t in tables.values() for c in t['columns']}
    problems += [f'column without an Arabic label: {c}' for c in sorted(columns) if c not in catalog.COLUMNS]
    return problems


def short_type(column: dict) -> str:
    kind = (column.get('type_name') or column.get('type') or '').lower()
    return re.sub(r'[^a-z0-9_]', '', kind) or 'value'


def fk_map(table: dict) -> dict[str, tuple[str, str]]:
    return {fk['columns'][0]: (fk['foreign_table'], fk['foreign_columns'][0]) for fk in table['foreign'] if len(fk['columns']) == 1}


def unique_columns(table: dict) -> set[str]:
    return {i['columns'][0] for i in table['indexes'] if i['unique'] and len(i['columns']) == 1}


# --------------------------------------------------------------------------- diagrams

def mermaid_er(tables: dict, names: list[str], arabic: bool, with_columns: bool = True) -> str:
    """An erDiagram of `names`; tables they reference from other domains appear as bare boxes."""
    lines = ['erDiagram']
    shown = set(names)
    external = set()
    relations = []
    for name in names:
        table = tables[name]
        fks = fk_map(table)
        for column, (target, _) in fks.items():
            if target not in tables:
                continue
            if target not in shown:
                external.add(target)
            nullable = next((c['nullable'] for c in table['columns'] if c['name'] == column), True)
            left = '|o' if nullable else '||'
            many = '|' if column in unique_columns(table) else '{'
            relations.append(f'    {target} {left}--o{many} {name} : "{column}"')
    for name in names:
        if not with_columns:
            lines.append(f'    {name}')
            continue
        table = tables[name]
        fks = fk_map(table)
        lines.append(f'    {name} {{')
        for column in table['columns']:
            keys = []
            if column['name'] == 'id':
                keys.append('PK')
            if column['name'] in fks:
                keys.append('FK')
            if column['name'] in unique_columns(table) and column['name'] != 'id':
                keys.append('UK')
            key = (' ' + ','.join(keys)) if keys else ''
            note = f' "{catalog.COLUMNS.get(column["name"], "")}"' if arabic else ''
            lines.append(f'        {short_type(column)} {column["name"]}{key}{note}')
        lines.append('    }')
    for name in sorted(external):
        lines.append(f'    {name}')
    lines += sorted(set(relations))
    return '\n'.join(lines)


# Every business table hangs from these two; drawn on the overview they hide everything else.
HUBS = ('institutes', 'users')


def mermaid_overview(tables: dict, arabic: bool) -> str:
    """Tables grouped by domain, joined by their foreign keys — except the links to [HUBS]."""
    lines = ['flowchart LR']
    for key, (en, ar, *_rest, names) in catalog.DOMAINS.items():
        if key == 'framework':
            continue
        label = f'{en} · {ar}' if arabic else en
        lines.append(f'  subgraph {key}["{label}"]')
        lines += [f'    {name}' for name in names if name in tables]
        lines.append('  end')
    edges = set()
    for name, table in tables.items():
        for column, (target, _) in fk_map(table).items():
            if target in HUBS or target == name or target not in tables:
                continue
            if name in domain_of() and domain_of()[name] != 'framework':
                edges.add((target, name))
    lines += [f'  {parent} --> {child}' for parent, child in sorted(edges)]
    return '\n'.join(lines)


def diagrams(tables: dict, arabic: bool) -> list[tuple[str, str, str]]:
    """[(slug, caption, mermaid source)] — the overview, then one diagram per domain."""
    title = 'Overview: business tables by domain (arrow: parent → child; links to institutes and users omitted, every table has them)'
    if arabic:
        title += ' — نظرةٌ عامّة: جداولُ العمل بمجالاتها (السهم من الأصل إلى الفرع، وحُذفت الروابطُ إلى المعهد والمستخدم لأنّ كلَّ جدولٍ يحملها)'
    out = [('overview', title, mermaid_overview(tables, arabic))]
    for key, (en, ar, *_rest, names) in catalog.DOMAINS.items():
        caption = f'{en} — {ar}' if arabic else en
        out.append((key, caption, mermaid_er(tables, [t for t in names if t in tables], arabic)))
    return out


# --------------------------------------------------------------------------- HTML

CSS = """
:root { --ink:#1d2a26; --muted:#5f6f69; --line:#d9e1dd; --soft:#f3f6f4; --brand:#174a3c; --accent:#8a5a2b; }
* { box-sizing: border-box; }
body { margin: 0; color: var(--ink); background: #fff; font: 10.5pt/1.5 "Segoe UI", "Noto Sans", Tahoma, sans-serif; }
main { max-width: 1100px; margin: 0 auto; padding: 28px 32px 40px; }
h1 { font-size: 22pt; color: var(--brand); margin: 0 0 4px; }
h2 { font-size: 15pt; color: var(--brand); border-bottom: 2px solid var(--brand); padding-bottom: 4px; margin: 28px 0 10px; break-after: avoid; }
h3 { font-size: 12pt; margin: 18px 0 6px; break-after: avoid; }
p { margin: 6px 0; }
.sub { color: var(--muted); margin-bottom: 18px; }
.ar { direction: rtl; text-align: right; font-family: "Segoe UI", "Noto Naskh Arabic", Tahoma, sans-serif; color: #2c3d37; }
p.ar, div.ar { background: var(--soft); border-right: 3px solid var(--accent); padding: 6px 10px; border-radius: 4px; }
table { border-collapse: collapse; width: 100%; margin: 8px 0 14px; font-size: 9pt; }
th, td { border: 1px solid var(--line); padding: 4px 6px; text-align: left; vertical-align: top; }
th { background: var(--soft); }
td.ar, th.ar { text-align: right; }
tr { break-inside: avoid; }
code { font-family: Consolas, "Cascadia Mono", monospace; font-size: 8.8pt; }
.tag { display: inline-block; padding: 0 5px; border-radius: 3px; background: #e7efe9; color: var(--brand); font-size: 8pt; margin-right: 2px; }
.fk { color: var(--accent); }
.meta { display: grid; grid-template-columns: repeat(4, 1fr); gap: 8px; margin: 12px 0; }
.meta div { background: var(--soft); border-radius: 6px; padding: 8px 10px; }
.meta b { display: block; font-size: 15pt; color: var(--brand); }
.diagram { break-inside: avoid; margin: 10px 0 18px; text-align: center; }
.diagram .mermaid { overflow: hidden; }
.caption { font-weight: 600; margin: 4px 0; }
.page { break-before: page; }
ul { margin: 4px 0 8px 18px; padding: 0; }
.matrix td { text-align: center; }
.matrix td:first-child { text-align: left; }
@page { size: A4; margin: 14mm 12mm; }
"""


def page(title: str, body: str, landscape: bool = False, mermaid: bool = True) -> str:
    size = '@page { size: A3 landscape; margin: 10mm; }' if landscape else ''
    # A diagram taller than its page is cut across pages: each is scaled to fit one.
    fit = '255mm' if landscape else '235mm'
    script = ''
    if mermaid:
        script = f"""<script src="{MERMAID}"></script>
<script>
mermaid.initialize({{ startOnLoad: false, theme: 'neutral', securityLevel: 'loose', maxTextSize: 900000, maxEdges: 2000,
  er: {{ useMaxWidth: false, layoutDirection: 'TB' }}, flowchart: {{ useMaxWidth: false }} }});
mermaid.run({{ querySelector: '.mermaid' }}).then(() => {{
  document.querySelectorAll('.diagram svg').forEach((svg) => {{
    svg.removeAttribute('height');
    Object.assign(svg.style, {{ width: '100%', height: 'auto', maxWidth: '100%', maxHeight: '{fit}' }});
  }});
  document.body.setAttribute('data-rendered', '1');
}});
</script>"""
    return f"""<!doctype html>
<html lang="en"><head><meta charset="utf-8"><title>{esc(title)}</title>
<style>{CSS}{size}</style></head>
<body><main>{body}</main>{script}</body></html>"""


def ar_block(text: str, arabic: bool) -> str:
    return f'<p class="ar" dir="rtl">{esc(text)}</p>' if arabic and text else ''


def figure(slug: str, caption: str, source: str) -> str:
    return f'<section class="diagram" id="d-{slug}"><div class="caption">{esc(caption)}</div><pre class="mermaid">{esc(source)}</pre></section>'


def database_report(facts: dict, arabic: bool) -> str:
    tables = facts['tables']
    total_columns = sum(len(t['columns']) for t in tables.values())
    total_fks = sum(len(t['foreign']) for t in tables.values())
    figures = {slug: (caption, source) for slug, caption, source in diagrams(tables, arabic)}
    title = 'Nuzuln — Database report' + (' (English, with Arabic notes)' if arabic else '')
    body = [f'<h1>{esc(title)}</h1>',
            f'<div class="sub">Generated {date.today().isoformat()} from the migrations of version {esc(facts["version"])}. '
            'Every table, column, key and relationship below is read from the schema itself.</div>']
    if arabic:
        body.append(ar_block('تقريرُ قاعدة البيانات: مولَّدٌ من الهجرات نفسها، فكلُّ جدولٍ وعمودٍ ومفتاحٍ وعلاقةٍ فيه كما هو في المخطّط. '
                             'تحت كلّ قسمٍ شرحُه بالعربية، وفي جدول الأعمدة تسميةٌ عربية لكلّ عمود.', True))
    body.append(f'<div class="meta"><div><b>{len(tables)}</b>tables</div><div><b>{total_columns}</b>columns</div>'
                f'<div><b>{total_fks}</b>foreign keys</div><div><b>{len(catalog.DOMAINS)}</b>domains</div></div>')

    body.append('<h2>Conventions</h2><ul>'
                '<li><b>Tenancy.</b> Business tables carry <code>institute_id</code> (directly or through their parent); every query is scoped to the active institute.</li>'
                '<li><b>Identity.</b> Synced tables have a <code>uuid</code> generated by the client or server; apps refer to rows by uuid, never by id.</li>'
                '<li><b>Soft deletes.</b> <code>deleted_at</code> marks a deleted row; it stays for sync and audit.</li>'
                '<li><b>Frozen values.</b> Points of recitations, curriculum progress, library loans and badge awards are stored when earned, not recomputed.</li>'
                '<li><b>Keys.</b> <span class="tag">PK</span> primary key, <span class="tag">FK</span> foreign key, <span class="tag">UK</span> unique.</li></ul>')
    if arabic:
        body.append(ar_block('الأعراف: جداولُ العمل تحمل المعهدَ (مباشرةً أو عبر أصلها) وكلُّ استعلامٍ محصورٌ به · الجداولُ المزامَنة لها uuid تشير به التطبيقات · '
                             'deleted_at حذفٌ ليّن يبقى معه الصفّ للمزامنة والتدقيق · نقاطُ التسميع والمنهج والإعارة والأوسمة تُجمَّد عند كسبها ولا يُعاد حسابُها.', True))

    body.append('<h2>Domains</h2><table><tr><th>Domain</th>' + ('<th class="ar">المجال</th>' if arabic else '') + '<th>Tables</th></tr>')
    for key, (en, ar, *_rest, names) in catalog.DOMAINS.items():
        body.append(f'<tr><td><a href="#{key}">{esc(en)}</a></td>' + (f'<td class="ar" dir="rtl">{esc(ar)}</td>' if arabic else '')
                    + f'<td>{", ".join(f"<code>{esc(n)}</code>" for n in names)}</td></tr>')
    body.append('</table>')

    caption, source = figures['overview']
    body.append('<div class="page"></div><h2>Overview diagram</h2>' + figure('overview', caption, source))

    for key, (en, ar, en_summary, ar_summary, names) in catalog.DOMAINS.items():
        body.append(f'<div class="page"></div><h2 id="{key}">{esc(en)}' + (f' — <span dir="rtl">{esc(ar)}</span>' if arabic else '') + '</h2>')
        body.append(f'<p>{esc(en_summary)}</p>' + ar_block(ar_summary, arabic))
        caption, source = figures[key]
        body.append(figure(key, caption, source))
        for name in names:
            if name not in tables:
                continue
            table = tables[name]
            en_purpose, ar_purpose = catalog.TABLES.get(name, ('', ''))
            fks = fk_map(table)
            unique = unique_columns(table)
            body.append(f'<h3><code>{esc(name)}</code></h3><p>{esc(en_purpose)}</p>' + ar_block(ar_purpose, arabic))
            head = '<tr><th>Column</th>' + ('<th class="ar">بالعربية</th>' if arabic else '') + '<th>Type</th><th>Null</th><th>Default</th><th>Keys / references</th></tr>'
            rows = [head]
            for column in table['columns']:
                keys = []
                if column['name'] == 'id':
                    keys.append('<span class="tag">PK</span>')
                if column['name'] in unique and column['name'] != 'id':
                    keys.append('<span class="tag">UK</span>')
                if column['name'] in fks:
                    target, target_col = fks[column['name']]
                    keys.append(f'<span class="tag">FK</span> <span class="fk">→ {esc(target)}.{esc(target_col)}</span>')
                default = column.get('default')
                rows.append(f'<tr><td><code>{esc(column["name"])}</code></td>'
                            + (f'<td class="ar" dir="rtl">{esc(catalog.COLUMNS.get(column["name"], ""))}</td>' if arabic else '')
                            + f'<td><code>{esc(column.get("type") or column.get("type_name"))}</code></td>'
                            + f'<td>{"yes" if column["nullable"] else ""}</td><td><code>{esc(default) if default is not None else ""}</code></td>'
                            + f'<td>{" ".join(keys)}</td></tr>')
            body.append('<table>' + ''.join(rows) + '</table>')
            indexes = [i for i in table['indexes'] if not i['primary']]
            if indexes:
                body.append('<p><b>Indexes:</b> ' + '; '.join(
                    f'<code>{esc(", ".join(i["columns"]))}</code>' + (' (unique)' if i['unique'] else '') for i in indexes) + '</p>')
    return page(title, '\n'.join(body))


def erd_document(facts: dict, arabic: bool) -> str:
    title = 'Nuzuln — Entity-relationship diagrams' + (' (with Arabic column labels)' if arabic else '')
    body = [f'<h1>{esc(title)}</h1><div class="sub">Version {esc(facts["version"])} · generated {date.today().isoformat()} from the schema.</div>']
    if arabic:
        body.append(ar_block('مخطّطاتُ الكيانات والعلاقات: نظرةٌ عامّة على جداول العمل، ثم مخطّطٌ لكلّ مجالٍ بأعمدته وتسميتها العربية. '
                             'الجداولُ المشار إليها من مجالٍ آخر تظهر صناديقَ بلا أعمدة.', True))
    pages = diagrams(facts['tables'], arabic)
    body.append('<h2>Diagrams</h2><ol>' + ''.join(f'<li>{esc(caption.split(" (")[0])}</li>' for _, caption, _ in pages) + '</ol>'
                "<p>Crow's-foot notation: <code>||</code> exactly one, <code>|o</code> zero or one, <code>o{</code> zero or many. "
                'Boxes without columns are tables of another domain. Each diagram is also in <code>erd/en/</code> and <code>erd/en-ar/</code> as SVG and PNG.</p>')
    for slug, caption, source in pages:
        body.append('<div class="page"></div>' + figure(slug, caption, source))
    return page(title, '\n'.join(body), landscape=True)


def system_overview(facts: dict, arabic: bool) -> str:
    return narrative.render(facts, arabic, page=page, esc=esc, ar_block=ar_block, figure=figure)


# --------------------------------------------------------------------------- rendering

def browser() -> str:
    for candidate in BROWSERS:
        if Path(candidate).exists():
            return candidate
    found = shutil.which('chrome') or shutil.which('msedge') or shutil.which('chromium')
    if not found:
        raise SystemExit('No Chrome or Edge found for rendering; rerun with --no-render.')
    return found


def chrome(args: list[str], url: Path) -> subprocess.CompletedProcess:
    profile = tempfile.mkdtemp(prefix='nuzuln-review-')
    try:
        return subprocess.run([browser(), '--headless=new', '--disable-gpu', '--no-first-run', f'--user-data-dir={profile}',
                               '--virtual-time-budget=60000', '--run-all-compositor-stages-before-draw', *args, url.as_uri()],
                              capture_output=True, text=True, encoding='utf-8', timeout=300)
    finally:
        shutil.rmtree(profile, ignore_errors=True)


def to_pdf(source: Path) -> None:
    target = source.with_suffix('.pdf')
    chrome(['--no-pdf-header-footer', f'--print-to-pdf={target}'], source)
    if not target.exists():
        raise SystemExit(f'PDF not produced for {source.name}')


def export_svgs(source: Path, folder: Path) -> list[Path]:
    """Renders the page, lifts each diagram's SVG into its own file, then shoots a PNG of it."""
    dom = chrome(['--dump-dom'], source).stdout
    folder.mkdir(parents=True, exist_ok=True)
    written = []
    for match in re.finditer(r'<section class="diagram" id="d-([\w-]+)">.*?(<svg.*?</svg>)', dom, re.S):
        slug, svg = match.group(1), match.group(2)
        if 'xmlns=' not in svg[:200]:
            svg = svg.replace('<svg', '<svg xmlns="http://www.w3.org/2000/svg"', 1)
        path = folder / f'{slug}.svg'
        path.write_text('<?xml version="1.0" encoding="UTF-8"?>\n' + svg, encoding='utf-8')
        written.append(path)
        width, height = svg_size(svg)
        holder = folder / f'.{slug}.html'
        holder.write_text(f'<!doctype html><meta charset="utf-8"><style>html,body{{margin:0;background:#fff}}</style>{svg}', encoding='utf-8')
        chrome([f'--window-size={width},{height}', '--hide-scrollbars', f'--screenshot={folder / (slug + ".png")}'], holder)
        holder.unlink()
    return written


def svg_size(svg: str) -> tuple[int, int]:
    box = re.search(r'viewBox="[-\d.]+ [-\d.]+ ([\d.]+) ([\d.]+)"', svg)
    if not box:
        return 1600, 1200
    width, height = float(box.group(1)), float(box.group(2))
    return int(width) + 20, int(height) + 20


# --------------------------------------------------------------------------- main

def main() -> None:
    parser = argparse.ArgumentParser()
    parser.add_argument('--no-render', action='store_true', help='write the HTML only')
    parser.add_argument('--facts', type=Path, help='reuse a facts JSON instead of migrating')
    options = parser.parse_args()

    with tempfile.TemporaryDirectory() as scratch:
        facts = json.loads(options.facts.read_text(encoding='utf-8')) if options.facts else collect(Path(scratch))

    problems = check_catalog(facts['tables'])
    if problems:
        raise SystemExit('Catalog out of date with the schema:\n  ' + '\n  '.join(problems))

    OUT.mkdir(parents=True, exist_ok=True)
    (OUT / 'erd').mkdir(exist_ok=True)
    documents = []
    for suffix, arabic in (('en', False), ('en-ar', True)):
        for name, build in (('system-overview', system_overview), ('database-report', database_report)):
            path = OUT / f'{name}.{suffix}.html'
            path.write_text(build(facts, arabic), encoding='utf-8')
            documents.append(path)
        erd = OUT / 'erd' / f'ERD.{suffix}.html'
        erd.write_text(erd_document(facts, arabic), encoding='utf-8')
        documents.append(erd)

    if options.no_render:
        print('\n'.join(str(p.relative_to(ROOT)) for p in documents))
        return

    for path in documents:
        to_pdf(path)
        print('pdf  ', path.with_suffix('.pdf').relative_to(ROOT))
    for suffix in ('en', 'en-ar'):
        for svg in export_svgs(OUT / 'erd' / f'ERD.{suffix}.html', OUT / 'erd' / suffix):
            print('svg  ', svg.relative_to(ROOT))


if __name__ == '__main__':
    main()
