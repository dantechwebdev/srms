<?php
$root = rtrim($argv[1], '/');
$maps = [];
foreach (array_slice($argv, 2) as $m) { [$ns, $dir] = explode('=', $m, 2); $maps[$dir] = $ns; }

function declared(string $file): array {
    $t = token_get_all(file_get_contents($file));
    $ns = ''; $classes = []; $depth = 0; $n = count($t);
    for ($i = 0; $i < $n; $i++) {
        $tok = $t[$i];
        if (is_array($tok) && $tok[0] === T_NAMESPACE) {
            $j = $i + 1; $name = '';
            while ($j < $n && $t[$j] !== ';' && $t[$j] !== '{') {
                if (is_array($t[$j]) && in_array($t[$j][0], [T_STRING, T_NAME_QUALIFIED, T_NS_SEPARATOR], true)) $name .= $t[$j][1];
                $j++;
            }
            $ns = $name;
        }
        if ($tok === '{' || (is_array($tok) && in_array($tok[0], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true))) $depth++;
        if ($tok === '}') $depth--;
        if ($depth === 0 && is_array($tok) && in_array($tok[0], [T_CLASS, T_INTERFACE, T_TRAIT, T_ENUM], true)) {
            $p = $i - 1; while ($p >= 0 && is_array($t[$p]) && $t[$p][0] === T_WHITESPACE) $p--;
            if ($p >= 0 && is_array($t[$p]) && in_array($t[$p][0], [T_DOUBLE_COLON, T_NEW], true)) continue;
            $j = $i + 1; while (is_array($t[$j]) && $t[$j][0] === T_WHITESPACE) $j++;
            if (is_array($t[$j]) && $t[$j][0] === T_STRING) $classes[] = $t[$j][1];
        }
    }
    return [$ns, $classes];
}

$bad = 0; $total = 0;
foreach ($maps as $dir => $prefix) {
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$root/$dir", FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        if ($f->getExtension() !== 'php') continue;
        $path = $f->getPathname();
        [$ns, $classes] = declared($path);
        if (!$classes) continue;
        $total++;
        $rel = substr($path, strlen("$root/$dir/"));
        $expectedNs = rtrim($prefix . str_replace('/', '\\', dirname($rel) === '.' ? '' : dirname($rel)), '\\');
        $expectedName = basename($rel, '.php');
        $ok = count($classes) === 1 && $classes[0] === $expectedName && $ns === $expectedNs;
        if (!$ok) { $bad++; echo "NON-PSR4: " . substr($path, strlen($root) + 1) . "  declares [" . implode(', ', $classes) . "] ns=$ns (expected {$expectedNs}\\{$expectedName})\n"; }
    }
}
echo "\nchecked $total class files, $bad non-compliant\n";
exit($bad ? 1 : 0);
