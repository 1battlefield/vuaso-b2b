<?php
/**
 * Đối chiếu các file ERD trong database/erd với database đã import, để chắc chắn ERD đồng bộ với SQL.
 *
 *  - erd-tong-the.drawio (bản chỉnh sửa được): đủ bảng, mỗi bảng một lần; mọi cột đúng tên, thứ tự và ký hiệu PK/FK/UK;
 *    mỗi khóa ngoại đúng một đường nối từ cột được tham chiếu của bảng cha tới cột khóa ngoại của bảng con, ký hiệu
 *    bội số đúng (|| hoặc |o phía bảng cha theo NULL, o| hoặc o{ phía bảng con theo UNIQUE), nét đứt khi được NULL,
 *    nhãn ghi đủ cột với khóa ngoại kép.
 *  - erd-0-tong-the.dot (nguồn của ảnh ERD tổng thể): mỗi bảng một lần, đủ khóa chính và cột khóa ngoại, mỗi khóa
 *    ngoại đúng một đường nối với ký hiệu đúng.
 *  - erd-1..6 và erd-rut-gon (Mermaid): mỗi bảng thuộc đúng một nhóm; cột và ký hiệu khóa khớp database; mỗi đường
 *    nối là một khóa ngoại thật, ký hiệu bội số đúng; khóa ngoại không vẽ đường phải ghi "→ bảng" ở cột chú thích.
 *
 * Dùng: php tests/verify_erd.php <dsn> <user> <pass> [thư mục erd]
 *   XAMPP: C:\xampp\php\php.exe tests\verify_erd.php "mysql:host=127.0.0.1;dbname=agri_b2b;charset=utf8mb4" root ""
 */
declare(strict_types=1);

