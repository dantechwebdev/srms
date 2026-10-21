<?php
$root = rtrim($argv[1], '/');
$maps = ['App\\' => 'app', 'Database\\Factories\\' => 'database/factories', 'Database\\Seeders\\' => 'database/seeders', 'Tests\\' => 'tests'];
$dirs = ['app', 'database', 'tests', 'routes', 'bootstrap', 'config'];
$missing = []; $checked = 0;
foreach ($dirs as $d) {
    if (!is_dir("$root/$d")) continue;
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$root/$d", FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        if ($f->getExtension() !== 'php') continue;
        $src = file_get_contents($f->getPathname());
        $code = '';
        foreach (token_get_all($src) as $tok) { if (is_array($tok) && in_array($tok[0], [T_COMMENT, T_DOC_COMMENT], true)) continue; $code .= is_array($tok) ? $tok[1] : $tok; }
        preg_match_all('/(?<![A-Za-z0-9_$])\\\\?((?:App|Database\\\\Factories|Database\\\\Seeders|Tests)\\\\[A-Za-z0-9_\\\\]+)/', $code, $m);
        foreach (array_unique($m[1]) as $fqcn) {
            $fqcn = rtrim($fqcn, '\\');
            $checked++;
            $ok = false;
            foreach ($maps as $prefix => $dir) {
                if (str_starts_with($fqcn . '\\', $prefix) && $fqcn . '\\' === $prefix) { $ok = true; break; }
                if (str_starts_with($fqcn, $prefix)) {
                    $p = "$root/$dir/" . str_replace('\\', '/', substr($fqcn, strlen($prefix)));
                    if (is_file("$p.php") || is_dir($p)) { $ok = true; break; }
                }
            }
            if (!$ok) $missing[$fqcn][] = substr($f->getPathname(), strlen($root) + 1);
        }
    }
}
ksort($missing);
foreach ($missing as $c => $files) echo "UNRESOLVED $c  <- " . implode(', ', array_slice(array_unique($files), 0, 3)) . "\n";
echo "\nchecked $checked references, " . count($missing) . " unresolved\n";
exit($missing ? 1 : 0);
