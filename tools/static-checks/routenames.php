<?php
$root = $argv[1];
$defs = ''; foreach (glob("$root/routes/*.php") as $f) $defs .= file_get_contents($f);
preg_match_all("/->name\('([^']+)'\)/", $defs, $m);
$leaves = []; $prefixes = [];
foreach ($m[1] as $n) { $leaves[rtrim($n, '.')] = 1; if (str_ends_with($n, '.')) $prefixes[rtrim($n, '.')] = 1; }
$used = [];
foreach (['app', 'tests', 'resources/views'] as $d) {
    if (!is_dir("$root/$d")) continue;
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$root/$d", FilesystemIterator::SKIP_DOTS)) as $f) {
        if (!in_array($f->getExtension(), ['php'], true)) continue;
        preg_match_all("/(?<![\w>])route\(\s*'([a-z0-9_.\-]+)'/", file_get_contents($f), $r);
        foreach ($r[1] as $n) $used[$n][] = substr($f->getPathname(), strlen($root) + 1);
    }
}
$bad = 0;
$resolves = function (array $parts) use (&$resolves, $leaves, $prefixes): bool {
    if (isset($leaves[implode('.', $parts)])) return true;
    if (count($parts) > 1 && isset($prefixes[$parts[0]])) return $resolves(array_slice($parts, 1));
    return false;
};
foreach ($used as $name => $files) {
    if (!$resolves(explode('.', $name))) { $bad++; echo "SUSPECT route name '$name' <- " . $files[0] . "\n"; }
}
echo count($used) . " distinct route names used, $bad suspect\n";
