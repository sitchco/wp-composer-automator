<?php

namespace Sitchco\Composer;

use Composer\Script\Event;

/**
 * Install-time support for sitchco/wp-env-config.
 *
 * Presence-gated: does nothing unless sitchco/wp-env-config is installed in
 * the project, so sites that have not adopted the loader see no behavior
 * change. All operations are warn-first and idempotent; the live
 * local-config.php is never generated here (placeholder defines would win
 * over real values under the loader's define-if-missing cascade).
 */
class EnvConfigScaffolder
{
    private const PACKAGE_NAME = 'sitchco/wp-env-config';
    private const EXAMPLE_FILE = 'local-config.example.php';
    private const GITIGNORE_ENTRIES = ['local-config.php', 'local-tests-config.php'];

    /**
     * Runs the scaffolding checks when sitchco/wp-env-config is installed.
     *
     * @param Event  $event         The Composer event for IO and repository access.
     * @param string $wpContentPath Absolute path to the wp-content directory.
     */
    public static function scaffold(Event $event, string $wpContentPath): void
    {
        $localRepo = $event->getComposer()->getRepositoryManager()->getLocalRepository();
        $package = $localRepo->findPackage(self::PACKAGE_NAME, '*');
        if (! $package) {
            return;
        }

        $io = $event->getIO();
        $webroot = dirname($wpContentPath);
        $installPath = $event->getComposer()->getInstallationManager()->getInstallPath($package);

        self::copyExampleFile($io, $installPath, $webroot);
        self::checkGitignore($io, $webroot);
        self::checkWpConfig($io, $webroot);
    }

    private static function copyExampleFile($io, string $installPath, string $webroot): void
    {
        $source = $installPath . '/' . self::EXAMPLE_FILE;
        $destination = $webroot . '/' . self::EXAMPLE_FILE;

        if (! is_file($source) || file_exists($destination)) {
            return;
        }

        if (! copy($source, $destination)) {
            $io->write('Env config: failed to copy ' . self::EXAMPLE_FILE . ' to the webroot.');

            return;
        }

        $io->write('Env config: copied ' . self::EXAMPLE_FILE . ' to the webroot.');
    }

    private static function checkGitignore($io, string $webroot): void
    {
        $gitignorePath = $webroot . '/.gitignore';
        $lines = is_file($gitignorePath)
            ? array_map('trim', file($gitignorePath, FILE_IGNORE_NEW_LINES) ?: [])
            : [];

        foreach (self::GITIGNORE_ENTRIES as $entry) {
            if (! in_array($entry, $lines, true) && ! in_array('/' . $entry, $lines, true)) {
                $io->write("Env config: WARNING - {$entry} is not listed in .gitignore; add it to avoid committing secrets.");
            }
        }
    }

    private static function checkWpConfig($io, string $webroot): void
    {
        $wpConfigPath = $webroot . '/wp-config.php';
        if (! is_file($wpConfigPath)) {
            return;
        }

        $contents = file_get_contents($wpConfigPath);
        if ($contents === false) {
            return;
        }

        if (! str_contains($contents, 'EnvLoader')) {
            $io->write('Env config: WARNING - wp-config.php does not call Sitchco\Config\EnvLoader; the installed sitchco/wp-env-config package is not wired up.');
        }

        if (str_contains($contents, 'Situation\WPConfig')) {
            $io->write('Env config: WARNING - wp-config.php still references the legacy Situation\WPConfig bootstrap.');
        }
    }
}
