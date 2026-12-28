<?php

declare(strict_types=1);

/**
 * middag-io/moodle — MIDDAG Moodle adapter.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Moodle\Tests\Runtime\Loader;

use ArrayObject;
use core\check\result;
use FilesystemIterator;
use Middag\Moodle\Runtime\Loader\MoodleDatarootCode;
use Middag\Moodle\Runtime\Loader\MoodleHookfileLoader;
use Middag\Moodle\Runtime\MoodleDatarootCodeCheck;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use stdClass;

/**
 * @internal
 */
#[CoversClass(MoodleHookfileLoader::class)]
#[CoversClass(MoodleDatarootCodeCheck::class)]
#[CoversClass(MoodleDatarootCode::class)]
final class MoodleHookfileLoaderTest extends TestCase
{
    private string $tmpRoot;

    private string $dataroot;

    private string $dirroot;

    private string $themeName = 'middag';

    protected function setUp(): void
    {
        $this->tmpRoot = sys_get_temp_dir() . '/middag-hookfile-' . uniqid('', true);
        $this->dataroot = $this->tmpRoot . '/dataroot';
        $this->dirroot = $this->tmpRoot . '/dirroot';
        mkdir($this->dataroot, 0o777, true);
        mkdir($this->dirroot . '/local', 0o777, true);
        mkdir($this->dirroot . '/theme/' . $this->themeName, 0o777, true);

        $GLOBALS['CFG'] = new stdClass();
        $GLOBALS['CFG']->dataroot = $this->dataroot;
        $GLOBALS['CFG']->dirroot = $this->dirroot;
        $GLOBALS['CFG']->theme = $this->themeName;
        $GLOBALS['__middag_test_plugin_functions'] = [];
        $GLOBALS['__middag_test_config'] = ['dataroot_hookfiles' => '1'];
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['__middag_test_config'], $GLOBALS['CFG'], $GLOBALS['__middag_test_plugin_functions'], $GLOBALS['__middag_test_plugin_function_requests'], $GLOBALS['ran']);

