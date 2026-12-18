<?php

declare(strict_types=1);

// Génère la carte du code d'un projet PHP natif (format « idee-hall/carte-du-code », affiché par Idée Hall,
// vue « Carte » de l'accueil) : pages et API (routes de src/App.php), gabarits, scripts JS, classes de src/
// (attributs, fonctions, types), tables des migrations SQL, bibliothèques, et les liens entre eux.
//
// Usage :
//   php bin/carte-du-code.php --sortie=../mes-notes/notes/Idee-Hall/carte-du-code.json [--projet="Idée Hall"] [--depot=Owner/Repo] [--racine=.]
// Sans --sortie, le JSON est écrit sur la sortie standard.
// Les blocs et liens ajoutés à la main dans le fichier de sortie (« origin": "manuelle" : formats, notes…) sont conservés.

if (PHP_SAPI !== 'cli') {
    exit(1);
}

$opts = getopt('', ['racine:', 'projet:', 'depot:', 'sortie:', 'aide']);
if (isset($opts['aide'])) {
    fwrite(STDOUT, "php bin/carte-du-code.php --sortie=chemin/carte-du-code.json [--projet=Nom] [--depot=Owner/Repo] [--racine=dossier]\n");
    exit(0);
}
$root = rtrim(realpath((string) ($opts['racine'] ?? dirname(__DIR__))) ?: '.', '/');
$output = isset($opts['sortie']) ? (string) $opts['sortie'] : null;
$previous = null;
if ($output !== null && is_file($output)) {
    $previous = json_decode((string) file_get_contents($output), true);
}
$composerJson = is_file("$root/composer.json") ? json_decode((string) file_get_contents("$root/composer.json"), true) : [];
$projectName = (string) ($opts['projet'] ?? ($previous['project'] ?? basename($root)));
$repoName = (string) ($opts['depot'] ?? ($previous['source']['repo'] ?? ''));

$nodes = [];
$edges = [];
$addNode = function (array $n) use (&$nodes) { $nodes[$n['id']] = $n + ['attributes' => [], 'operations' => []]; };
$addEdge = function (string $from, string $to, string $kind, ?string $label = null) use (&$edges) {
    if ($from === $to) return;
    $k = "$from|$to|$kind";
    if (!isset($edges[$k])) $edges[$k] = ['from' => $from, 'to' => $to, 'kind' => $kind] + ($label ? ['label' => $label] : []);
};
$rel = fn (string $f) => substr($f, strlen($root) + 1);

function phpFiles(string $dir): array {
    $out = [];
    if (!is_dir($dir)) return $out;
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) if ($f->getExtension() === 'php') $out[] = $f->getPathname();
    sort($out);
    return $out;
}

/* ---------- 1. Classes PHP (src/) ---------- */
$classes = [];        // FQCN => info
// Espaces de noms des bibliothèques Composer (vendor/composer/installed.json) => paquet
$composerLibs = [];
$installed = is_file("$root/vendor/composer/installed.json") ? json_decode((string) file_get_contents("$root/vendor/composer/installed.json"), true) : [];
foreach ($installed['packages'] ?? $installed ?? [] as $pkg) {
    if (!isset(($composerJson['require'] ?? [])[$pkg['name'] ?? ''])) continue;
    foreach (array_keys($pkg['autoload']['psr-4'] ?? []) as $prefix) $composerLibs[rtrim($prefix, '\\')] = $pkg['name'];
}

