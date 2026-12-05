<?php

declare(strict_types=1);

namespace Yepr\Plugin\Workflow\Revision\Tests\Support;

/**
 * Where the package's parts are, read from the manifests.
 *
 * src/ holds the package manifest (the one XML file at its root) and the plugins it lists,
 * each in its own folder plugins/<group>/<element>/ with its own manifest, as on a site.
 */
final class Package
{
    /**
     * The GitHub repository, which is also the name of the update server's repository.
     */
    public const REPOSITORY = 'plg_workflow_revision';

    public static function root(): string
    {
        return \dirname(__DIR__, 2);
    }

    public static function manifestPath(): string
    {
        $files = glob(self::root() . '/src/*.xml') ?: [];

        if (\count($files) !== 1) {
            throw new \RuntimeException('src/ needs exactly one XML file, the package manifest.');
        }

        return $files[0];
    }

    /**
     * The package manifest.
     */
    public static function manifest(): \SimpleXMLElement
    {
        return self::load(self::manifestPath());
    }

    /**
     * pkg_<packagename>
     */
    public static function name(): string
    {
        return trim((string) self::manifest()->name);
    }

    /**
     * The plugins of the package, as its manifest lists them.
     *
     * @return  array<string, array{group: string, element: string, dir: string, manifestPath: string, name: string}>
     *          "<group>/<element>" => the plugin
     */
    public static function plugins(): array
    {
        $manifest = self::manifest();
        $base     = self::root() . '/src/' . (string) $manifest->files['folder'];
        $plugins  = [];

        foreach ($manifest->files->file as $file) {
            $group   = (string) $file['group'];
            $element = (string) $file['id'];
            $dir     = $base . '/' . (string) $file;

            $plugins[$group . '/' . $element] = [
                'group'        => $group,
                'element'      => $element,
                'dir'          => $dir,
                'manifestPath' => $dir . '/' . $element . '.xml',
                'name'         => 'plg_' . $group . '_' . $element,
            ];
        }

        return $plugins;
    }

    /**
     * The manifest of one plugin, by its group (the package has one plugin per group).
     */
    public static function pluginManifest(string $group = 'workflow'): \SimpleXMLElement
    {
        return self::load(self::plugin($group)['manifestPath']);
    }

    /**
     * src/plugins/<group>/revision
     */
    public static function pluginDir(string $group = 'workflow'): string
    {
        return self::plugin($group)['dir'];
    }

    /**
     * @return  array{group: string, element: string, dir: string, manifestPath: string, name: string}
     */
    private static function plugin(string $group): array
    {
        foreach (self::plugins() as $plugin) {
            if ($plugin['group'] === $group) {
                return $plugin;
            }
        }

        throw new \RuntimeException('The package has no plugin of the group ' . $group . '.');
    }

    private static function load(string $path): \SimpleXMLElement
    {
        $xml = is_file($path) ? simplexml_load_file($path) : false;

        if ($xml === false) {
            throw new \RuntimeException($path . ' is not valid XML.');
        }

        return $xml;
    }
}
