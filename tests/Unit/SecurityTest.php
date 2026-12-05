<?php

declare(strict_types=1);

namespace Yepr\Plugin\Workflow\Revision\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yepr\Plugin\Workflow\Revision\Tests\Support\Package;

/**
 * The automated part of the security review (docs/security-review.md).
 *
 * These are rules the code keeps, checked on every run, so a later change cannot quietly
 * undo them. The review itself is still done by hand before a release.
 */
final class SecurityTest extends TestCase
{
    private const SRC = __DIR__ . '/../../src';

    /**
     * @return  iterable<string, array{string}>
     */
    public static function phpFiles(): iterable
    {
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::SRC, \FilesystemIterator::SKIP_DOTS));

        foreach ($files as $file) {
            if ($file instanceof \SplFileInfo && $file->getExtension() === 'php') {
                $path = str_replace('\\', '/', (string) $file->getRealPath());

                yield substr($path, (int) strpos($path, '/src/') + 1) => [$path];
            }
        }
    }

    /**
     * No file can be called directly from the web.
     */
    #[DataProvider('phpFiles')]
    public function testEveryFileIsOnlyRunInsideJoomla(string $file): void
    {
        self::assertMatchesRegularExpression("/\\\\?defined\\('_JEXEC'\\) or die/", (string) file_get_contents($file));
    }

    /**
     * No code execution, no unserialize of data, no raw superglobals (input comes from
     * Joomla: forms, events and the transition options).
     */
    #[DataProvider('phpFiles')]
    public function testNoDangerousCalls(string $file): void
    {
        $code = (string) file_get_contents($file);

        $functions = ['eval', 'exec', 'shell_exec', 'system', 'passthru', 'proc_open', 'popen', 'unserialize', 'assert'];

        foreach ($functions as $function) {
            self::assertDoesNotMatchRegularExpression('/(?<![\w>:$])' . $function . '\s*\(/', $code, $function . '() in ' . basename($file));
        }

        self::assertDoesNotMatchRegularExpression('/\$_(GET|POST|REQUEST|COOKIE|SERVER|FILES)\b/', $code, 'superglobal in ' . basename($file));
        $withoutTextAndComments = preg_replace('/(["\']).*?(?<!\\\\)\1|\/\/.*|\/\*.*?\*\/|#.*/s', '', $code) ?? '';

        self::assertStringNotContainsString('`', $withoutTextAndComments, 'shell backticks in ' . basename($file));
    }

    /**
     * Values go into queries as bound parameters; quote() only ever gets a literal.
     */
    #[DataProvider('phpFiles')]
    public function testQueriesBindTheirValues(string $file): void
    {
        $code = (string) file_get_contents($file);

        self::assertDoesNotMatchRegularExpression('/->quote\(\s*\$/', $code, 'quote() of a variable in ' . basename($file));
        self::assertDoesNotMatchRegularExpression('/->escape\(/', $code, 'escape() instead of bind() in ' . basename($file));
        // Only quoted names may be concatenated: $db->quoteName(...) or $this->db->quoteName(...).
        self::assertDoesNotMatchRegularExpression(
            '/->(where|set|having)\([^\n]*?\'\s*\.\s*\$(?!(this->)?db->quoteName\()/',
            $code,
            'value concatenated into a query in ' . basename($file)
        );
    }

    /**
     * Every field of the plugin's settings is filtered: a value posted outside the
     * form's choices must not reach the plugin as it was sent.
     */
    public function testEverySettingsFieldIsFiltered(): void
    {
        foreach (Package::plugins() as $key => $plugin) {
            foreach (Package::pluginManifest($plugin['group'])->xpath('//config//field') ?: [] as $field) {
                if (\in_array((string) $field['type'], ['note', 'spacer', 'subform'], true)) {
                    continue;
                }

                self::assertNotSame('', (string) $field['filter'], $field['name'] . ' in ' . $key . ' has no filter');
                self::assertNotSame('raw', (string) $field['filter'], $field['name'] . ' in ' . $key . ' is not filtered');
            }
        }
    }

    /**
     * Every field of the transition actions is filtered: they are stored in the
     * transition's options and read back by the plugin.
     */
    public function testEveryActionFieldIsFiltered(): void
    {
        foreach (glob(Package::pluginDir() . '/forms/*.xml') ?: [] as $file) {
            $form = simplexml_load_file($file);

            self::assertInstanceOf(\SimpleXMLElement::class, $form);

            foreach ($form->xpath('//field') ?: [] as $field) {
                if (\in_array((string) $field['type'], ['note', 'spacer'], true)) {
                    continue;
                }

                self::assertNotSame('', (string) $field['filter'], $field['name'] . ' in ' . basename($file) . ' has no filter');
                self::assertNotSame('raw', (string) $field['filter'], $field['name'] . ' in ' . basename($file) . ' is not filtered');
            }
        }
    }

    /**
     * Messages are built from language strings and IDs: nothing a user typed is put
     * into a message unescaped.
     */
    #[DataProvider('phpFiles')]
    public function testMessagesAreLanguageStrings(string $file): void
    {
        $code = (string) file_get_contents($file);

        self::assertDoesNotMatchRegularExpression(
            '/enqueueMessage\(\s*\$(?!this->|message|text)/',
            $code,
            'enqueueMessage() of a variable in ' . basename($file)
        );
    }
}
