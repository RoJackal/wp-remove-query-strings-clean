<?php
declare(strict_types=1);
if (!defined('ABSPATH')) {
    exit;
}
final readonly class Wprqsfsr_Core
{
    private string $siteHost;
    private int $siteHostLength;
    public function __construct()
    {
        $this->siteHost = strtolower((string) wp_parse_url(home_url('/'), PHP_URL_HOST));
        $this->siteHostLength = strlen($this->siteHost);
    }
    public function register(): void
    {
        if (is_admin()) {
            return;
        }
        add_filter('script_loader_src', [$this, 'removeQueryString'], 15);
        add_filter('style_loader_src', [$this, 'removeQueryString'], 15);
        add_filter('script_module_loader_src', [$this, 'removeQueryString'], 15);
    }
    public function removeQueryString(mixed $source): mixed
    {
        if (!is_string($source)) {
            return $source;
        }
        $queryPosition = strpos($source, '?');
        if ($queryPosition === false) {
            return $source;
        }
        if ($queryPosition < 3 || ($source[$queryPosition - 1] !== 's' && $source[$queryPosition - 1] !== 'S')) {
            return $source;
        }
        if (
            substr_compare($source, '.js', $queryPosition - 3, 3, true) !== 0
            && ($queryPosition < 4 || (
                substr_compare($source, '.css', $queryPosition - 4, 4, true) !== 0
                && substr_compare($source, '.mjs', $queryPosition - 4, 4, true) !== 0
            ))
        ) {
            return $source;
        }
        return $this->isLocal($source) ? substr($source, 0, $queryPosition) : $source;
    }
    private function isLocal(string $source): bool
    {
        $hostOffset = match (true) {
            strncasecmp($source, 'https://', 8) === 0 => 8,
            strncasecmp($source, 'http://', 7) === 0 => 7,
            str_starts_with($source, '//') => 2,
            default => 0,
        };
        if ($hostOffset === 0) {
            return !str_contains(substr($source, 0, strcspn($source, '/?#')), ':');
        }
        if (
            $this->siteHostLength > 0
            && ($source[$hostOffset + $this->siteHostLength] ?? '') === '/'
            && substr_compare($source, $this->siteHost, $hostOffset, $this->siteHostLength, true) === 0
        ) {
            return true;
        }
        $resourceHost = wp_parse_url($source, PHP_URL_HOST);
        return is_string($resourceHost) && strcasecmp($resourceHost, $this->siteHost) === 0;
    }
}