        $this->deleteDir($this->tmpRoot);
    }

    public function testDiscoverReturnsEmptyWhenNoFilesExist(): void
    {
        $loader = new MoodleHookfileLoader('local_example');
        self::assertSame([], $loader->discover());
    }

    public function testDiscoverFindsAllFourSourceKindsInOrder(): void
    {
        $dataroot_hook = $this->writeHook($this->dataroot . '/middaglib_hooks.php');
        $local_hook = $this->writeHook($this->dirroot . '/local/middaglib_hooks.php');
        $theme_hook = $this->writeHook($this->dirroot . '/theme/' . $this->themeName . '/middaglib_hooks.php');

        $plugin_hook = $this->writeHook($this->tmpRoot . '/plugin/middaglib_hooks.php');
        $GLOBALS['__middag_test_plugin_functions']['extend_local_example_hookfiles'] = [
            'local' => [
                'partner_plugin' => static fn (): array => [$plugin_hook],
            ],
        ];

        $loader = new MoodleHookfileLoader('local_example');
        $discovered = $loader->discover();

        self::assertSame(
            [$dataroot_hook, $local_hook, $theme_hook, $plugin_hook],
            $discovered,
            'Sources must be returned in dataroot → local → theme → plugin order.',
        );
    }

    public function testDiscoverLooksUpAHookfileNameGivenByTheHost(): void
    {
        $dataroot_hook = $this->writeHook($this->dataroot . '/acme_hooks.php');
        $local_hook = $this->writeHook($this->dirroot . '/local/acme_hooks.php');
        $theme_hook = $this->writeHook($this->dirroot . '/theme/' . $this->themeName . '/acme_hooks.php');
        $this->writeHook($this->dataroot . '/middaglib_hooks.php');

        $loader = new MoodleHookfileLoader('local_example', hookfileName: 'acme_hooks.php');

        self::assertSame([$dataroot_hook, $local_hook, $theme_hook], $loader->discover());
    }

    public function testDiscoverSkipsMissingOrInvalidPluginPaths(): void
    {
        $real_hook = $this->writeHook($this->tmpRoot . '/plugin/middaglib_hooks.php');

        $GLOBALS['__middag_test_plugin_functions']['extend_local_example_hookfiles'] = [
            'mod' => [
                'broken' => static fn (): array => [
                    '/nonexistent/path.php',
                    $real_hook,
                    123,
                ],
            ],
        ];

        $loader = new MoodleHookfileLoader('local_example');
        self::assertSame([$real_hook], $loader->discover());
    }

    public function testDiscoverSwallowsThrowingPluginCallbacks(): void
    {
        $GLOBALS['__middag_test_plugin_functions']['extend_local_example_hookfiles'] = [
            'mod' => [
                'broken' => static function (): array {
                    throw new RuntimeException('plugin contributor exploded');
                },
            ],
        ];

        $loader = new MoodleHookfileLoader('local_example');
        self::assertSame([], $loader->discover(), 'Failing plugin callbacks must not abort discovery.');
    }

    public function testDiscoverDeduplicatesRepeatedPaths(): void
    {
        $shared_hook = $this->writeHook($this->dataroot . '/middaglib_hooks.php');

        $GLOBALS['__middag_test_plugin_functions']['extend_local_example_hookfiles'] = [
            'local' => [
                'echo' => static fn (): array => [$shared_hook, $shared_hook],
            ],
        ];

        $loader = new MoodleHookfileLoader('local_example');
        self::assertSame([$shared_hook], $loader->discover());
    }

    public function testDiscoverLooksUpTheExtendFunctionByPrefixAndFile(): void
    {
        (new MoodleHookfileLoader('local_example'))->discover();

        self::assertContains(['extend_local_example_hookfiles', 'lib.php'], $GLOBALS['__middag_test_plugin_function_requests']);
        // Moodle prepends the plugin name, so a plugin implements
        // local_other_extend_local_example_hookfiles().
    }

    public function testCustomHookPrefixChangesCallbackFunctionName(): void
    {
        $contributed = $this->writeHook($this->tmpRoot . '/plugin/middaglib_hooks.php');

        $GLOBALS['__middag_test_plugin_functions']['extend_custom_brand_hookfiles'] = [
            'local' => [
                'custom' => static fn (): array => [$contributed],
            ],
        ];

        $loader = new MoodleHookfileLoader(hookPrefix: 'custom_brand');
        self::assertSame([$contributed], $loader->discover());
    }

    public function testDiscoverOmitsThemeSourceWhenThemeUnset(): void
    {
        $local_hook = $this->writeHook($this->dirroot . '/local/middaglib_hooks.php');
        $this->writeHook($this->dirroot . '/theme/' . $this->themeName . '/middaglib_hooks.php');
        unset($GLOBALS['CFG']->theme);

        $loader = new MoodleHookfileLoader('local_example');
        self::assertSame([$local_hook], $loader->discover());
    }

    public function testAFileInTheDataFolderDoesNotLoadUnlessTurnedOn(): void
    {
        $GLOBALS['__middag_test_config'] = [];
        $this->writeHook($this->dataroot . '/middaglib_hooks.php');

        self::assertSame([], (new MoodleHookfileLoader('local_example'))->discover());
    }

    public function testTheApprovedHashDecidesAndWhatWasCheckedRuns(): void
    {
        $path = $this->dataroot . '/middaglib_hooks.php';
        file_put_contents($path, "<?php\n/** doc */\ndeclare(strict_types=1);\n\$seen[] = [\$word, __DIR__, __FILE__];\n");
        $GLOBALS['__middag_test_config']['dataroot_hash_middaglib_hooks'] = ' ' . strtoupper((string) hash_file('sha256', $path)) . ' ';

        $seen = new ArrayObject();
        $loader = new MoodleHookfileLoader('local_example');
        self::assertSame([$path], $loader->discover());
        self::assertTrue($loader->run($path, ['word' => 'a', 'seen' => $seen]));
        self::assertSame(['a', $this->dataroot, $path], $seen[0]);

        // One letter changed: it neither runs nor is discovered.
        file_put_contents($path, '// x', FILE_APPEND);

        self::assertFalse($loader->run($path, ['word' => 'b', 'seen' => $seen]));
        self::assertFalse($loader->load($path));
        self::assertCount(1, $seen);
        self::assertSame([], (new MoodleHookfileLoader('local_example'))->discover());
    }

    /**
     * @param string $path `{data}` is the data folder and `{code}` a folder of code
     */
    #[TestWith(['{data}/middaglib_hooks.php'])]
    #[TestWith(['{data}//middaglib_hooks.php'])]
    #[TestWith(['{data}/./middaglib_hooks.php'])]
    #[TestWith(['{data}/../dataroot/middaglib_hooks.php'])]
    #[TestWith(['{data}/routes.php'])]
    #[TestWith(['{data}/deep/routes.php'])]
    #[TestWith(['{code}/link_to_data.php'])]
    #[TestWith(['{code}/data_folder/routes.php'])]
    #[TestWith(['{data}/link_to_code.php'])]
    #[TestWith(['{data}/code_folder/plain.php'])]
    #[TestWith(['file://{data}/routes.php'])]
    public function testNoSpellingOfThePathAvoidsTheSwitch(string $path): void
    {
        [$data, $code] = $this->dataAndCode();
        $path = strtr($path, ['{data}' => $data, '{code}' => $code]);
        $GLOBALS['ran'] = 0;
        $loader = new MoodleHookfileLoader('local_x');

        self::assertFalse($loader->run($path));
        self::assertFalse($loader->load($path));
        self::assertSame(0, $GLOBALS['ran']);
    }

    public function testCodeOutsideTheDataFolderRuns(): void
    {
        [, $code] = $this->dataAndCode();
        $GLOBALS['ran'] = 0;

        self::assertTrue((new MoodleHookfileLoader('local_x'))->run($code . '/plain.php'));
        self::assertSame(1, $GLOBALS['ran']);
    }

    public function testAFileOfTheDataFolderThatAPluginContributesNeedsTheSwitch(): void
    {
        [$data, $code] = $this->dataAndCode();
        $GLOBALS['__middag_test_plugin_functions']['extend_local_x_hookfiles'] = [
            'local' => ['other' => static fn (): array => [$data . '/deep/routes.php', $code . '/plain.php']],
        ];

        self::assertSame([$code . '/plain.php'], (new MoodleHookfileLoader('local_x'))->discover());
    }

    public function testTheCheckWarnsAboutAFileThatRunsWithNoHashOrDoesNotRun(): void
    {
        $check = new MoodleDatarootCodeCheck('local_example');
        self::assertSame(result::OK, $check->get_result()->get_status());

        $this->writeHook($this->dataroot . '/middaglib_hooks.php');
        self::assertSame(result::WARNING, $check->get_result()->get_status());

        $GLOBALS['__middag_test_config'] = [];
        self::assertSame(result::WARNING, $check->get_result()->get_status());

        $GLOBALS['__middag_test_config'] = [
            'dataroot_hookfiles' => '1',
            'dataroot_hash_middaglib_hooks' => hash_file('sha256', $this->dataroot . '/middaglib_hooks.php'),
        ];
        self::assertSame(result::OK, $check->get_result()->get_status());
    }

    /**
     * Files that count their runs, in the data folder and in a folder of code,
     * with links between the two; the switch is off.
     *
     * @return array{string, string}
     */
    private function dataAndCode(): array
    {
        $GLOBALS['__middag_test_config'] = [];
        $code = $this->dirroot . '/local';
        mkdir($this->dataroot . '/deep');

        foreach ([$this->dataroot . '/middaglib_hooks.php', $this->dataroot . '/routes.php', $this->dataroot . '/deep/routes.php', $code . '/plain.php'] as $file) {
            file_put_contents($file, '<?php ++$GLOBALS["ran"];');
        }

        symlink($this->dataroot . '/routes.php', $code . '/link_to_data.php');
        symlink($this->dataroot . '/deep', $code . '/data_folder');
        symlink($code . '/plain.php', $this->dataroot . '/link_to_code.php');
        symlink($code, $this->dataroot . '/code_folder');

        return [$this->dataroot, $code];
    }

    private function writeHook(string $path): string
    {
        $dir = dirname($path);
        if (!is_dir($dir)) {
            mkdir($dir, 0o777, true);
        }
        file_put_contents($path, "<?php\n// test hookfile\n");

        return $path;
    }

    private function deleteDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $iter = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($iter as $entry) {
            if ($entry->isDir() && !$entry->isLink()) {
                rmdir($entry->getPathname());
            } else {
                unlink($entry->getPathname());
            }
        }
        rmdir($dir);
    }
}
