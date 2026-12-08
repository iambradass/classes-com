<?php
/**
 * Evergreen short links: classes.cnattitle.com/legal-update (and
 * /legal-updates) always open the next Legal Update class, so nobody has to
 * repoint a redirect each cycle. Until 2026-12-08 the short link was a
 * hand-edited 302 in .htaccess and kept sending people to October's
 * classes after the December ones were scheduled.
 *
 * .htaccess rewrites the short link to /next-class.php?course=<key>, keeping
 * the original query string (?ref=jami ...), which this script passes on.
 *
 * Picks the earliest published, listed, non-private class of that course
 * (by TREC course number) that has not ended yet, reading Supabase with the
 * public anon key the class pages already use. Nothing scheduled, or
 * Supabase unreachable: the course page, which has the interest list.
 */

header('Cache-Control: no-store, max-age=0');

$COURSES = [
  'legal-update' => [
    'numbers'  => ['10279-RENE', '10280-RENE'],
    'fallback' => '/courses/legal-update/',
  ],
];

$SUPABASE_URL = 'https://etopfohypgfmedxqigcg.supabase.co';
$ANON = 'sb_publishable_kVjO_2KdU92WMKMOX-lqJw_u80F-UzP';

$key = isset($_GET['course']) ? (string)$_GET['course'] : '';
if (!isset($COURSES[$key])) {
  header('Location: /', true, 302);
  exit;
}
$course = $COURSES[$key];

// Everything on the short link except our own routing parameter.
$pass = $_GET;
unset($pass['course']);
$qs = http_build_query($pass);
$suffix = $qs === '' ? '' : '?' . $qs;

$now = gmdate('Y-m-d\TH:i:s\Z');
$params = [
  'published'      => 'eq.true',
  'unlisted'       => 'eq.false',
  'is_private'     => 'eq.false',
  'course_numbers' => 'ov.{' . implode(',', $course['numbers']) . '}',
  'or'             => '(end_at.gte.' . $now . ',and(end_at.is.null,start_at.gte.' . $now . '))',
  'order'          => 'start_at.asc',
  'limit'          => '1',
  'select'         => 'slug',
];
$url = $SUPABASE_URL . '/rest/v1/classes?' . http_build_query($params);

$slug = null;
$ch = curl_init($url);
curl_setopt_array($ch, [
  CURLOPT_RETURNTRANSFER => true,
  CURLOPT_TIMEOUT        => 6,
  CURLOPT_CONNECTTIMEOUT => 4,
  CURLOPT_HTTPHEADER     => ['apikey: ' . $ANON, 'Authorization: Bearer ' . $ANON],
  CURLOPT_USERAGENT      => 'CNAT-NextClass/1.0 (classes.cnattitle.com)',
]);
$body = curl_exec($ch);
$code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);
if ($body !== false && $code === 200) {
  $rows = json_decode($body, true);
  if (is_array($rows) && isset($rows[0]['slug']) && preg_match('/^[a-z0-9-]+$/', $rows[0]['slug'])) {
    $slug = $rows[0]['slug'];
  }
}

$target = $slug ? '/c/' . $slug : $course['fallback'];
header('Location: ' . $target . $suffix, true, 302);
exit;
