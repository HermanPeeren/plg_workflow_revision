<?php

declare(strict_types=1);

namespace Yepr\Plugin\Workflow\Revision\Tests\Support;

/**
 * Where the package's parts are, read from the manifest, so the package tests are the
 * same in every repository with this layout.
 */
final class Package
{
    public static function root(): string
    {
        return \dirname(__DIR__, 2);
    }

    public static function manifestPath(): string
    {
        $files = glob(self::root() . '/src/*.xml') ?: [];

        if (\count($files) !== 1) {
            throw new \RuntimeException('src/ needs exactly one XML file, the manifest.');
        }

        return $files[0];
    }

    public static function manifest(): \SimpleXMLElement
    {
        $xml = simplexml_load_file(self::manifestPath());

        if ($xml === false) {
            throw new \RuntimeException('The manifest is not valid XML.');
        }

        return $xml;
    }

    /**
     * plg_<group>_<element>
     */
    public static function name(): string
    {
        return trim((string) self::manifest()->name);
    }

    /**
     * src/plugins/<group>/<element>
     */
    public static function pluginDir(): string
    {
        return self::root() . '/src/' . (string) self::manifest()->files['folder'];
    }

    public static function element(): string
    {
        foreach (self::manifest()->files->folder as $folder) {
            if ((string) $folder['plugin'] !== '') {
                return (string) $folder['plugin'];
            }
        }

        throw new \RuntimeException('No <folder plugin="..."> in the manifest.');
    }

    public static function languagePrefix(): string
    {
        return strtoupper(self::name());
    }
}