[$script, $dsn, $user, $pass, $dir] = $argv + [null, null, null, null, __DIR__ . '/../database/erd'];
if (!$dsn) { fwrite(STDERR, "Dùng: php tests/verify_erd.php <dsn> <user> <pass> [thư mục erd]\n"); exit(2); }
$pdo = new PDO($dsn, (string)$user, (string)$pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$pdo->exec("SET NAMES utf8mb4");

$pass_ = 0; $fail = 0;
function check(string $name, bool $ok, array $bad = []): void {
    global $pass_, $fail;
    if ($ok) { $pass_++; echo "  PASS  $name\n"; return; }
    $fail++; echo "  FAIL  $name\n";
    foreach (array_slice(array_values($bad), 0, 8) as $b) echo "        - $b\n";
    if (count($bad) > 8) echo '        ... và ' . (count($bad) - 8) . " lỗi khác\n";
}
function rows(PDO $pdo, string $sql): array { return $pdo->query($sql)->fetchAll(); }

// ------------------------------------------------------------------ lược đồ thật
$cols = [];
foreach (rows($pdo, "SELECT table_name AS t, column_name AS c, is_nullable AS n, column_key AS k FROM information_schema.columns
                     WHERE table_schema = DATABASE() ORDER BY table_name, ordinal_position") as $r) {
    $cols[$r['t']][$r['c']] = ['null' => $r['n'] === 'YES', 'pk' => $r['k'] === 'PRI'];
}
$uniq = [];
foreach (rows($pdo, "SELECT table_name AS t, index_name AS i, column_name AS c FROM information_schema.statistics
                     WHERE table_schema = DATABASE() AND non_unique = 0 ORDER BY table_name, index_name, seq_in_index") as $r) {
    $uniq[$r['t']][$r['i']][] = $r['c'];
}
$fks = [];
foreach (rows($pdo, "SELECT constraint_name AS n, table_name AS t, column_name AS c, referenced_table_name AS rt, referenced_column_name AS rc
                     FROM information_schema.key_column_usage WHERE table_schema = DATABASE() AND referenced_table_name IS NOT NULL
                     ORDER BY table_name, constraint_name, ordinal_position") as $r) {
    $k = $r['t'] . '.' . $r['n'];
    $fks[$k] ??= ['t' => $r['t'], 'rt' => $r['rt'], 'cols' => [], 'rcols' => []];
    $fks[$k]['cols'][] = $r['c'];
    $fks[$k]['rcols'][] = $r['rc'];
}
$isFk = [];
foreach ($fks as &$f) {
    $f['nullable'] = (bool)array_filter($f['cols'], fn($c) => $cols[$f['t']][$c]['null']);
    // 1 – 1 khi một khóa UNIQUE (kể cả khóa chính) của bảng con nằm gọn trong các cột khóa ngoại
    $f['one'] = (bool)array_filter($uniq[$f['t']] ?? [], fn($u) => !array_diff($u, $f['cols']));
    $f['label'] = count($f['cols']) > 1 ? '(' . implode(', ', $f['cols']) . ')' : $f['cols'][0];
    $f['name'] = "{$f['t']}.{$f['label']} → {$f['rt']}";
    foreach ($f['cols'] as $c) $isFk[$f['t']][$c] = true;
}
unset($f);
function key_text(string $t, string $c): string {
    global $cols, $uniq, $isFk;
    $k = [];
    if ($cols[$t][$c]['pk']) $k[] = 'PK';
    if (isset($isFk[$t][$c])) $k[] = 'FK';
    foreach ($uniq[$t] ?? [] as $i => $u) if ($i !== 'PRIMARY' && $u === [$c]) { $k[] = 'UK'; break; }
    return implode(', ', $k);
}
$tables = array_keys($cols);
sort($tables);
echo 'Database: ' . count($tables) . ' bảng, ' . array_sum(array_map('count', $cols)) . ' cột, ' . count($fks) . " khóa ngoại\n";

// ------------------------------------------------------------------ 1. draw.io
echo "\n== erd-tong-the.drawio (bản chỉnh sửa được)\n";
$doc = new DOMDocument();
$doc->loadXML((string)file_get_contents("$dir/erd-tong-the.drawio"));
$diagram = $doc->getElementsByTagName('diagram')->item(0);
if ($diagram && $diagram->getElementsByTagName('mxGraphModel')->length === 0 && trim($diagram->textContent) !== '') {
    $doc = new DOMDocument();                         // draw.io lưu dạng nén (deflate + base64): giải nén rồi đọc
    $doc->loadXML(urldecode((string)gzinflate((string)base64_decode(trim($diagram->textContent)))));
}
$cells = []; $children = [];
foreach ($doc->getElementsByTagName('mxCell') as $el) {
    $wrap = $el->parentNode instanceof DOMElement && in_array($el->parentNode->nodeName, ['UserObject', 'object'], true) ? $el->parentNode : null;
    $id = $wrap ? $wrap->getAttribute('id') : $el->getAttribute('id');
    $g = $el->getElementsByTagName('mxGeometry')->item(0);
    $cells[$id] = ['parent' => $el->getAttribute('parent'), 'style' => $el->getAttribute('style'),
                   'value' => trim(html_entity_decode(strip_tags($wrap ? $wrap->getAttribute('label') : $el->getAttribute('value')))),
                   'edge' => $el->getAttribute('edge') === '1', 'source' => $el->getAttribute('source'), 'target' => $el->getAttribute('target'),
                   'x' => $g ? (float)$g->getAttribute('x') : 0.0, 'y' => $g ? (float)$g->getAttribute('y') : 0.0];
    $children[$el->getAttribute('parent')][] = $id;
}
function style_of(string $s): array {
    $out = [];
    foreach (explode(';', $s) as $kv) if (str_contains($kv, '=')) { [$k, $v] = explode('=', $kv, 2); $out[$k] = $v; }
    return $out;
}
$drawTables = []; $dupe = [];
foreach ($cells as $id => $c) {
    if (!str_starts_with($c['style'], 'shape=table;')) continue;
    if (isset($drawTables[$c['value']])) $dupe[] = "bảng {$c['value']} xuất hiện hơn một lần";
    $drawTables[$c['value']] = $id;
}
$names = array_keys($drawTables);
sort($names);
check('Đủ ' . count($tables) . ' bảng của database, mỗi bảng đúng một lần (file có ' . count($drawTables) . ' bảng)', $names === $tables && !$dupe,
      array_merge($dupe, array_map(fn($t) => "thiếu bảng $t", array_diff($tables, $names)), array_map(fn($t) => "bảng không có trong database: $t", array_diff($names, $tables))));
$rowId = []; $colErr = []; $keyErr = []; $nRows = 0;
foreach ($drawTables as $t => $tid) {
    $rids = array_values(array_filter($children[$tid] ?? [], fn($id) => str_contains($cells[$id]['style'], 'shape=tableRow')));
    usort($rids, fn($a, $b) => $cells[$a]['y'] <=> $cells[$b]['y']);
    $got = [];
    foreach ($rids as $rid) {
        $parts = $children[$rid] ?? [];
        usort($parts, fn($a, $b) => $cells[$a]['x'] <=> $cells[$b]['x']);      // ô khóa, ô tên cột, ô kiểu
        $key = $cells[$parts[0] ?? '']['value'] ?? '';
        $name = $cells[$parts[1] ?? '']['value'] ?? '';
        $got[] = $name; $rowId["$t.$name"] = $rid; $nRows++;
        if (isset($cols[$t][$name]) && $key !== key_text($t, $name)) $keyErr[] = "$t.$name: file ghi \"$key\", database là \"" . key_text($t, $name) . '"';
    }
    if (isset($cols[$t]) && $got !== array_keys($cols[$t])) $colErr[] = "$t: file có " . implode(', ', $got);
}
check("Cột của từng bảng khớp tên và thứ tự ($nRows dòng cột)", !$colErr, $colErr);
check('Ký hiệu PK, FK, UK của từng cột khớp database', !$keyErr, $keyErr);
$edges = array_filter($cells, fn($c) => $c['edge']);
$byEnds = [];
foreach ($edges as $id => $e) $byEnds["{$e['source']}>{$e['target']}"][] = $id;
$missing = $arrowP = $arrowC = $dash = $label = $used = [];
foreach ($fks as $f) {
    $src = $rowId["{$f['rt']}.{$f['rcols'][0]}"] ?? ''; $dst = $rowId["{$f['t']}.{$f['cols'][0]}"] ?? '';
    $found = $byEnds["$src>$dst"] ?? [];
    if (count($found) !== 1) { $missing[] = "{$f['name']}: " . count($found) . ' đường nối'; continue; }
    $used[] = $found[0];
    $st = style_of($cells[$found[0]]['style']);
    $wantP = $f['nullable'] ? 'ERzeroToOne' : 'ERmandOne';
    $wantC = $f['one'] ? 'ERzeroToOne' : 'ERzeroToMany';
    if (($st['startArrow'] ?? '') !== $wantP) $arrowP[] = "{$f['name']}: " . ($st['startArrow'] ?? 'không có') . " thay vì $wantP";
    if (($st['endArrow'] ?? '') !== $wantC) $arrowC[] = "{$f['name']}: " . ($st['endArrow'] ?? 'không có') . " thay vì $wantC";
    if ((($st['dashed'] ?? '0') === '1') !== $f['nullable']) $dash[] = $f['name'];
    $wantL = count($f['cols']) > 1 ? $f['label'] : '';
    if ($cells[$found[0]]['value'] !== $wantL) $label[] = "{$f['name']}: nhãn \"{$cells[$found[0]]['value']}\"";
}
check('Mỗi khóa ngoại có đúng một đường nối, đúng bảng và đúng cột (' . (count($fks) - count($missing)) . '/' . count($fks) . ')', !$missing, $missing);
check('Phía bảng cha: || khi khóa ngoại bắt buộc, |o khi được NULL', !$arrowP, $arrowP);
check('Phía bảng con: o| khi khóa ngoại là UNIQUE (1 – 1), o{ khi 1 – n', !$arrowC, $arrowC);
check('Nét đứt đúng với khóa ngoại được NULL', !$dash, $dash);
check('Nhãn của khóa ngoại kép ghi đủ cột', !$label, $label);
$extra = array_diff(array_keys($edges), $used);
check('Không có đường nối thừa (file có ' . count($edges) . ' đường nối)', !$extra, array_map(fn($id) => "đường nối $id", $extra));

// ------------------------------------------------------------------ 2. Graphviz (nguồn ảnh ERD tổng thể)
echo "\n== erd-0-tong-the.dot (ảnh ERD tổng thể)\n";
$dot = str_replace("\r\n", "\n", (string)file_get_contents("$dir/erd-0-tong-the.dot"));   // bản checkout git trên Windows có thể đổi xuống dòng thành CRLF
preg_match_all('/^\s+(\w+) \[label=<<TABLE(.*)>\];$/m', $dot, $mm, PREG_SET_ORDER);
$dotTables = []; $shownErr = [];
foreach ($mm as [, $t, $body]) {
    $dotTables[] = $t;
    if (!isset($cols[$t])) continue;
    preg_match_all('/PORT="(\w+)_l"/', $body, $pm);
    $want = array_values(array_filter(array_keys($cols[$t]), fn($c) => $cols[$t][$c]['pk'] || isset($isFk[$t][$c])));
    $hidden = preg_match('/\+ (\d+) cột khác/', $body, $hm) ? (int)$hm[1] : 0;
    if ($pm[1] !== $want || $hidden !== count($cols[$t]) - count($want)) $shownErr[] = "$t: hiện " . implode(', ', $pm[1]) . ", ẩn $hidden";
}
$dt = $dotTables; sort($dt);
check('Mỗi bảng xuất hiện đúng một lần (' . count($dotTables) . ' bảng)', $dt === $tables, array_merge(array_diff($tables, $dt), array_diff_assoc($dotTables, array_unique($dotTables))));
check('Mỗi bảng hiện đủ khóa chính và cột khóa ngoại, số cột ẩn đúng', !$shownErr, $shownErr);
preg_match_all('/^\s+(\w+):(\w+)_r:e -> (\w+):(\w+)_l:w \[([^\]]*)\];$/m', $dot, $em, PREG_SET_ORDER);
$dotEdges = [];
foreach ($em as [, $p, $pc, $c, $cc, $attrs]) $dotEdges["$p.$pc>$c.$cc"][] = $attrs;
$bad = []; $n = 0;
foreach ($fks as $f) {
    $found = $dotEdges["{$f['rt']}.{$f['rcols'][0]}>{$f['t']}.{$f['cols'][0]}"] ?? [];
    if (count($found) !== 1) { $bad[] = "{$f['name']}: " . count($found) . ' đường nối'; continue; }
    $n++;
    if (!str_contains($found[0], 'arrowhead=' . ($f['one'] ? 'teeodot' : 'crowodot'))) $bad[] = "{$f['name']}: sai ký hiệu phía bảng con";
    if (str_contains($found[0], 'style=dashed') !== $f['nullable']) $bad[] = "{$f['name']}: sai nét đứt";
}
check("Mỗi khóa ngoại đúng một đường nối, ký hiệu và nét đứt đúng ($n/" . count($fks) . '; file có ' . count($em) . ' đường nối)', !$bad && count($em) === count($fks), $bad);

// ------------------------------------------------------------------ 3. Mermaid (6 ERD nhóm và sơ đồ rút gọn)
echo "\n== ERD nhóm và sơ đồ rút gọn (Mermaid)\n";
$files = glob("$dir/erd-[1-6]-*.mmd");
sort($files);
$files[] = "$dir/erd-rut-gon-rfq-don-hang.mmd";
$parsed = []; $home = []; $homeErr = [];
foreach ($files as $file) {
    $ents = []; $rels = []; $cur = null;
    foreach (file($file, FILE_IGNORE_NEW_LINES) as $line) {
        if (preg_match('/^  (\w+)(?:\["([^"]*)"\])? \{$/', $line, $m)) { $cur = $m[1]; $ents[$cur] = ['label' => $m[2] ?? '', 'attrs' => []]; continue; }
        if ($line === '  }') { $cur = null; continue; }
        if ($cur !== null && preg_match('/^    \S+ (\w+)((?: (?:PK|FK|UK)(?:, (?:PK|FK|UK))*)?)(?: "([^"]*)")?$/', $line, $m)) {
            $ents[$cur]['attrs'][$m[1]] = ['key' => trim($m[2]), 'note' => $m[3] ?? ''];
            continue;
        }
        if (preg_match('/^  (\w+) (\|\||\|o)--(o\||o\{) (\w+) : "([^"]*)"$/', $line, $m)) $rels[] = ['p' => $m[1], 'l' => $m[2], 'r' => $m[3], 'c' => $m[4], 'label' => $m[5]];
    }
    $group = preg_match('/erd-(\d)-/', basename($file), $g) ? (int)$g[1] : null;
    if ($group !== null) {
        foreach ($ents as $id => $e) if (!str_ends_with($id, '_ref')) { if (isset($home[$id])) $homeErr[] = "$id nằm ở nhóm {$home[$id]} và nhóm $group"; $home[$id] = $group; }
    }
    $parsed[basename($file)] = [$group, $ents, $rels];
}
check('Mỗi bảng nằm trong đúng một ERD nhóm (' . (count($files) - 1) . ' nhóm, ' . count($home) . ' bảng)',
      !$homeErr && count($home) === count($tables) && !array_diff($tables, array_keys($home)), array_merge($homeErr, array_map(fn($t) => "thiếu $t", array_diff($tables, array_keys($home)))));
$colErr = $keyErr = $refErr = $relErr = $omitErr = [];
foreach ($parsed as $fname => [$group, $ents, $rels]) {
    $base = fn(string $id) => str_ends_with($id, '_ref') ? substr($id, 0, -4) : $id;
    foreach ($ents as $id => $e) {
        $t = $base($id);
        if (!isset($cols[$t])) { $colErr[] = "$fname: $id không phải bảng có thật"; continue; }
        $isRef = str_ends_with($id, '_ref');
        if ($isRef && ($group === null || !str_contains($e['label'], 'tham chiếu, nhóm ' . ($home[$t] ?? '?')))) $refErr[] = "$fname: $id ghi \"{$e['label']}\"";
        if ($group !== null && !$isRef && array_keys($e['attrs']) !== array_keys($cols[$t])) $colErr[] = "$fname: $t thiếu cột hoặc sai thứ tự";
        foreach ($e['attrs'] as $c => $a) {
            if (!isset($cols[$t][$c])) { $colErr[] = "$fname: $t.$c không có trong database"; continue; }
            if ($a['key'] !== key_text($t, $c)) $keyErr[] = "$fname: $t.$c ghi \"{$a['key']}\", database là \"" . key_text($t, $c) . '"';
        }
    }
    $drawn = [];
    foreach ($rels as $r) {
        $p = $base($r['p']); $c = $r['c'];
        $match = array_values(array_filter($fks, fn($f) => $f['t'] === $c && $f['rt'] === $p && $f['label'] === $r['label']));
        if (count($match) !== 1) { $relErr[] = "$fname: $p → $c \"{$r['label']}\" không phải khóa ngoại có thật"; continue; }
        $f = $match[0]; $drawn[$f['name']] = true;
        if ($r['l'] !== ($f['nullable'] ? '|o' : '||') || $r['r'] !== ($f['one'] ? 'o|' : 'o{')) $relErr[] = "$fname: {$f['name']} vẽ {$r['l']}--{$r['r']}";
    }
    // Khóa ngoại của bảng chính trong sơ đồ: phải có đường nối, hoặc cột chú thích ghi "→ bảng cha"
    foreach ($fks as $f) {
        if (!isset($ents[$f['t']]) || isset($drawn[$f['name']])) continue;
        $attrs = $ents[$f['t']]['attrs'];
        if ($group === null && (array_diff($f['cols'], array_keys($attrs)) || (!isset($ents[$f['rt']]) && !isset($ents[$f['rt'] . '_ref'])))) continue;
        if (!str_contains($attrs[$f['cols'][0]]['note'] ?? '', '→ ' . $f['rt'])) $omitErr[] = "$fname: {$f['name']} không vẽ và không ghi chú";
    }
}
check('Bảng chính trong ERD nhóm có đủ cột, đúng thứ tự; mọi cột trong sơ đồ có thật', !$colErr, $colErr);
check('Ký hiệu PK, FK, UK trong các sơ đồ Mermaid khớp database', !$keyErr, $keyErr);
check('Bảng tham chiếu ghi đúng "tham chiếu, nhóm N" theo nhóm gốc', !$refErr, $refErr);
check('Mỗi đường nối là một khóa ngoại thật, ký hiệu bội số đúng', !$relErr, $relErr);
check('Khóa ngoại không vẽ đường đều được ghi "→ bảng" ở cột chú thích', !$omitErr, $omitErr);

echo "\nKết quả: $pass_ PASS, $fail FAIL\n";
exit($fail > 0 ? 1 : 0);
