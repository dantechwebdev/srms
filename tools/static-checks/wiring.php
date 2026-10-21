<?php
$root = $argv[1];
$missingPages = [];
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$root/app/Http/Controllers", FilesystemIterator::SKIP_DOTS));
foreach ($it as $f) {
    if ($f->getExtension() !== 'php') continue;
    preg_match_all("/Inertia::render\(\s*'([^']+)'/", file_get_contents($f), $m);
    foreach ($m[1] as $c) if (!is_file("$root/resources/js/pages/$c.jsx")) $missingPages[$c][] = basename($f->getPathname());
}
ksort($missingPages);
echo "Inertia pages referenced by controllers but MISSING a .jsx file:\n";
foreach ($missingPages as $c => $fs) echo "  - $c  (" . implode(', ', array_unique($fs)) . ")\n";
if (!$missingPages) echo "  (none)\n";

$routes = file_get_contents("$root/routes/web.php") . @file_get_contents("$root/routes/provider.php") . @file_get_contents("$root/routes/public_api.php");
preg_match_all('/^use\s+([\w\\\\]+?)(?:\s+as\s+(\w+))?;/m', $routes, $u, PREG_SET_ORDER);
$alias = [];
foreach ($u as $x) { $short = $x[2] ?? substr($x[1], strrpos($x[1], '\\') + 1); $alias[$short] = $x[1]; }
preg_match_all('/\[(\w+)::class,\s*\'(\w+)\'\]/', $routes, $r, PREG_SET_ORDER);
$bad = 0; $seen = [];
foreach ($r as $x) {
    [$_, $short, $method] = $x;
    if (isset($seen["$short::$method"])) continue; $seen["$short::$method"] = 1;
    $fq = $alias[$short] ?? null;
    if (!$fq) { echo "  route uses unimported controller $short\n"; $bad++; continue; }
    $file = "$root/app/" . str_replace('\\', '/', substr($fq, 4)) . '.php';
    if (!is_file($file)) { echo "  controller file missing: $fq\n"; $bad++; continue; }
    if (!preg_match('/function\s+' . preg_quote($method, '/') . '\s*\(/', file_get_contents($file))) { echo "  $short::$method() not defined\n"; $bad++; }
}
echo "\nRoute->controller method check: " . count($seen) . " distinct handlers, $bad broken\n";
