<?php

declare(strict_types=1);

namespace Yepr\Plugin\Workflow\Revision\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yepr\Plugin\Workflow\Revision\Tests\Support\Package;

/**
 * The manifests describe the package, and the package contains what they say.
 *
 * Both directions: everything a manifest lists exists, and every folder of a plugin is
 * listed. A folder that is there but not listed works on a development site and is
 * missing from every real install.
 */
final class PackageTest extends TestCase
{
    /**
     * @return  iterable<string, array{string}>
     */
    public static function plugins(): iterable
    {
        foreach (array_keys(Package::plugins()) as $key) {
            yield $key => [$key];
        }
    }

    /**
     * @return  array{group: string, element: string, dir: string, manifestPath: string, name: string}
     */
    private static function plugin(string $key): array
    {
        return Package::plugins()[$key];
    }

    private static function manifestOf(string $key): \SimpleXMLElement
    {
        $xml = simplexml_load_file(self::plugin($key)['manifestPath']);

        self::assertInstanceOf(\SimpleXMLElement::class, $xml);

        return $xml;
    }

    public function testThePackageManifest(): void
    {
        $manifest = Package::manifest();

        self::assertSame('package', (string) $manifest['type']);
        self::assertSame('pkg_' . $manifest->packagename, Package::name());
        self::assertSame('plugins', (string) $manifest->files['folder']);
        self::assertSame(
            ['workflow/revision', 'content/revision'],
            array_keys(Package::plugins()),
            'Workflow - Revision first: Content - Revision only forwards to it'
        );

        if (isset($manifest->scriptfile)) {
            self::assertFileExists(Package::root() . '/src/' . $manifest->scriptfile);
        }
    }

    #[DataProvider('plugins')]
    public function testThePluginIsWhereThePackageSays(string $key): void
    {
        $plugin   = self::plugin($key);
        $manifest = self::manifestOf($key);

        self::assertFileExists($plugin['manifestPath']);
        self::assertSame('plugin', (string) $manifest['type']);
        self::assertSame($plugin['group'], (string) $manifest['group']);
        self::assertSame($plugin['name'], trim((string) $manifest->name));
        self::assertSame(
            Package::root() . '/src/plugins/' . $plugin['group'] . '/' . $plugin['element'],
            $plugin['dir']
        );
        // The manifest is in the plugin's folder, so its files are relative to it.
        self::assertSame('', (string) $manifest->files['folder']);

        $element = '';

        foreach ($manifest->files->folder as $folder) {
            if ((string) $folder['plugin'] !== '') {
                $element = (string) $folder['plugin'];
            }
        }

        self::assertSame($plugin['element'], $element);
    }

    #[DataProvider('plugins')]
    public function testThePluginHasThePackageVersion(string $key): void
    {
        self::assertSame((string) Package::manifest()->version, (string) self::manifestOf($key)->version);
    }

    #[DataProvider('plugins')]
    public function testEveryFolderTheManifestClaimsIsThere(string $key): void
    {
        $missing = [];

        foreach (self::manifestOf($key)->files->folder as $folder) {
            if (!is_dir(self::plugin($key)['dir'] . '/' . $folder)) {
                $missing[] = (string) $folder;
            }
        }

        self::assertSame([], $missing);
    }

    #[DataProvider('plugins')]
    public function testEveryFolderOfThePluginIsListed(string $key): void
    {
        $listed = [];

        foreach (self::manifestOf($key)->files->folder as $folder) {
            $listed[] = (string) $folder;
        }

        $dir      = self::plugin($key)['dir'];
        $unlisted = array_values(array_diff(
            array_filter(
                scandir($dir) ?: [],
                static fn (string $entry): bool => $entry[0] !== '.' && is_dir($dir . '/' . $entry)
            ),
            $listed
        ));

        self::assertSame([], $unlisted);
    }

    #[DataProvider('plugins')]
    public function testTheScriptAndSqlFilesAreThere(string $key): void
    {
        $manifest = self::manifestOf($key);
        $dir      = self::plugin($key)['dir'];

        if (isset($manifest->scriptfile)) {
            self::assertFileExists($dir . '/' . $manifest->scriptfile);
        }

        foreach ([$manifest->install->sql->file ?? [], $manifest->uninstall->sql->file ?? []] as $files) {
            foreach ($files as $file) {
                self::assertFileExists($dir . '/' . $file);
            }
        }

        foreach ($manifest->update->schemas->schemapath ?? [] as $path) {
            self::assertFileExists($dir . '/' . $path . '/' . $manifest->version . '.sql');
        }
    }

    public function testNoMediaFolderWithoutAManifestEntry(): void
    {
        self::assertDirectoryDoesNotExist(Package::root() . '/src/media');
    }

