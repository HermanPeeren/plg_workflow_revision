<?php

/**
 * Assembles the installable package.
 *
 *   php build/build.php   -> build/<manifest name>-<version>.zip
 *
 * The repository already mirrors the installed layout, so this zips `src/`:
 * the package manifest, its install script and language file at the root,
 * and each plugin as a folder plugins/<group>/<element>/ with its own
 * manifest, which the package manifest lists (Joomla installs a package's
 * parts from folders as well as from zips).
 */

declare(strict_types=1);

$root = \dirname(__DIR__);

// The manifest is the one XML file at the root of src/.
$manifestFiles = glob($root . '/src/*.xml') ?: [];
$manifest      = \count($manifestFiles) === 1 ? simplexml_load_file($manifestFiles[0]) : false;

if ($manifest === false) {
    fwrite(STDERR, "Cannot read the manifest: src/ needs exactly one XML file.\n");
    exit(1);
}

$version = trim((string) $manifest->version);
$name    = trim((string) $manifest->name);

if ($version === '' || $name === '') {
    fwrite(STDERR, "The manifest needs both a version and a name.\n");
    exit(1);
}

$zipPath = $root . '/build/' . $name . '-' . $version . '.zip';

if (is_file($zipPath)) {
    unlink($zipPath);
}

$zip = new ZipArchive();

if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
    fwrite(STDERR, "Cannot create {$zipPath}.\n");
    exit(1);
}

$source = $root . '/src';
$files  = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS));
$added  = 0;

foreach ($files as $file) {
    if (!$file instanceof SplFileInfo || !$file->isFile()) {
        continue;
    }

    // Forward slashes always: a backslash in a zip entry becomes part of a
    // file name on Linux, and the plugin then fails to load.
    $entry = str_replace('\\', '/', substr($file->getPathname(), \strlen($source) + 1));

    $zip->addFile($file->getPathname(), $entry);
    $added++;
}

$zip->close();

printf("%s\n  %d files, %.1f KB\n", basename($zipPath), $added, filesize($zipPath) / 1024);
