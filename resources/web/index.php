<?php

declare(strict_types=1);

// Router for `php -S`, started by `archaeo serve` (D18). Routes: / (page), /data.json (tree), /d3.min.js.
// Never `return false`: the built-in server would then serve the host project's files, source included.

require __DIR__ . '/../../src/Web/AgeMapData.php'; // no autoloader: the router runs outside the host's bootstrap

$route = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);

if ($route === '/d3.min.js') {
    header('Content-Type: text/javascript; charset=utf-8');
    readfile(__DIR__ . '/d3.min.js');
} elseif ($route === '/data.json') {
    $db = getenv('ARCHAEO_DB');
    if (!is_string($db) || !is_file($db)) {
        http_response_code(500);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'ARCHAEO_DB does not point to a dig database. Start the age map with `vendor/bin/archaeo serve`.';
    } else {
        $pdo = new PDO('sqlite:' . $db, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::SQLITE_ATTR_OPEN_FLAGS => PDO::SQLITE_OPEN_READONLY,
        ]);
        header('Content-Type: application/json');
        echo json_encode(CodeArchaeology\Web\AgeMapData::tree($pdo, new DateTimeImmutable()), JSON_THROW_ON_ERROR);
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
        <title>Age map</title>
        <style>
          :root { --bg: #faf7f2; --fg: #2b2620; --muted: #7a7064; --line: #d8cfc2; --none: #ccc; }
          @media (prefers-color-scheme: dark) { :root { --bg: #1d1a17; --fg: #ece5da; --muted: #a39887; --line: #3a342d; --none: #555; } }
          * { box-sizing: border-box; }
          body { margin: 0; font: 13px/1.4 system-ui, sans-serif; background: var(--bg); color: var(--fg); }
          header { display: flex; flex-wrap: wrap; gap: 8px 24px; align-items: center; padding: 10px 16px; }
          h1 { font-size: 16px; margin: 0; }
          .hint { color: var(--muted); }
          .legend { display: flex; align-items: center; gap: 8px; margin-left: auto; }
          .ramp { width: 180px; height: 10px; border-radius: 2px; }
          #map { position: relative; margin: 0 16px 16px; }
          #map svg { display: block; }
          .folder { fill: none; stroke: var(--line); }
          .folder-label { fill: var(--muted); font-size: 11px; }
          .file-label { font-size: 11px; pointer-events: none; }
          #tip { position: fixed; pointer-events: none; background: var(--fg); color: var(--bg); padding: 6px 8px;
                 border-radius: 4px; font-size: 12px; white-space: pre; display: none; }
          .empty { padding: 32px 16px; color: var(--muted); }
        </style>
        </head>
        <body>
        <header>
          <h1>Age map</h1>
          <span class="hint">Each box is a file, sized by lines and colored by the average age of its lines.</span>
          <div class="legend"><span>new</span><div class="ramp" id="ramp"></div><span id="oldest"></span></div>
        </header>
        <div id="map"></div>
        <div id="tip"></div>
        <script src="d3.min.js"></script>
        <script>
        const interpolate = d3.interpolateYlOrBr;
        const years = days => (days / 365.25).toFixed(1) + ' years';
        const tip = document.getElementById('tip');

        fetch('data.json').then(r => r.ok ? r.json() : r.text().then(t => Promise.reject(new Error(t)))).then(data => {
          const ages = [];
          (function walk(n) { n.children ? n.children.forEach(walk) : n.avg_age_days !== null && ages.push(n.avg_age_days); })(data);
          if (ages.length === 0) {
            document.getElementById('map').innerHTML = '<p class="empty">This dig has no files.</p>';
            return;
          }
          const color = d3.scaleSequential([0, d3.max(ages) || 1], interpolate);
          document.getElementById('ramp').style.background =
            'linear-gradient(to right, ' + d3.range(0, 1.01, 0.1).map(t => interpolate(t)).join(', ') + ')';
          document.getElementById('oldest').textContent = years(d3.max(ages));

          const draw = () => {
            const width = Math.max(320, window.innerWidth - 32);
            const height = Math.max(320, window.innerHeight - document.querySelector('header').offsetHeight - 16);
            const root = d3.treemap().size([width, height]).paddingOuter(3).paddingTop(d => d.depth > 0 ? 16 : 0).paddingInner(1).round(true)(
              d3.hierarchy(data).sum(d => d.children ? 0 : Math.max(d.lines, 1)).sort((a, b) => b.value - a.value));

            const svg = d3.select('#map').html('').append('svg').attr('width', width).attr('height', height);
            const folders = svg.selectAll('g.f').data(root.descendants().filter(d => d.children && d.depth > 0)).join('g');
            folders.append('rect').attr('class', 'folder')
              .attr('x', d => d.x0).attr('y', d => d.y0).attr('width', d => d.x1 - d.x0).attr('height', d => d.y1 - d.y0);
            folders.filter(d => d.x1 - d.x0 > 40).append('text').attr('class', 'folder-label')
              .attr('x', d => d.x0 + 4).attr('y', d => d.y0 + 12).text(d => d.data.name);

            const files = svg.selectAll('g.l').data(root.leaves()).join('g');
            files.append('rect')
              .attr('x', d => d.x0).attr('y', d => d.y0).attr('width', d => d.x1 - d.x0).attr('height', d => d.y1 - d.y0)
              .attr('fill', d => d.data.avg_age_days === null ? 'var(--none)' : color(d.data.avg_age_days))
              .on('mousemove', (event, d) => {
                const f = d.data;
                tip.textContent = f.path + '\n'
                  + 'average age  ' + (f.avg_age_days === null ? '-' : years(f.avg_age_days)) + '\n'
                  + 'born         ' + (f.born_at ? f.born_at.slice(0, 10) : '-') + '\n'
                  + 'changes      ' + f.change_count + '\n'
                  + 'lines        ' + f.lines;
                tip.style.display = 'block';
                tip.style.left = Math.min(event.clientX + 12, window.innerWidth - tip.offsetWidth - 8) + 'px';
                tip.style.top = Math.min(event.clientY + 12, window.innerHeight - tip.offsetHeight - 8) + 'px';
              })
              .on('mouseleave', () => { tip.style.display = 'none'; });
            files.filter(d => d.x1 - d.x0 > 60 && d.y1 - d.y0 > 16).append('text').attr('class', 'file-label')
              .attr('x', d => d.x0 + 4).attr('y', d => d.y0 + 13)
              .attr('fill', d => d.data.avg_age_days !== null && d3.hsl(color(d.data.avg_age_days)).l < 0.5 ? '#fff' : '#222')
              .text(d => d.data.name);
          };
          draw();
          let timer;
          window.addEventListener('resize', () => { clearTimeout(timer); timer = setTimeout(draw, 100); });
        }).catch(error => {
          const p = document.createElement('p');
          p.className = 'empty';
          p.textContent = 'Could not load the age map: ' + error.message;
          document.getElementById('map').replaceChildren(p);
        });
        </script>
        </body>
        </html>
        HTML;
} else {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Not found';
}
