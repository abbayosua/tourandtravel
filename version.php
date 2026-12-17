<?php
/**
 * Endpoint versi publik sederhana (frontend).
 * GET /version.php -> JSON {domain, commit, short, branch, time}
 * Format SAMA untuk demo dan domain utama; tanpa info internal server.
 */
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function gitHeadInfo(string $root): array {
    $headFile = $root . '/.git/HEAD';
    if (!is_readable($headFile)) return ['commit' => null, 'short' => null, 'branch' => null];
    $head = trim((string)file_get_contents($headFile));
    if (str_starts_with($head, 'ref:')) {
        $ref = trim(substr($head, 4));
        $branch = basename($ref);
        $refFile = $root . '/.git/' . $ref;
        $commit = is_readable($refFile) ? trim((string)file_get_contents($refFile)) : null;
        return ['commit' => $commit, 'short' => $commit ? substr($commit, 0, 7) : null, 'branch' => $branch];
    }
    return ['commit' => $head, 'short' => substr($head, 0, 7), 'branch' => 'detached'];
}

$info = gitHeadInfo(__DIR__);
echo json_encode([
    'domain' => $_SERVER['HTTP_HOST'] ?? 'unknown',
    'commit' => $info['commit'],
    'short' => $info['short'],
    'branch' => $info['branch'],
    'deployed_at' => ($__hm = ((int)@filemtime(__DIR__ . '/.deploy-stamp') ?: max((int)@filemtime(__DIR__ . '/.git/HEAD'), (int)@filemtime(__DIR__ . '/.git/FETCH_HEAD'), (int)@filemtime(__DIR__ . '/.git/refs/heads/main'), (int)@filemtime(__DIR__ . '/.git/logs/HEAD')))) ? gmdate('c', $__hm) : null,
    'server_time' => gmdate('c'),
], JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . "\n";
