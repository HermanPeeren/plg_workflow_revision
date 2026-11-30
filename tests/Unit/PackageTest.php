<?php

declare(strict_types=1);

namespace Yepr\Plugin\Workflow\Revision\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Yepr\Plugin\Workflow\Revision\Tests\Support\Package;

/**
 * The manifest describes the package, and the package contains what it says.
 *
 * Both directions: everything the manifest lists exists, and every folder of the plugin
 * is listed. A folder that is there but not listed works on a development site and is
 * missing from every real install.
 */
final class PackageTest extends TestCase
{
    public function testTheFilesFolderIsWhereThePluginIs(): void
    {
        $manifest = Package::manifest();

        self::assertSame(
            'plugins/' . $manifest['group'] . '/' . Package::element(),
            (string) $manifest->files['folder']
        );
        self::assertSame('plg_' . $manifest['group'] . '_' . Package::element(), Package::name());
    }

    public function testEveryFolderTheManifestClaimsIsThere(): void
    {
        $missing = [];

        foreach (Package::manifest()->files->folder as $folder) {
            if (!is_dir(Package::pluginDir() . '/' . $folder)) {
                $missing[] = (string) $folder;
            }
        }

        self::assertSame([], $missing);
    }

    public function testEveryFolderOfThePluginIsListed(): void
    {
        $listed = [];

        foreach (Package::manifest()->files->folder as $folder) {
            $listed[] = (string) $folder;
        }

        $dir      = Package::pluginDir();
        $unlisted = array_values(array_diff(
            array_filter(
                scandir($dir) ?: [],
                static fn (string $entry): bool => $entry[0] !== '.' && is_dir($dir . '/' . $entry)
            ),
            $listed
        ));

        self::assertSame([], $unlisted);
    }

    public function testTheMediaFolderIsComplete(): void
    {
        $manifest = Package::manifest();

        if (!isset($manifest->media)) {
            self::assertDirectoryDoesNotExist(Package::root() . '/src/media');

            return;
        }

        $media = Package::root() . '/src/' . $manifest->media['folder'];

        self::assertSame('media/' . $manifest->media['destination'], (string) $manifest->media['folder']);

        foreach ($manifest->media->folder as $folder) {
            self::assertDirectoryExists($media . '/' . $folder);
        }
    }

    public function testTheScriptAndSqlFilesAreThere(): void
    {
        $manifest = Package::manifest();

        if (isset($manifest->scriptfile)) {
            self::assertFileExists(Package::root() . '/src/' . $manifest->scriptfile);
        }

        foreach ([$manifest->install->sql->file ?? [], $manifest->uninstall->sql->file ?? []] as $files) {
            foreach ($files as $file) {
                self::assertFileExists(Package::pluginDir() . '/' . $file);
            }
        }

        foreach ($manifest->update->schemas->schemapath ?? [] as $path) {
            self::assertFileExists(Package::pluginDir() . '/' . $path . '/' . $manifest->version . '.sql');
        }
    }

    public function testTheUpdateServerIsThisRepository(): void
    {
        $server = (string) Package::manifest()->updateservers->server;

        self::assertSame(
            'https://raw.githubusercontent.com/HermanPeeren/' . Package::name() . '/main/updates.xml',
            $server
        );
    }

    public function testTheUpdatesXmlKnowsTheManifestVersionOrAnOlderOne(): void
    {
        $file = Package::root() . '/updates.xml';

        self::assertFileExists($file);

        $updates = simplexml_load_file($file);

        self::assertNotFalse($updates);

        foreach ($updates->update as $update) {
            self::assertSame(Package::element(), (string) $update->element);
            self::assertSame('plugin', (string) $update->type);
            self::assertSame((string) Package::manifest()['group'], (string) $update->folder);
            self::assertLessThanOrEqual(
                0,
                version_compare((string) $update->version, (string) Package::manifest()->version),
                'updates.xml announces a version newer than the manifest'
            );
            self::assertStringStartsWith(
                'https://github.com/HermanPeeren/' . Package::name() . '/releases/download/v' . $update->version . '/',
                (string) $update->downloads->downloadurl
            );
        }
    }

    public function testTheLanguageFilesAreThere(): void
    {
        foreach (['.ini', '.sys.ini'] as $suffix) {
            self::assertFileExists(Package::pluginDir() . '/language/en-GB/' . Package::name() . $suffix);
        }
    }

    public function testTheIniFilesParseAndUseNoQq(): void
    {
        foreach (glob(Package::pluginDir() . '/language/en-GB/*.ini') ?: [] as $file) {
            self::assertNotFalse(parse_ini_file($file, false, INI_SCANNER_RAW), basename($file));
            self::assertStringNotContainsString('_QQ_', (string) file_get_contents($file), basename($file));
        }
    }

    /**
     * Every PLG_... key in the code and the forms is in the .ini, and the ones of the
     * manifest are also in the .sys.ini (the extension manager reads only that one).
     */
    public function testEveryLanguageKeyIsTranslated(): void
    {
        $prefix = Package::languagePrefix();
        $dir    = Package::pluginDir();
        $ini    = (string) file_get_contents($dir . '/language/en-GB/' . Package::name() . '.ini');
        $sys    = (string) file_get_contents($dir . '/language/en-GB/' . Package::name() . '.sys.ini');
        $code   = (string) file_get_contents(Package::manifestPath());

        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));

        foreach ($files as $file) {
            if ($file instanceof \SplFileInfo && \in_array($file->getExtension(), ['php', 'xml'], true)) {
                $code .= (string) file_get_contents($file->getPathname());
            }
        }

        preg_match_all('/' . $prefix . '_[A-Z0-9_]+/', $code, $keys);

        $missing = [];

        foreach (array_unique($keys[0]) as $key) {
            if (!preg_match('/^' . $key . '=/m', $ini) && !preg_match('/^' . $key . '_1=/m', $ini)) {
                $missing[] = $key;
            }
        }

        self::assertSame([], $missing, 'Not in the .ini');

        foreach ([$prefix, $prefix . '_XML_DESCRIPTION'] as $key) {
            self::assertMatchesRegularExpression('/^' . $key . '=/m', $sys, $key . ' not in the .sys.ini');
        }
    }
}