function parsePhp(string $code): array {
    $t = token_get_all($code);
    $n = count($t);
    $ns = ''; $uses = []; $cls = null; $refs = []; $strings = [];
    $depth = 0; $classDepth = null;
    $txt = fn ($x) => is_array($x) ? $x[1] : $x;
    $next = function (int $i) use ($t, $n) { for ($j = $i + 1; $j < $n; $j++) { if (is_array($t[$j]) && in_array($t[$j][0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) continue; return $j; } return $n; };
    $readName = function (int &$i) use ($t, $n, $next) { $j = $next($i); $s = '';
        while ($j < $n && is_array($t[$j]) && in_array($t[$j][0], [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_NS_SEPARATOR, T_NAME_RELATIVE], true)) { $s .= $t[$j][1]; $i = $j; $j++; }
        return $s; };
    $pendingDoc = null;
    for ($i = 0; $i < $n; $i++) {
        $tok = $t[$i];
        if ($tok === '{' || (is_array($tok) && in_array($tok[0], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true))) { $depth++; continue; }
        if ($tok === '}') { $depth--; if ($classDepth !== null && $depth < $classDepth) $classDepth = null; continue; }
        if (!is_array($tok)) continue;
        [$id, $val] = $tok;
        if ($id === T_DOC_COMMENT) { $pendingDoc = $val; continue; }
        if ($id === T_CONSTANT_ENCAPSED_STRING) { $strings[] = stripcslashes(substr($val, 1, -1)); }
        if ($id === T_ENCAPSED_AND_WHITESPACE) { $strings[] = $val; }
        if ($id === T_NAMESPACE) { $ns = $readName($i); continue; }
        if ($id === T_USE && $classDepth === null && $depth === 0) { $name = $readName($i); $j = $next($i); $alias = null;
            if ($j < $n && is_array($t[$j]) && $t[$j][0] === T_AS) { $k = $next($j); $alias = $t[$k][1]; $i = $k; }
            $uses[$alias ?? substr($name, (int) strrpos('\\' . $name, '\\'))] = ltrim($name, '\\'); continue; }
        if (in_array($id, [T_CLASS, T_INTERFACE, T_TRAIT, T_ENUM], true) && $cls === null) {
            $p = $i - 1; while ($p > 0 && is_array($t[$p]) && $t[$p][0] === T_WHITESPACE) $p--;
            if (is_array($t[$p]) && $t[$p][0] === T_DOUBLE_COLON) continue; // Foo::class
            if (is_array($t[$p]) && $t[$p][0] === T_NEW) continue;          // classe anonyme
            $j = $next($i);
            $mods = [];
            for ($q = $i - 1; $q > 0; $q--) { if (is_array($t[$q]) && in_array($t[$q][0], [T_FINAL, T_ABSTRACT, T_READONLY], true)) $mods[] = strtolower($t[$q][1]); elseif (!(is_array($t[$q]) && $t[$q][0] === T_WHITESPACE)) break; }
            $cls = ['kind' => strtolower($val), 'name' => $t[$j][1], 'mods' => $mods, 'extends' => [], 'implements' => [], 'props' => [], 'methods' => [], 'consts' => [], 'doc' => $pendingDoc];
            $i = $j; $mode = null;
            // extends / implements jusqu'à '{'
            while ($i < $n && $t[$i] !== '{') { $i++;
                if (is_array($t[$i]) && $t[$i][0] === T_EXTENDS) $mode = 'extends';
                elseif (is_array($t[$i]) && $t[$i][0] === T_IMPLEMENTS) $mode = 'implements';
                elseif ($mode && is_array($t[$i]) && in_array($t[$i][0], [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED], true)) $cls[$mode][] = $t[$i][1];
            }
            $depth++; $classDepth = $depth; continue;
        }
        if ($classDepth !== null && $depth === $classDepth) {
            // déclaration de membre : collecte modificateurs puis function / propriété / const
            if (in_array($id, [T_PUBLIC, T_PRIVATE, T_PROTECTED, T_STATIC, T_READONLY, T_FUNCTION, T_CONST, T_ABSTRACT, T_FINAL], true)) {
                $vis = 'public'; $static = false; $j = $i; $type = '';
                while ($j < $n) {
                    $x = $t[$j];
                    if (is_array($x) && in_array($x[0], [T_PUBLIC, T_PRIVATE, T_PROTECTED], true)) $vis = strtolower($x[1]);
                    elseif (is_array($x) && $x[0] === T_STATIC) $static = true;
                    elseif (is_array($x) && in_array($x[0], [T_READONLY, T_ABSTRACT, T_FINAL, T_WHITESPACE, T_COMMENT], true)) {}
                    elseif (is_array($x) && $x[0] === T_FUNCTION) {
                        $k = $next($j); $mname = $t[$k][1];
                        // paramètres
                        $k = $next($k); $pd = 0; $params = []; $cur = ''; $promoted = [];
                        for (; $k < $n; $k++) { $y = $t[$k];
                            if ($y === '(') { $pd++; if ($pd === 1) continue; }
                            if ($y === ')') { $pd--; if ($pd === 0) break; }
                            if ($y === ',' && $pd === 1) { $params[] = $cur; $cur = ''; continue; }
                            if (is_array($y) && $y[0] === T_DOC_COMMENT) continue;
                            if (is_array($y) && $y[0] === T_COMMENT) continue;
                            $cur .= $txt($y);
                        }
                        if (trim($cur) !== '') $params[] = $cur;
                        $ps = [];
                        foreach ($params as $p) { $p = trim(preg_replace('/\s+/', ' ', $p)); if ($p === '') continue;
                            $p = preg_replace('/\s*=.*$/s', '', $p);
                            if (preg_match('/^(?:(public|private|protected)\s+)?(?:readonly\s+)?(.*?)\s*(&?\.{0,3}\$\w+)$/', $p, $m)) {
                                $ps[] = ['name' => ltrim($m[3], '&.'), 'type' => trim($m[2])];
                                if ($m[1] !== '') $promoted[] = ['name' => ltrim($m[3], '&$.'), 'type' => trim($m[2]), 'visibility' => $m[1]];
                            } }
                        // type de retour
                        $ret = ''; $k++;
                        $kk = $next($k - 1);
                        if ($kk < $n && $t[$kk] === ':') { $kk++; while ($kk < $n && $t[$kk] !== '{' && $t[$kk] !== ';') { $ret .= $txt($t[$kk]); $kk++; } }
                        $cls['methods'][] = ['name' => $mname, 'visibility' => $vis, 'static' => $static, 'params' => $ps, 'returns' => trim($ret)];
                        foreach ($promoted as $pp) $cls['props'][] = $pp;
                        $i = $kk - 1; break;
                    }
                    elseif (is_array($x) && $x[0] === T_CONST) { $k = $next($j); $k2 = $next($k); $cname = ($t[$k2] === '=' ) ? $t[$k][1] : $t[$k2][1]; $cls['consts'][] = $cname; $i = $k2; break; }
                    elseif (is_array($x) && $x[0] === T_VARIABLE) { $cls['props'][] = ['name' => substr($x[1], 1), 'type' => trim($type), 'visibility' => $vis, 'static' => $static]; $i = $j; break; }
                    else { $type .= $txt($x); }
                    $j++;
                }
                $pendingDoc = null;
                continue;
            }
        }
        // références à d'autres classes
        if ($id === T_NEW) { $nm = $readName($i); if ($nm !== '') $refs[] = ['new', $nm]; continue; }
        if (in_array($id, [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED], true) && preg_match('/^\\\\?[A-Z]/', $val)) {
            $j = $next($i);
            if ($j < $n && is_array($t[$j]) && $t[$j][0] === T_DOUBLE_COLON) $refs[] = ['static', $val];
            elseif ($j < $n && is_array($t[$j]) && $t[$j][0] === T_VARIABLE) $refs[] = ['type', $val];
            elseif ($j < $n && in_array($t[$j], [')', '{', ',', '|'], true)) $refs[] = ['type', $val];
        }
    }
    return ['ns' => $ns, 'uses' => $uses, 'class' => $cls, 'refs' => $refs, 'strings' => $strings];
}

function resolve(string $name, string $ns, array $uses): string {
    if ($name[0] === '\\') return ltrim($name, '\\');
    $first = explode('\\', $name)[0];
    if (isset($uses[$first])) return $uses[$first] . substr($name, strlen($first));
    return ltrim($ns . '\\' . $name, '\\');
}

$parsed = [];
foreach (phpFiles("$root/src") as $f) {
    $p = parsePhp(file_get_contents($f));
    if (!$p['class']) continue;
    $fq = $p['ns'] . '\\' . $p['class']['name'];
    $parsed[$fq] = $p + ['file' => $rel($f)];
}

$layerOf = function (string $fq) {
    $parts = explode('\\', $fq);
    return count($parts) > 2 ? $parts[1] : 'App';
};
$stereo = ['Controller' => 'contrôleur', 'Repository' => 'dépôt de données', 'Service' => 'service', 'Storage' => 'stockage', 'Sync' => 'service',
    'Core' => 'noyau', 'Note' => 'modèle', 'App' => 'point d\'entrée'];
$cid = fn (string $fq) => 'php:' . str_replace('App\\', '', $fq);
$shortType = function (string $type) { return preg_replace('/(?:\\\\?[A-Za-z_]+\\\\)+([A-Za-z_]+)/', '$1', $type); };

foreach ($parsed as $fq => $p) {
    $c = $p['class'];
    $layer = $layerOf($fq);
    $doc = $c['doc'] ? trim(preg_replace(['#^/\*\*|\*/$#', '#^\s*\* ?#m'], '', $c['doc'])) : '';
    $doc = trim(preg_split('/\n\s*\n|@/', $doc)[0]);
    $st = $c['kind'] === 'interface' ? 'interface' : (str_ends_with($c['name'], 'Exception') ? 'exception' : ($stereo[$layer] ?? 'classe'));
    if ($c['kind'] === 'class' && in_array('abstract', $c['mods'], true)) $st = 'abstraite';
    $addNode([
        'id' => $cid($fq), 'kind' => $c['kind'] === 'interface' ? 'interface' : 'class', 'layer' => $layer,
        'label' => $c['name'], 'stereotype' => $st, 'file' => $p['file'], 'description' => preg_replace('/\s+/', ' ', $doc),
        'attributes' => array_map(fn ($a) => ['name' => $a['name'], 'type' => $shortType($a['type']), 'visibility' => $a['visibility']], $c['props']),
        'operations' => array_map(fn ($m) => ['name' => $m['name'], 'visibility' => $m['visibility'], 'static' => $m['static'],
            'params' => array_map(fn ($x) => ['name' => ltrim($x['name'], '$'), 'type' => $shortType($x['type'])], $m['params']), 'returns' => $shortType($m['returns'])], $c['methods']),
    ]);
}
// arêtes entre classes + bibliothèques
$libUsed = [];
foreach ($parsed as $fq => $p) {
    $c = $p['class']; $from = $cid($fq);
    foreach ($c['extends'] as $x) { $r = resolve($x, $p['ns'], $p['uses']); if (isset($parsed[$r])) $addEdge($from, $cid($r), 'hérite'); }
    foreach ($c['implements'] as $x) { $r = resolve($x, $p['ns'], $p['uses']); if (isset($parsed[$r])) $addEdge($from, $cid($r), 'implémente'); }
    $types = [];
    foreach ($c['props'] as $a) foreach (preg_split('/[|?&]/', $a['type']) as $x) if ($x !== '') $types[] = ['type', $x];
    foreach ($c['methods'] as $m) foreach (array_merge(array_column($m['params'], 'type'), [$m['returns']]) as $ty) foreach (preg_split('/[|?&\s]/', $ty) as $x) if ($x !== '' && preg_match('/^\\\\?[A-Z]/', $x)) $types[] = ['type', $x];
    foreach (array_merge($p['refs'], $types) as [$how, $x]) {
        if (in_array(strtolower($x), ['self', 'static', 'parent'], true)) continue;
        $r = resolve($x, $p['ns'], $p['uses']);
        if (isset($parsed[$r])) { $addEdge($from, $cid($r), $how === 'new' ? 'crée' : 'utilise'); continue; }
        foreach ($composerLibs as $prefix => $pkg) if (str_starts_with($r, $prefix)) { $libUsed[$pkg] = true; $addEdge($from, 'lib:' . $pkg, 'bibliothèque'); }
    }
    foreach ($p['uses'] as $u) foreach ($composerLibs as $prefix => $pkg) if (str_starts_with($u, $prefix)) { $libUsed[$pkg] = true; $addEdge($from, 'lib:' . $pkg, 'bibliothèque'); }
}
// « crée » prime sur « utilise » : on retire les doublons utilise quand crée existe
foreach ($edges as $k => $e) if ($e['kind'] === 'utilise' && isset($edges["{$e['from']}|{$e['to']}|crée"])) unset($edges[$k]);

foreach ($composerJson['require'] ?? [] as $pkg => $ver) {
    if (!str_contains($pkg, '/')) continue;
    $addNode(['id' => 'lib:' . $pkg, 'kind' => 'library', 'layer' => 'Bibliothèques', 'label' => $pkg, 'stereotype' => 'bibliothèque PHP',
        'file' => 'composer.json', 'description' => "Dépendance Composer $ver"]);
}

/* ---------- 2. Tables (migrations/) ---------- */
$tables = [];
foreach (glob("$root/migrations/*.sql") ?: [] as $f) {
    $sql = preg_replace('/--[^\n]*/', '', file_get_contents($f));
    preg_match_all('/CREATE TABLE\s+`?(\w+)`?\s*\((.*?)\)\s*ENGINE/si', $sql, $mm, PREG_SET_ORDER);
    foreach ($mm as [, $tname, $body]) {
        $tables[$tname] = ['cols' => [], 'fks' => [], 'file' => $rel($f)];
        foreach (preg_split('/,\s*\n/', $body) as $line) {
            $line = trim($line);
            if (preg_match('/^PRIMARY KEY\s*\(([^)]+)\)/i', $line, $m)) { $pks = array_map('trim', explode(',', $m[1])); foreach ($tables[$tname]['cols'] as $ci => $col) if (in_array($col['name'], $pks, true)) { $tables[$tname]['cols'][$ci]['key'] = 'PK'; $tables[$tname]['cols'][$ci]['null'] = false; } continue; }
            if (preg_match('/FOREIGN KEY\s*\((\w+)\)\s*REFERENCES\s+(\w+)\s*\((\w+)\)(.*)$/i', $line, $m)) { $tables[$tname]['fks'][] = ['col' => $m[1], 'table' => $m[2], 'ref' => $m[3]]; continue; }
            if (preg_match('/^(KEY|UNIQUE KEY|FULLTEXT|INDEX|CONSTRAINT)/i', $line)) continue;
            if (preg_match('/^`?(\w+)`?\s+([A-Z]+(?:\([^)]*\))?(?:\s+UNSIGNED)?)(.*)$/i', $line, $m)) {
                $tables[$tname]['cols'][] = ['name' => $m[1], 'type' => strtoupper($m[2]) === $m[2] ? $m[2] : strtoupper($m[2]),
                    'null' => !preg_match('/NOT NULL|PRIMARY KEY/i', $m[3]), 'key' => preg_match('/PRIMARY KEY/i', $m[3]) ? 'PK' : (preg_match('/UNIQUE/i', $m[3]) ? 'UQ' : null)];
            }
        }
    }
    preg_match_all('/ALTER TABLE\s+(\w+)(.*?);/si', $sql, $am, PREG_SET_ORDER);
    foreach ($am as [, $tname, $body]) {
        preg_match_all('/ADD COLUMN\s+(\w+)\s+([A-Z]+(?:\([^)]*\))?(?:\s+UNSIGNED)?)([^,]*)/i', $body, $cm, PREG_SET_ORDER);
        foreach ($cm as [, $cn, $ct, $rest]) $tables[$tname]['cols'][] = ['name' => $cn, 'type' => $ct, 'null' => !preg_match('/NOT NULL/i', $rest), 'key' => null, 'added' => $rel($f)];
    }
}
foreach ($tables as $tname => $t) {
    $fkCols = array_column($t['fks'], 'table', 'col');
    $addNode(['id' => 'table:' . $tname, 'kind' => 'table', 'layer' => 'Base de données', 'label' => $tname, 'stereotype' => 'table MySQL', 'file' => $t['file'],
        'attributes' => array_map(fn ($c) => ['name' => $c['name'], 'type' => $c['type'] . ($c['null'] ? ' NULL' : ''), 'key' => $c['key'] ?? (isset($fkCols[$c['name']]) ? 'FK' : null)], $t['cols'])]);
    foreach ($t['fks'] as $fk) $addEdge('table:' . $tname, 'table:' . $fk['table'], 'clé étrangère', $fk['col'] . ' → ' . $fk['table'] . '.' . $fk['ref']);
}
// SQL dans le code → lit / écrit
foreach ($parsed as $fq => $p) {
    foreach ($p['strings'] as $s) {
        if (!preg_match('/\b(SELECT|INSERT|UPDATE|DELETE|REPLACE)\b/', $s)) continue;
        $write = [];
        if (preg_match_all('/\b(?:INSERT(?:\s+IGNORE)?\s+INTO|REPLACE\s+INTO|UPDATE|DELETE\s+FROM)\s+`?(\w+)/i', $s, $w)) $write = $w[1];
        foreach ($write as $tb) if (isset($tables[$tb])) $addEdge($cid($fq), 'table:' . $tb, 'écrit');
        if (preg_match_all('/\b(?:FROM|JOIN)\s+`?(\w+)/i', $s, $r)) foreach ($r[1] as $tb) if (isset($tables[$tb]) && !in_array($tb, $write, true)) $addEdge($cid($fq), 'table:' . $tb, 'lit');
    }
}

/* ---------- 3. Gabarits (templates/) ---------- */
$tplNames = [];
foreach (phpFiles("$root/templates") as $f) {
    $name = substr($rel($f), strlen('templates/'), -4);
    $tplNames[$name] = $f;
    $src = file_get_contents($f);
    $vars = [];
    if (preg_match_all('/\$(\w+)/', $src, $vm)) $vars = array_values(array_diff(array_unique($vm[1]), ['e', 'this', 'asset', 'n', 'i', 'k', 'v', 'item', 'tag', 'type', 'row', 'value', 'key', 'note', 'link']));
    $addNode(['id' => 'tpl:' . $name, 'kind' => 'template', 'layer' => 'Gabarits', 'label' => $name . '.php', 'stereotype' => 'gabarit HTML', 'file' => $rel($f),
        'attributes' => array_map(fn ($v) => ['name' => $v, 'type' => 'variable'], array_slice($vars, 0, 30))]);
}
foreach ($tplNames as $name => $f) {
    $src = file_get_contents($f);
    if (preg_match_all("#require\s+__DIR__\s*\.\s*'/([\w/-]+)\.php'#", $src, $m)) foreach ($m[1] as $inc) { $dir = dirname($name); $target = ltrim(($dir === '.' ? '' : $dir . '/') . $inc, '/'); if (isset($tplNames[$target])) $addEdge('tpl:' . $name, 'tpl:' . $target, 'inclut'); }
    if (preg_match_all('#/assets/(js|vendor)/([\w./-]+?\.js)#', $src, $m, PREG_SET_ORDER)) foreach ($m as [, $kind, $path]) {
        $id = $kind === 'js' ? 'js:' . $path : 'vendor:' . explode('/', $path)[0];
        $addEdge('tpl:' . $name, $id, 'charge');
    }
}
// contrôleurs → gabarits (chaînes littérales égales à un nom de gabarit)
foreach ($parsed as $fq => $p) foreach ($p['strings'] as $s) if (isset($tplNames[$s]) && $s !== 'layout/main') $addEdge($cid($fq), 'tpl:' . $s, 'affiche');
$addEdge('php:Core\\View', 'tpl:layout/main', 'affiche', 'layout de toutes les pages');

/* ---------- 4. JavaScript ---------- */
foreach (glob("$root/public/assets/js/*.js") ?: [] as $f) {
    $base = basename($f); $src = file_get_contents($f);
    preg_match_all('/^\s*(?:async\s+)?function\s+(\w+)\s*\(([^)]*)\)/m', $src, $m, PREG_SET_ORDER);
    $doc = '';
    if (preg_match('#^\s*/\*\*?(.*?)\*/#s', $src, $dm) || preg_match('#^\s*((?://[^\n]*\n)+)#', $src, $dm)) $doc = trim(preg_replace(['#^\s*[*/]+ ?#m', '/\s+/'], ['', ' '], $dm[1]));
    $addNode(['id' => 'js:' . $base, 'kind' => 'script', 'layer' => 'JavaScript', 'label' => $base, 'stereotype' => 'script navigateur', 'file' => $rel($f), 'description' => mb_substr($doc, 0, 220),
        'operations' => array_map(fn ($x) => ['name' => $x[1], 'visibility' => 'public', 'params' => array_map(fn ($a) => ['name' => trim($a), 'type' => ''], array_filter(array_map('trim', explode(',', $x[2])))), 'returns' => ''], $m)]);
}
foreach (glob("$root/public/assets/vendor/*", GLOB_ONLYDIR) ?: [] as $d) {
    $addNode(['id' => 'vendor:' . basename($d), 'kind' => 'library', 'layer' => 'Bibliothèques', 'label' => basename($d), 'stereotype' => 'bibliothèque JS', 'file' => $rel($d)]);
}

/* ---------- 5. Routes (pages et API) ---------- */
$app = is_file("$root/src/App.php") ? (string) file_get_contents("$root/src/App.php") : '';
preg_match_all('/\$(\w+)\s*=\s*new\s+(\w+)\s*\(/', $app, $vm, PREG_SET_ORDER);
$varClass = [];
foreach ($vm as [, $v, $c]) $varClass[$v] = $c;
preg_match_all('/\$this->(\w+)\s*=\s*new\s+(\w+)\s*\(/', $app, $vm2, PREG_SET_ORDER);
foreach ($vm2 as [, $v, $c]) $varClass[$v] = $c;
$fqByShort = [];
foreach ($parsed as $fq => $p) $fqByShort[$p['class']['name']] = $fq;
$routes = [];
foreach (explode("\n", $app) as $line) {
    if (!preg_match("/\\\$r->(get|post)\\(\s*'([^']*)'(\s*\.\s*\\\$\w+)?(.*)$/", $line, $m)) continue;
    [$all, $verb, $path, $suffix, $rest] = $m;
    if ($suffix) $path .= '{logo|favicon}';
    $guard = str_contains($rest, 'requireAdmin') ? 'admin' : (str_contains($rest, 'requireUser') ? 'connecté' : 'public');
    if (preg_match("/\[\\\$(\w+),\s*'(\w+)'\]/", $rest, $h) || preg_match('/\$(\w+)->(\w+)\(/', $rest, $h)) {
        $routes[] = ['verb' => strtoupper($verb), 'path' => $path, 'ctrl' => $varClass[$h[1]] ?? $h[1], 'method' => $h[2], 'guard' => $guard];
    }
}
$groupOf = function (string $path) { $seg = explode('/', trim($path, '/'));
    if ($seg[0] === '') return '/';
    if ($seg[0] === 'api') return '/api/' . $seg[1];
    if ($seg[0] === 'media') return '/media';
    if ($seg[0] === 'github' && ($seg[1] ?? '') === 'webhook') return '/github/webhook';
    return '/' . $seg[0]; };
$groups = [];
foreach ($routes as $r) $groups[$groupOf($r['path'])][] = $r;
$routeIdByPath = [];
foreach ($groups as $g => $rs) {
    $isApi = str_starts_with($g, '/api') || $g === '/github/webhook' || $g === '/media';
    $guards = array_unique(array_column($rs, 'guard'));
    $addNode(['id' => 'route:' . $g, 'kind' => $isApi ? 'api' : 'page', 'layer' => $isApi ? 'API' : 'Pages', 'label' => $g,
        'stereotype' => $isApi ? 'point d\'API' : 'page', 'file' => 'src/App.php', 'description' => 'Accès : ' . implode(', ', $guards),
        'operations' => array_map(fn ($r) => ['name' => $r['verb'] . ' ' . $r['path'], 'visibility' => $r['guard'] === 'public' ? 'public' : 'protected', 'params' => [], 'returns' => $r['ctrl'] . '::' . $r['method']], $rs)]);
    foreach ($rs as $r) { $routeIdByPath[$r['path']] = 'route:' . $g; if (isset($fqByShort[$r['ctrl']])) $addEdge('route:' . $g, $cid($fqByShort[$r['ctrl']]), 'appelle', $r['method'] . '()'); }
}
$findRoute = function (string $url) use ($routes, $groupOf, $groups) { $u = strtok($url, '?'); foreach ($routes as $r) { $re = '#^' . preg_replace('/\\\\\{[^}]+\\\\\}/', '[^/]+', preg_quote($r['path'], '#')) . '$#'; if (preg_match($re, $u)) return 'route:' . $groupOf($r['path']); }
    $g = $groupOf($u); return isset($groups[$g]) ? 'route:' . $g : null; };
// formulaires et data-src des gabarits → routes ; fetch des scripts → routes
foreach ($tplNames as $name => $f) {
    $src = file_get_contents($f);
    if (preg_match_all('#action="(/[^"<]*)#', $src, $m)) foreach ($m[1] as $u) if ($id = $findRoute($u)) $addEdge('tpl:' . $name, $id, 'envoie le formulaire');
    if (preg_match_all("#['\"](/api/[a-z/-]+)#", $src, $m)) foreach ($m[1] as $u) if ($id = $findRoute($u)) $addEdge('tpl:' . $name, $id, 'appelle l\'API');
}
foreach (glob("$root/public/assets/js/*.js") ?: [] as $f) {
    if (preg_match_all("#['\"](/api/[a-z/-]+)#", file_get_contents($f), $m)) foreach ($m[1] as $u) if ($id = $findRoute($u)) $addEdge('js:' . basename($f), $id, 'appelle l\'API');
}
// graph.js lit son URL dans data-src : relier au même point d'API que le gabarit
foreach ($edges as $e) if (str_starts_with($e['from'], 'tpl:') && $e['kind'] === 'appelle l\'API') foreach ($edges as $e2) if ($e2['from'] === $e['from'] && $e2['to'] === 'js:graph.js') $addEdge('js:graph.js', $e['to'], 'appelle l\'API', 'via data-src');

/* ---------- 6. Points d'entrée (public/index.php, bin/) ---------- */
foreach (array_filter(array_merge(["$root/public/index.php"], glob("$root/bin/*.php") ?: []), 'is_file') as $f) {
    $p = parsePhp(file_get_contents($f)); $id = 'entry:' . $rel($f);
    $doc = '';
    if (preg_match('#/\*\*(.*?)\*/#s', file_get_contents($f), $dm)) $doc = trim(preg_replace(['#^\s*\* ?#m', '/\s+/'], ['', ' '], $dm[1]));
    $addNode(['id' => $id, 'kind' => 'entry', 'layer' => 'Points d\'entrée', 'label' => $rel($f), 'stereotype' => str_starts_with($rel($f), 'bin/') ? 'script CLI' : 'contrôleur frontal', 'file' => $rel($f), 'description' => mb_substr($doc, 0, 220)]);
    foreach ($p['refs'] as [$how, $x]) { $r = resolve($x, $p['ns'], $p['uses']); if (isset($parsed[$r])) $addEdge($id, $cid($r), $how === 'new' ? 'crée' : 'utilise'); }
}

/* ---------- 7. Ajouts manuels conservés (formats, précisions) ---------- */
foreach ($previous['nodes'] ?? [] as $n) if (($n['origin'] ?? '') === 'manuelle' && isset($n['id'])) $addNode($n);
foreach ($previous['edges'] ?? [] as $e) if (($e['origin'] ?? '') === 'manuelle' && isset($e['from'], $e['to'], $e['kind'])) {
    $addEdge($e['from'], $e['to'], $e['kind'], $e['label'] ?? null);
    $edges["{$e['from']}|{$e['to']}|{$e['kind']}"]['origin'] = 'manuelle';
}

// nettoyage : arêtes vers des blocs inconnus
foreach ($edges as $k => $e) if (!isset($nodes[$e['from']], $nodes[$e['to']])) unset($edges[$k]);
foreach ($nodes as &$n) $n += ['origin' => 'auto']; unset($n);

$commit = trim((string) @shell_exec('git -C ' . escapeshellarg($root) . ' rev-parse --short HEAD 2>/dev/null'));
$json = json_encode([
    'format' => 'idee-hall/carte-du-code',
    'version' => 1,
    'project' => $projectName,
    'source' => ['repo' => $repoName, 'commit' => $commit],
    'generated_at' => gmdate('c'),
    // Bandes de l'affichage, de haut en bas (chaque bloc va dans la bande de sa couche)
    'bands' => [
        ['label' => 'Pages et API', 'layers' => ['Pages', 'API', 'Points d\'entrée']],
        ['label' => 'Gabarits et scripts', 'layers' => ['Gabarits', 'JavaScript']],
        ['label' => 'Contrôleurs', 'layers' => ['App', 'Controller']],
        ['label' => 'Services et stockage', 'layers' => ['Service', 'Sync', 'Storage']],
        ['label' => 'Modèle et dépôts de données', 'layers' => ['Note', 'Repository', 'Model', 'Entity']],
        ['label' => 'Noyau', 'layers' => ['Core']],
        ['label' => 'Formats et bibliothèques', 'layers' => ['Formats', 'Bibliothèques']],
        ['label' => 'Base de données', 'layers' => ['Base de données']],
    ],
    'nodes' => array_values($nodes),
    'edges' => array_values($edges),
], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";

if ($output === null) {
    echo $json;
    exit(0);
}
file_put_contents($output, $json);
fwrite(STDOUT, sprintf("Carte écrite dans %s : %d blocs, %d liens (commit %s).\n", $output, count($nodes), count($edges), $commit ?: '?'));
