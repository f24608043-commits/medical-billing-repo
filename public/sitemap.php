<?php
// Nexa Growth Solution website — live sitemap for Hostinger. /sitemap.xml is rewritten here (.htaccess).
// Lists every site page (sitemap-pages.json, written by scripts/generate-sitemap.ts) plus the posts
// that are published right now, minus Noindex posts — so the admin's publish/unpublish/noindex
// changes appear immediately. If the database cannot be reached, the static sitemap.xml is served.
$DB_URL = "https://qatnrzckqmkaaayuangy.supabase.co";
$DB_PUBLIC_KEY = "sb_publishable_Me7YNyBGLVTSefytOVfvHw_avlJuJQx";

header('Content-Type: application/xml; charset=UTF-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: public, max-age=300');

function fallback() {
    readfile(__DIR__ . '/sitemap.xml');
    exit;
}

$cfg = json_decode(@file_get_contents(__DIR__ . '/sitemap-pages.json'), true);
if (!is_array($cfg) || empty($cfg['base']) || !is_array($cfg['pages'] ?? null)) fallback();

$now = gmdate('Y-m-d\TH:i:s\Z');
$query = 'select=slug,published_at&status=eq.published&robots_noindex=eq.false&published_at=lte.' . rawurlencode($now)
    . '&order=published_at.desc&limit=1000';
$ctx = stream_context_create(['http' => ['method' => 'GET', 'timeout' => 4, 'ignore_errors' => true,
    'header' => "apikey: {$DB_PUBLIC_KEY}\r\nAccept: application/json\r\n"]]);
$res = @file_get_contents(rtrim($DB_URL, '/') . '/rest/v1/posts?' . $query, false, $ctx);
$status = 0;
foreach ($http_response_header ?? [] as $h) {
    if (preg_match('#^HTTP/\S+\s+(\d{3})#', $h, $m)) $status = (int) $m[1];
}
$posts = is_string($res) ? json_decode($res, true) : null;
if ($status !== 200 || !is_array($posts)) fallback();

$urls = [];
foreach ($cfg['pages'] as $p) {
    if (is_string($p)) $urls[$p] = null;
}
foreach ($posts as $row) {
    $slug = is_array($row) ? ($row['slug'] ?? '') : '';
    if (!is_string($slug) || !preg_match('/^[a-z0-9-]+$/', $slug)) continue;
    $date = is_string($row['published_at'] ?? null) ? substr($row['published_at'], 0, 10) : null;
    $urls['/' . $slug . '/'] = $date;
}

$base = rtrim($cfg['base'], '/');
echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
foreach ($urls as $path => $lastmod) {
    echo "  <url>\n    <loc>" . htmlspecialchars($base . $path, ENT_XML1) . "</loc>\n";
    if ($lastmod) echo "    <lastmod>" . htmlspecialchars($lastmod, ENT_XML1) . "</lastmod>\n";
    echo "  </url>\n";
}
echo "</urlset>\n";
