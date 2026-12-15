<?php

declare(strict_types=1);

namespace MoonShine\Symfony\Translation;

use Composer\InstalledVersions;

/** Language directories in Laravel layout (`<dir>/<locale>/<group>.php`) the translator reads */
final class LangPaths
{
    /** Community package with Laravel-layout MoonShine translations */
    public const string PACKAGE = 'moonshine/ru';

    /**
     * The lang directory of an installed Composer package, or null when the package is not installed.
     * The directory itself may still be missing; resolve() drops such paths.
     */
    public static function detect(string $package = self::PACKAGE): ?string
    {
        if (! class_exists(InstalledVersions::class) || ! InstalledVersions::isInstalled($package)) {
            return null;
        }

        $path = InstalledVersions::getInstallPath($package);

        return $path === null ? null : $path . '/lang';
    }

    /**
     * Existing directories only; relative paths are taken from the project directory. The detected package comes
     * first so every configured directory overrides it (later entries win).
     *
     * @param list<string> $configured
     *
     * @return list<string>
     */
    public static function resolve(array $configured, string $projectDir, ?string $detected = null): array
    {
        $paths = [];

        foreach ($detected === null ? $configured : [$detected, ...$configured] as $path) {
            $isAbsolute = str_starts_with($path, '/') || preg_match('~^[A-Za-z]:[\\\\/]~', $path) === 1;
            $real = realpath($isAbsolute ? $path : $projectDir . '/' . $path);

            if ($real !== false && is_dir($real)) {
                $paths[] = $real;
            }
        }

        return array_values(array_unique($paths));
    }
}
