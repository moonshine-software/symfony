<?php

declare(strict_types=1);

namespace MoonShine\Symfony\Tests\Unit;

use MoonShine\Symfony\Translation\LangPaths;
use MoonShine\Symfony\Translation\LaravelLangLoader;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

final class LangPathsTest extends TestCase
{
    private string $tmp;

    protected function setUp(): void
    {
        $this->tmp = sys_get_temp_dir() . '/moonshine-symfony-tests-unit/' . uniqid('', true);
        mkdir($this->tmp . '/a/ru', 0o777, true);
        mkdir($this->tmp . '/b/ru', 0o777, true);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->tmp);
    }

    public function testDetectReturnsNullForAnUninstalledPackage(): void
    {
        self::assertNull(LangPaths::detect('moonshine/not-installed-package'));
    }

    public function testDetectReturnsTheLangDirectoryOfAnInstalledPackage(): void
    {
        $path = LangPaths::detect('phpunit/phpunit');

        self::assertIsString($path);
        self::assertStringEndsWith('/lang', $path);
    }

    public function testMoonshineRuIsDetectedOnlyWhenInstalled(): void
    {
        $path = LangPaths::detect();

        // the package is optional: null when absent, its lang directory when present
        self::assertTrue($path === null || str_ends_with($path, '/lang'));
    }

    public function testResolveDropsMissingDirectoriesAndResolvesRelativePaths(): void
    {
        $resolved = LangPaths::resolve(['a', $this->tmp . '/b', 'missing', $this->tmp . '/missing-too'], $this->tmp);

        self::assertSame([realpath($this->tmp . '/a'), realpath($this->tmp . '/b')], $resolved);
    }

    public function testDetectedPackageComesFirstSoConfiguredPathsOverrideIt(): void
    {
        $resolved = LangPaths::resolve([$this->tmp . '/a'], $this->tmp, $this->tmp . '/b');

        self::assertSame([realpath($this->tmp . '/b'), realpath($this->tmp . '/a')], $resolved);
        self::assertSame([realpath($this->tmp . '/a')], LangPaths::resolve([$this->tmp . '/a'], $this->tmp, $this->tmp . '/not-there'));
        self::assertSame([realpath($this->tmp . '/a')], LangPaths::resolve([$this->tmp . '/a', 'a'], $this->tmp));
    }

    public function testLoaderFlattensGroupsAndSkipsUnusableEntries(): void
    {
        file_put_contents($this->tmp . '/a/ru/ui.php', "<?php return ['login' => ['title' => 'Вход'], 'save' => 'Сохранить', 'n' => 5, 'empty' => [], 'skip' => null];");
        file_put_contents($this->tmp . '/a/ru/broken.php', "<?php return 'not an array';");
        file_put_contents($this->tmp . '/a/ru/notes.txt', 'not a language file');
        mkdir($this->tmp . '/a/ru/nested.php');

        $catalogue = (new LaravelLangLoader())->load($this->tmp . '/a/moonshine.ru.laravel_lang', 'ru', 'moonshine');

        self::assertSame(
            ['ui.login.title' => 'Вход', 'ui.save' => 'Сохранить', 'ui.n' => '5'],
            $catalogue->all('moonshine'),
        );
        self::assertSame('ru', $catalogue->getLocale());
    }

    public function testLoaderReturnsAnEmptyCatalogueForAnAbsentLocaleDirectory(): void
    {
        $catalogue = (new LaravelLangLoader())->load($this->tmp . '/a/moonshine.de.laravel_lang', 'de', 'moonshine');

        self::assertSame([], $catalogue->all());
    }
}
