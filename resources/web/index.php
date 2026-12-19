<?php

declare(strict_types=1);

// Router for `php -S`, started by `archaeo serve` (D18).
// Routes: / (page), /data.json (file tree for the maps), /fossils.json (fossil map and list), /d3.min.js.
// Never `return false`: the built-in server would then serve the host project's files, source included.

use CodeArchaeology\Project\Config;
use CodeArchaeology\Project\InvalidConfig;
use CodeArchaeology\Project\Project;
use CodeArchaeology\Storage\Database;
use CodeArchaeology\Web\AgeMapData;
use CodeArchaeology\Web\FossilsData;

// The router runs outside the host's bootstrap, and the classes it needs use nothing but PDO.
spl_autoload_register(static function (string $class): void {
    $file = __DIR__ . '/../../src/' . str_replace('\\', '/', substr($class, strlen('CodeArchaeology\\'))) . '.php';
    if (str_starts_with($class, 'CodeArchaeology\\') && is_file($file)) {
        require $file;
    }
});

$route = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$text = static function (int $status, string $message): void {
    http_response_code($status);
    header('Content-Type: text/plain; charset=utf-8');
    echo $message;
};

if ($route === '/d3.min.js') {
    header('Content-Type: text/javascript; charset=utf-8');
    readfile(__DIR__ . '/d3.min.js');
} elseif ($route === '/data.json' || $route === '/fossils.json') {
    $db = getenv('ARCHAEO_DB');
    $root = getenv('ARCHAEO_ROOT');
    if (!is_string($db) || !is_file($db) || !is_string($root)) {
        $text(500, 'No dig database given. Start the age map with `vendor/bin/archaeo serve`.');
    } else {
        try {
            $dig = Database::openReadOnly($db);
            $now = new DateTimeImmutable();
            $data = $route === '/data.json'
                ? AgeMapData::tree($dig->pdo, $now)
                : FossilsData::build($dig, Config::load(new Project($root)), $now);
            header('Content-Type: application/json');
            echo json_encode($data, JSON_THROW_ON_ERROR);
        } catch (InvalidConfig $e) {
            $text(500, $e->getMessage());
        }
    }
} elseif ($route === '/') {
    header('Content-Type: text/html; charset=utf-8');
    // Static page; all data goes into the DOM via textContent / d3 .text(), never as HTML.
    echo <<<'HTML'
        <!doctype html>
        <html lang="en">
        <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>Code Archaeology</title>
        <style>
          :root { --bg: #faf7f2; --fg: #2b2620; --muted: #7a7064; --line: #d8cfc2; --none: #ccc; --field: #fff;
                  --accent: #8a4b16; --high: #8a4b16; --medium: #b7791f; --low: #9a9184; }
          @media (prefers-color-scheme: dark) {
            :root { --bg: #1d1a17; --fg: #ece5da; --muted: #a39887; --line: #3a342d; --none: #555; --field: #26221e;
                    --accent: #e0a458; --high: #e0a458; --medium: #c9a15a; --low: #8c8274; }
          }
          * { box-sizing: border-box; }
          body { margin: 0; font: 13px/1.4 system-ui, sans-serif; background: var(--bg); color: var(--fg); }
          header { display: flex; flex-wrap: wrap; gap: 8px 24px; align-items: center; padding: 10px 16px 0; }
          h1 { font-size: 16px; margin: 0; }
          nav { display: flex; gap: 4px; }
          nav a { color: var(--muted); text-decoration: none; padding: 6px 10px; border-bottom: 2px solid transparent; }
          nav a[aria-current="page"] { color: var(--fg); border-bottom-color: var(--accent); font-weight: 600; }
          .bar { display: flex; flex-wrap: wrap; gap: 8px 16px; align-items: center; padding: 10px 16px; }
          .hint { color: var(--muted); margin: 0; }
          .legend { display: flex; align-items: center; gap: 8px; margin-left: auto; }
          .ramp { width: 180px; height: 10px; border-radius: 2px; }
          .treemap { position: relative; margin: 0 16px 16px; }
          .treemap svg { display: block; }
          .folder { fill: none; stroke: var(--line); }
          .folder-label { fill: var(--muted); font-size: 11px; }
          .file-label { font-size: 11px; pointer-events: none; }
          #tip { position: fixed; pointer-events: none; background: var(--fg); color: var(--bg); padding: 6px 8px;
                 border-radius: 4px; font-size: 12px; white-space: pre; display: none; }
          .empty { padding: 32px 16px; color: var(--muted); }
          input, select, button { font: inherit; color: var(--fg); background: var(--field); border: 1px solid var(--line); border-radius: 6px; }
          input[type="search"] { flex: 1 1 260px; max-width: 420px; padding: 6px 10px; }
          select { padding: 6px 8px; }
          .seg { display: inline-flex; }
          .seg button { padding: 6px 12px; cursor: pointer; }
          .seg button:first-child { border-radius: 6px 0 0 6px; }
          .seg button:last-child { border-radius: 0 6px 6px 0; border-left: 0; }
          .seg button[aria-pressed="true"] { background: var(--accent); border-color: var(--accent); color: var(--bg); }
          :focus-visible { outline: 2px solid var(--accent); outline-offset: 1px; }
          #view-fossils .hint { padding: 0 16px 8px; }
          .table-wrap { overflow-x: auto; margin: 0 16px; }
          table { border-collapse: collapse; width: 100%; }
          th, td { text-align: left; padding: 6px 10px; border-bottom: 1px solid var(--line); white-space: nowrap; }
          th { color: var(--muted); font-weight: 600; position: sticky; top: 0; background: var(--bg); }
          td.fqn { font-family: ui-monospace, monospace; white-space: normal; word-break: break-all; }
          td.loc { font-family: ui-monospace, monospace; color: var(--muted); }
          .badge { display: inline-block; padding: 1px 8px; border-radius: 999px; font-size: 11px; font-weight: 600; color: var(--bg); }
          .badge.high { background: var(--high); } .badge.medium { background: var(--medium); } .badge.low { background: var(--low); }
          #count { padding: 10px 16px 24px; }
        </style>
        </head>
        <body>
        <header>
          <h1>Code Archaeology</h1>
          <nav>
            <a href="#map" data-view="map">Age map</a>
            <a href="#fossil-map" data-view="fossil-map">Fossil map</a>
            <a href="#fossils" data-view="fossils">Fossils</a>
          </nav>
        </header>

        <section id="view-map">
          <div class="bar">
            <p class="hint">Each box is a file, sized by lines and colored by the average age of its lines.</p>
            <div class="legend"><span>new</span><div class="ramp" id="age-ramp"></div><span id="oldest"></span></div>
          </div>
          <div class="treemap" id="age-map"></div>
        </section>

        <section id="view-fossil-map" hidden>
          <div class="bar">
            <p class="hint">Each box is a file, sized by lines and colored by the share of its lines inside fossils: probably dead code.</p>
            <div class="legend"><span>0%</span><div class="ramp" id="fossil-ramp"></div><span>100%</span></div>
          </div>
          <div class="treemap" id="fossil-map"></div>
        </section>

        <section id="view-fossils" hidden>
          <div class="bar">
            <input id="q" type="search" placeholder="Search by name or file…" aria-label="Search by name or file">
            <div class="seg">
              <button type="button" data-list="fossils" aria-pressed="true">Fossils <span id="n-fossils"></span></button>
              <button type="button" data-list="living" aria-pressed="false">Living fossils <span id="n-living"></span></button>
            </div>
            <select id="kind" aria-label="Artifact type">
              <option value="">Any type</option>
              <option value="class">Class</option>
              <option value="interface">Interface</option>
              <option value="trait">Trait</option>
              <option value="enum">Enum</option>
              <option value="function">Function</option>
              <option value="method">Method</option>
            </select>
            <select id="confidence" aria-label="Confidence">
              <option value="">Any confidence</option>
              <option value="high">High</option>
              <option value="medium">Medium</option>
              <option value="low">Low</option>
            </select>
          </div>
          <p class="hint" id="list-hint"></p>
          <div class="table-wrap"><table><thead><tr id="head"></tr></thead><tbody id="rows"></tbody></table></div>
          <p class="hint" id="count"></p>
        </section>

        <div id="tip"></div>
        <script src="d3.min.js"></script>
        <script>
        const $ = id => document.getElementById(id);
        const load = url => fetch(url).then(r => r.ok ? r.json() : r.text().then(t => Promise.reject(new Error(t))));
        const once = url => { let promise = null; return () => promise ??= load(url); }; // each JSON is fetched at most once
        const tree = once('data.json');
        const fossilData = once('fossils.json');
        const failed = (where, what, error) => {
          const p = document.createElement('p');
          p.className = 'empty';
          p.textContent = 'Could not load the ' + what + ': ' + error.message;
          where.replaceChildren(p);
        };
        const years = days => (days / 365.25).toFixed(1) + ' years';
        const ramp = (el, interpolate) => {
          el.style.background = 'linear-gradient(to right, ' + d3.range(0, 1.01, 0.1).map(t => interpolate(t)).join(', ') + ')';
        };
        const tip = $('tip');

        // ---- Treemaps: files sized by lines; fill(file) is a color or null, tipText(file) the tooltip ----
        function treemap(el, data, fill, tipText) {
          return () => {
            if (el.closest('section').hidden) return;
            if (data.children.length === 0) {
              el.innerHTML = '<p class="empty">This dig has no files.</p>';
              return;
            }
            const width = Math.max(320, window.innerWidth - 32);
            const height = Math.max(320, window.innerHeight - el.getBoundingClientRect().top - 16);
            const root = d3.treemap().size([width, height]).paddingOuter(3).paddingTop(d => d.depth > 0 ? 16 : 0).paddingInner(1).round(true)(
              d3.hierarchy(data).sum(d => d.children ? 0 : Math.max(d.lines, 1)).sort((a, b) => b.value - a.value));

            const svg = d3.select(el).html('').append('svg').attr('width', width).attr('height', height);
            const folders = svg.selectAll('g.f').data(root.descendants().filter(d => d.children && d.depth > 0)).join('g');
            folders.append('rect').attr('class', 'folder')
              .attr('x', d => d.x0).attr('y', d => d.y0).attr('width', d => d.x1 - d.x0).attr('height', d => d.y1 - d.y0);
            folders.filter(d => d.x1 - d.x0 > 40).append('text').attr('class', 'folder-label')
              .attr('x', d => d.x0 + 4).attr('y', d => d.y0 + 12).text(d => d.data.name);

            const files = svg.selectAll('g.l').data(root.leaves()).join('g');
            files.append('rect')
              .attr('x', d => d.x0).attr('y', d => d.y0).attr('width', d => d.x1 - d.x0).attr('height', d => d.y1 - d.y0)
              .attr('fill', d => fill(d.data) ?? 'var(--none)')
              .on('mousemove', (event, d) => {
                tip.textContent = tipText(d.data);
                tip.style.display = 'block';
                tip.style.left = Math.min(event.clientX + 12, window.innerWidth - tip.offsetWidth - 8) + 'px';
                tip.style.top = Math.min(event.clientY + 12, window.innerHeight - tip.offsetHeight - 8) + 'px';
              })
              .on('mouseleave', () => { tip.style.display = 'none'; });
            files.filter(d => d.x1 - d.x0 > 60 && d.y1 - d.y0 > 16).append('text').attr('class', 'file-label')
              .attr('x', d => d.x0 + 4).attr('y', d => d.y0 + 13)
              .attr('fill', d => { const c = fill(d.data); return c && d3.hsl(c).l < 0.5 ? '#fff' : '#222'; })
              .text(d => d.data.name);
          };
        }

        const ageMap = () => tree().then(data => {
          const ages = [];
          (function walk(n) { n.children ? n.children.forEach(walk) : n.avg_age_days !== null && ages.push(n.avg_age_days); })(data);
          const color = d3.scaleSequential([0, d3.max(ages) || 1], d3.interpolateYlOrBr);
          ramp($('age-ramp'), d3.interpolateYlOrBr);
          $('oldest').textContent = ages.length ? years(d3.max(ages)) : '-';

          return treemap($('age-map'), data, f => f.avg_age_days === null ? null : color(f.avg_age_days), f => f.path + '\n'
            + 'average age  ' + (f.avg_age_days === null ? '-' : years(f.avg_age_days)) + '\n'
            + 'born         ' + (f.born_at ? f.born_at.slice(0, 10) : '-') + '\n'
            + 'changes      ' + f.change_count + '\n'
            + 'lines        ' + f.lines);
        });

        const fossilMap = () => Promise.all([tree(), fossilData()]).then(([data, { fossils }]) => {
          // Lines inside fossils per file. A fossil class and its fossil methods overlap, so merge the line ranges.
          const stats = new Map();
          for (const [path, list] of d3.group(fossils, f => f.path)) {
            let covered = 0, end = 0;
            for (const [start, stop] of list.map(f => [f.line, f.end_line]).sort((a, b) => a[0] - b[0])) {
              if (stop > end) { covered += stop - Math.max(start, end + 1) + 1; end = stop; }
            }
            stats.set(path, { covered, names: list.map(f => f.fqn) });
          }
          const share = f => Math.min(1, (stats.get(f.path)?.covered ?? 0) / Math.max(f.lines, 1));
          ramp($('fossil-ramp'), d3.interpolateReds);

          return treemap($('fossil-map'), data, f => d3.interpolateReds(share(f)), f => {
            const s = stats.get(f.path) ?? { covered: 0, names: [] };
            return f.path + '\n'
              + 'fossil lines  ' + s.covered + ' of ' + f.lines + ' (' + Math.round(share(f) * 100) + '%)\n'
              + 'fossils       ' + s.names.length
              + s.names.slice(0, 5).map(n => '\n  ' + n).join('')
              + (s.names.length > 5 ? '\n  … and ' + (s.names.length - 5) + ' more' : '');
          });
        });

        const maps = {}; // view => draw function, once its data is loaded
        function showMap(view, build, el) {
          if (maps[view]) { maps[view](); return; }
          maps[view] = () => {};
          build().then(draw => { maps[view] = draw; draw(); }).catch(error => failed(el, 'map', error));
        }

        let timer;
        window.addEventListener('resize', () => { clearTimeout(timer); timer = setTimeout(() => Object.values(maps).forEach(draw => draw()), 100); });

        // ---- Fossils list ----
        const MAX_ROWS = 500; // keeps the DOM fast on big projects; searching narrows it down
        const LISTS = {
          fossils: {
            hint: 'Old code nothing references: probably dead. Confidence drops when the project calls code dynamically (medium) or names it in a string (low).',
            columns: ['Artifact', 'Kind', 'Last changed', 'Confidence', 'Location'],
            cells: r => [[r.fqn, 'fqn'], [r.kind], [r.last_changed], [r.confidence, 'badge'], [r.path + ':' + r.line, 'loc']],
          },
          living: {
            hint: 'Old, unchanged code that much of the project still depends on. Change it with care.',
            columns: ['Artifact', 'Kind', 'Location'],
            cells: r => [[r.fqn, 'fqn'], [r.kind], [r.path + ':' + r.line, 'loc']],
          },
        };
        let fossils = null; // null until loaded
        let list = 'fossils';

        function showFossils() {
          fossilData().then(data => {
            if (fossils) return;
            fossils = data;
            $('n-fossils').textContent = '(' + data.fossils.length + ')';
            $('n-living').textContent = '(' + data.living.length + ')';
            renderFossils();
          }).catch(error => failed($('count'), 'fossils', error));
        }

        function renderFossils() {
          const spec = LISTS[list];
          const q = $('q').value.trim().toLowerCase();
          const confidence = list === 'fossils' ? $('confidence').value : '';
          const kind = $('kind').value;
          const all = fossils[list];
          const rows = all.filter(r => (q === '' || r.fqn.toLowerCase().includes(q) || r.path.toLowerCase().includes(q))
            && (confidence === '' || r.confidence === confidence) && (kind === '' || r.kind === kind));

          $('confidence').hidden = list !== 'fossils';
          $('list-hint').textContent = spec.hint;
          $('head').replaceChildren(...spec.columns.map(c => Object.assign(document.createElement('th'), { textContent: c })));
          $('rows').replaceChildren(...rows.slice(0, MAX_ROWS).map(r => {
            const tr = document.createElement('tr');
            for (const [value, kind] of spec.cells(r)) {
              const td = document.createElement('td');
              if (kind === 'badge') {
                td.append(Object.assign(document.createElement('span'), { className: 'badge ' + value, textContent: value }));
              } else {
                td.textContent = value;
                if (kind) td.className = kind;
              }
              tr.append(td);
            }
            return tr;
          }));
          $('count').textContent = rows.length === 0
            ? (all.length === 0 ? 'None found in this dig.' : 'Nothing matches.')
            : (rows.length > MAX_ROWS ? 'Showing the first ' + MAX_ROWS + ' of ' + rows.length + ' matches. Search to narrow it down.'
              : rows.length + (rows.length === all.length ? '' : ' of ' + all.length) + ' shown.');
        }

        $('q').addEventListener('input', () => fossils && renderFossils());
        $('confidence').addEventListener('change', () => fossils && renderFossils());
        $('kind').addEventListener('change', () => fossils && renderFossils());
        document.querySelectorAll('.seg button').forEach(button => button.addEventListener('click', () => {
          list = button.dataset.list;
          document.querySelectorAll('.seg button').forEach(b => b.setAttribute('aria-pressed', String(b === button)));
          if (fossils) renderFossils();
        }));

        // ---- Tabs ----
        const VIEWS = ['map', 'fossil-map', 'fossils'];
        function route() {
          const view = VIEWS.find(v => location.hash === '#' + v) ?? 'map';
          VIEWS.forEach(v => { $('view-' + v).hidden = v !== view; });
          document.querySelectorAll('nav a').forEach(a => a.dataset.view === view ? a.setAttribute('aria-current', 'page') : a.removeAttribute('aria-current'));
          if (view === 'map') showMap(view, ageMap, $('age-map'));
          else if (view === 'fossil-map') showMap(view, fossilMap, $('fossil-map'));
          else showFossils();
        }
        window.addEventListener('hashchange', route);
        route();
        </script>
        </body>
        </html>
        HTML;
} else {
    $text(404, 'Not found');
}
