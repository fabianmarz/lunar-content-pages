<?php

namespace LunarContentPages\Support;

/**
 * Guard for custom menu link URLs. Shared by the editor validation and the resolver (defence in
 * depth: imported or legacy rows bypass validation).
 */
final class MenuUrl
{
    public static function isSafe(string $url): bool
    {
        if ($url === '' || preg_match('/[\x00-\x20\x7f]/', $url) === 1 || str_contains($url, '\\')) {
            return false;
        }

        if (str_starts_with($url, '//')) {
            return false;
        }

        if ($url[0] === '/' || $url[0] === '#' || $url[0] === '?') {
            return true;
        }

        if (preg_match('/^([a-z][a-z0-9+.-]*):/i', $url, $match) !== 1) {
            return false;
        }

        $scheme = strtolower($match[1]);

        if ($scheme === 'mailto' || $scheme === 'tel') {
            return strlen($url) > strlen($scheme) + 1;
        }

        if ($scheme === 'http' || $scheme === 'https') {
            return (string) parse_url($url, PHP_URL_HOST) !== '';
        }

        return false;
    }
}
