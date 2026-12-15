<?php

declare(strict_types=1);

namespace MoonShine\Symfony\Command;

use Composer\InstalledVersions;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Filesystem\Filesystem;

#[AsCommand('moonshine:install', 'Publish MoonShine config, routes and assets, create the App\\MoonShine skeleton')]
final class InstallCommand extends Command
{
    public function __construct(
        private string $projectDir,
        private string $prefix = 'admin',
        ?string $name = null,
    ) {
        parent::__construct($name);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $fs = new Filesystem();

        $config = $this->projectDir . '/config/packages/moonshine.yaml';

        if (! $fs->exists($config)) {
            $fs->copy(__DIR__ . '/../../recipe/packages/moonshine.yaml', $config);
            $io->writeln('Created config/packages/moonshine.yaml');
        }

        $routes = $this->projectDir . '/config/routes/moonshine.yaml';

        if (! $fs->exists($routes)) {
            $fs->copy(__DIR__ . '/../../recipe/routes/moonshine.yaml', $routes);
            $io->writeln('Created config/routes/moonshine.yaml');
        }

        $assets = $this->projectDir . '/public/vendor/moonshine';
        $dist = InstalledVersions::getInstallPath('moonshine/ui') . '/dist';

        if (! $fs->exists($assets)) {
            // Relative link survives a different project root (container vs host).
            $fs->symlink(rtrim($fs->makePathRelative($dist, \dirname($assets)), '/'), $assets);
            $io->writeln('Linked public/vendor/moonshine');
        }

        foreach (['Resources', 'Pages', 'Layouts'] as $dir) {
            $fs->mkdir($this->projectDir . '/src/MoonShine/' . $dir);
        }

        $dashboard = $this->projectDir . '/src/MoonShine/Pages/Dashboard.php';

        if (! $fs->exists($dashboard)) {
            $fs->dumpFile($dashboard, self::DASHBOARD);
            $io->writeln('Created src/MoonShine/Pages/Dashboard.php');
        }

        $io->success('MoonShine installed: open /' . $this->prefix);

        return Command::SUCCESS;
    }

    private const DASHBOARD = <<<'PHP'
        <?php

        declare(strict_types=1);

        namespace App\MoonShine\Pages;

        use MoonShine\Crud\Pages\Page;
        use MoonShine\UI\Components\Heading;

        final class Dashboard extends Page
        {
            protected function components(): iterable
            {
                return [Heading::make('Dashboard')];
            }
        }

        PHP;
}
