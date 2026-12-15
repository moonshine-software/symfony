<?php

declare(strict_types=1);

namespace MoonShine\Symfony\Tests\Functional;

use MoonShine\Symfony\Command\InstallCommand;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;

final class InstallCommandTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/moonshine-install-' . bin2hex(random_bytes(4));
        (new Filesystem())->mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->dir);
    }

    public function testInstallPublishesFilesAndPrintsConfiguredPrefix(): void
    {
        $tester = new CommandTester(new InstallCommand($this->dir, 'backoffice'));
        $tester->execute([]);

        self::assertSame(0, $tester->getStatusCode());
        self::assertStringContainsString('/backoffice', $tester->getDisplay());
        self::assertFileExists($this->dir . '/config/packages/moonshine.yaml');
        self::assertFileExists($this->dir . '/config/routes/moonshine.yaml');
        self::assertFileExists($this->dir . '/src/MoonShine/Pages/Dashboard.php');
    }

    public function testEmptyPrefixPrintsTheSiteRoot(): void
    {
        $tester = new CommandTester(new InstallCommand($this->dir, ''));
        $tester->execute([]);

        self::assertMatchesRegularExpression('~open /\s~', $tester->getDisplay());
    }

    public function testExistingConfigIsKept(): void
    {
        (new Filesystem())->dumpFile($this->dir . '/config/packages/moonshine.yaml', "moonshine:\n    prefix: kept\n");

        (new CommandTester(new InstallCommand($this->dir)))->execute([]);

        self::assertStringContainsString('prefix: kept', (string) file_get_contents($this->dir . '/config/packages/moonshine.yaml'));
    }
}