    public function testOnlyThePackageHasAnUpdateServer(): void
    {
        self::assertSame(
            'https://raw.githubusercontent.com/HermanPeeren/' . Package::REPOSITORY . '/main/updates.xml',
            (string) Package::manifest()->updateservers->server
        );

        foreach (array_keys(Package::plugins()) as $key) {
            self::assertFalse(isset(self::manifestOf($key)->updateservers), $key . ' has an update server of its own');
        }
    }

    /**
     * The package, and, for sites that installed Workflow - Revision on its own (up to
     * 1.2.0), the plugin: its update installs the package zip.
     */
    public function testTheUpdatesXmlKnowsTheManifestVersionOrAnOlderOne(): void
    {
        $file = Package::root() . '/updates.xml';

        self::assertFileExists($file);

        $updates = simplexml_load_file($file);

        self::assertNotFalse($updates);

        $version = (string) Package::manifest()->version;
        $kinds   = [];

        foreach ($updates->update as $update) {
            $kind = (string) $update->type . ':' . $update->element . ':' . $update->folder;

            self::assertContains($kind, ['package:' . Package::name() . ':', 'plugin:revision:workflow'], $kind);
            self::assertLessThanOrEqual(
                0,
                version_compare((string) $update->version, $version),
                'updates.xml announces a version newer than the manifest'
            );
            self::assertStringStartsWith(
                'https://github.com/HermanPeeren/' . Package::REPOSITORY . '/releases/download/v' . $update->version . '/',
                (string) $update->downloads->downloadurl
            );

            if ((string) $update->version === $version) {
                $kinds[] = $kind;
            }
        }

        if ($kinds !== []) {
            sort($kinds);
            self::assertSame(['package:' . Package::name() . ':', 'plugin:revision:workflow'], $kinds);
        }
    }

    public function testThePackageLanguageFileIsThere(): void
    {
        $file = Package::root() . '/src/language/en-GB/' . Package::name() . '.sys.ini';
        $ini  = (string) file_get_contents($file);

        self::assertNotFalse(parse_ini_file($file, false, INI_SCANNER_RAW));

        foreach ([strtoupper(Package::name()), strtoupper(Package::name()) . '_XML_DESCRIPTION'] as $key) {
            self::assertMatchesRegularExpression('/^' . $key . '=/m', $ini, $key . ' not in the package .sys.ini');
        }
    }

    #[DataProvider('plugins')]
    public function testTheLanguageFilesAreThere(string $key): void
    {
        $plugin = self::plugin($key);

        foreach (['.ini', '.sys.ini'] as $suffix) {
            self::assertFileExists($plugin['dir'] . '/language/en-GB/' . $plugin['name'] . $suffix);
        }
    }

    public function testTheIniFilesParseAndUseNoQq(): void
    {
        $files = glob(Package::root() . '/src/{language,plugins/*/*/language}/en-GB/*.ini', GLOB_BRACE) ?: [];

        self::assertNotSame([], $files);

        foreach ($files as $file) {
            self::assertNotFalse(parse_ini_file($file, false, INI_SCANNER_RAW), basename($file));
            self::assertStringNotContainsString('_QQ_', (string) file_get_contents($file), basename($file));
        }
    }

    /**
     * Every PLG_... key in the code and the forms is in the .ini, and the ones of the
     * manifest are also in the .sys.ini (the extension manager reads only that one).
     */
    #[DataProvider('plugins')]
    public function testEveryLanguageKeyIsTranslated(string $key): void
    {
        $plugin = self::plugin($key);
        $prefix = strtoupper($plugin['name']);
        $dir    = $plugin['dir'];
        $ini    = (string) file_get_contents($dir . '/language/en-GB/' . $plugin['name'] . '.ini');
        $sys    = (string) file_get_contents($dir . '/language/en-GB/' . $plugin['name'] . '.sys.ini');
        $code   = '';

        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));

        foreach ($files as $file) {
            if ($file instanceof \SplFileInfo && \in_array($file->getExtension(), ['php', 'xml'], true)) {
                $code .= (string) file_get_contents($file->getPathname());
            }
        }

        preg_match_all('/' . $prefix . '_[A-Z0-9_]+/', $code, $keys);

        $missing = [];

        foreach (array_unique($keys[0]) as $languageKey) {
            if (!preg_match('/^' . $languageKey . '=/m', $ini) && !preg_match('/^' . $languageKey . '_1=/m', $ini)) {
                $missing[] = $languageKey;
            }
        }

        self::assertSame([], $missing, 'Not in the .ini');

        foreach ([$prefix, $prefix . '_XML_DESCRIPTION'] as $languageKey) {
            self::assertMatchesRegularExpression('/^' . $languageKey . '=/m', $sys, $languageKey . ' not in the .sys.ini');
        }
    }
}
