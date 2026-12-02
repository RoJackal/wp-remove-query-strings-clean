<?php
declare(strict_types=1);
define('ABSPATH', __DIR__);
$GLOBALS['wprqsfsr_admin'] = false;
$GLOBALS['wprqsfsr_filters'] = [];
function is_admin(): bool
{
    return $GLOBALS['wprqsfsr_admin'];
}
function add_filter(string $hook, callable $callback, int $priority = 10, int $acceptedArgs = 1): bool
{
    $GLOBALS['wprqsfsr_filters'][$hook] = [$callback, $priority, $acceptedArgs];
    return true;
}
function home_url(string $path = ''): string
{
    return 'https://example.com' . $path;
}
function wp_parse_url(string $url, int $component = -1): string|int|array|false|null
{
    if (str_starts_with($url, '//')) {
        $url = 'https:' . $url;
    }
    return parse_url($url, $component);
}
function fail(string $message): never
{
    fwrite(STDERR, 'FAIL: ' . $message . PHP_EOL);
    exit(1);
}
require_once __DIR__ . '/../wp-remove-query-strings-from-static-resources/inc/classes/class-wprqsfsr-core.php';
$GLOBALS['wprqsfsr_admin'] = true;
(new Wprqsfsr_Core())->register();
if ($GLOBALS['wprqsfsr_filters'] !== []) {
    fail('filters must not be registered in wp-admin');
}
$GLOBALS['wprqsfsr_admin'] = false;
$filter = new Wprqsfsr_Core();
$filter->register();
$expectedHooks = ['script_loader_src', 'style_loader_src', 'script_module_loader_src'];
if (array_keys($GLOBALS['wprqsfsr_filters']) !== $expectedHooks) {
    fail('expected hooks: ' . implode(', ', $expectedHooks));
}
$tests = [
    ['https://example.com/app.css?ver=1', 'https://example.com/app.css'],
    ['https://example.com/app.CSS?ver=1', 'https://example.com/app.CSS'],
    ['https://EXAMPLE.COM/app.js?v=2', 'https://EXAMPLE.COM/app.js'],
    ['HTTPS://example.com/app.js?v=2', 'HTTPS://example.com/app.js'],
    ['http://example.com/app.min.js?ver=6.9', 'http://example.com/app.min.js'],
    ['https://example.com/view.mjs?ver=1', 'https://example.com/view.mjs'],
    ['https://example.com:8443/app.css?ver=1', 'https://example.com:8443/app.css'],
    ['https://user@example.com/app.css?ver=1', 'https://user@example.com/app.css'],
    ['//example.com/app.js?ver=1', '//example.com/app.js'],
    ['/wp-content/app.css?ver=1', '/wp-content/app.css'],
    ['wp-content/app.js?ver=1', 'wp-content/app.js'],
    ['https://example.com/app.css?ver=1#fragment', 'https://example.com/app.css'],
    ['https://cdn.example.net/app.css?ver=1', 'https://cdn.example.net/app.css?ver=1'],
    ['//cdn.example.net/app.js?ver=1', '//cdn.example.net/app.js?ver=1'],
    ['https://example.com.evil.net/app.js?ver=1', 'https://example.com.evil.net/app.js?ver=1'],
    ['https://evil.net/example.com/app.js?ver=1', 'https://evil.net/example.com/app.js?ver=1'],
    ['data:text/css;x=a.css?ver=1', 'data:text/css;x=a.css?ver=1'],
    ['https://example.com/app.php?ver=1', 'https://example.com/app.php?ver=1'],
    ['https://example.com/app.json?ver=1', 'https://example.com/app.json?ver=1'],
    ['https://example.com/app.scss?ver=1', 'https://example.com/app.scss?ver=1'],
    ['https://example.com/app.css', 'https://example.com/app.css'],
    ['.js?x', '.js'],
    ['js?x', 'js?x'],
    ['', ''],
];
foreach ($tests as [$source, $expected]) {
    $actual = $filter->removeQueryString($source);
    if ($actual !== $expected) {
        fail("{$source}" . PHP_EOL . "Expected: {$expected}" . PHP_EOL . "Actual: {$actual}");
    }
}
foreach ([false, null, 0, ['x']] as $passthrough) {
    if ($filter->removeQueryString($passthrough) !== $passthrough) {
        fail('non-string values must pass through unchanged: ' . var_export($passthrough, true));
    }
}
$GLOBALS['wprqsfsr_filters']['style_loader_src'][0]('https://example.com/app.css?ver=1');
final class LegacyFilter
{
    public function removeQueryString(string $source): string
    {
        if (strpos($source, '?') !== false) {
            $path = (string) wp_parse_url($source, PHP_URL_PATH);
            $extension = pathinfo($path, PATHINFO_EXTENSION);
            if (in_array(strtolower($extension), ['css', 'js'], true)) {
                $sourceHost = wp_parse_url($source, PHP_URL_HOST);
                $siteHost = wp_parse_url(home_url(), PHP_URL_HOST);
                if (empty($sourceHost) || $sourceHost === $siteHost) {
                    $source = explode('?', $source)[0];
                }
            }
        }
        return $source;
    }
}
$sources = [
    'https://example.com/wp-content/themes/kadence/assets/css/global.min.css?ver=1.2.3',
    'https://example.com/wp-includes/js/jquery/jquery.min.js?ver=3.7.1',
    'https://example.com/wp-content/plugins/a/app.js?ver=2',
    'https://example.com/wp-includes/css/dist/block-library/style.min.css?ver=6.9',
    '//example.com/app.js?ver=1',
    '/wp-content/app.css?ver=1',
    'https://cdn.example.net/app.css?ver=1',
    'https://example.com/app.php?ver=1',
    'https://example.com/app.css',
    'https://fonts.googleapis.com/css2?family=Inter',
];
$iterations = 50000;
$rounds = 5;
$benchmark = static function (callable $callback) use ($sources, $iterations, $rounds): array {
    $best = PHP_FLOAT_MAX;
    $checksum = 0;
    for ($round = 0; $round < $rounds; $round++) {
        $checksum = 0;
        $start = hrtime(true);
        for ($iteration = 0; $iteration < $iterations; $iteration++) {
            foreach ($sources as $source) {
                $checksum += strlen($callback($source));
            }
        }
        $best = min($best, (hrtime(true) - $start) / 1000000);
    }
    return [$best, $checksum];
};
$legacy = new LegacyFilter();
foreach ($sources as $source) {
    if ($filter->removeQueryString($source) !== $legacy->removeQueryString($source)) {
        fail("current and legacy implementations differ for {$source}");
    }
}
[$currentMilliseconds] = $benchmark([$filter, 'removeQueryString']);
[$legacyMilliseconds] = $benchmark([$legacy, 'removeQueryString']);
printf('PASS: %d behavioural cases' . PHP_EOL, count($tests) + 4);
printf('Current: %.2f ms (best of %d)' . PHP_EOL, $currentMilliseconds, $rounds);
printf('Legacy: %.2f ms (best of %d)' . PHP_EOL, $legacyMilliseconds, $rounds);
printf('Speed ratio: %.2fx' . PHP_EOL, $legacyMilliseconds / $currentMilliseconds);
if ($currentMilliseconds > $legacyMilliseconds) {
    fail('current implementation is slower than the legacy implementation');
}
