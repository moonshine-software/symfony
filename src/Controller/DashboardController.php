<?php

declare(strict_types=1);

namespace MoonShine\Symfony\Controller;

use App\MoonShine\Pages\Dashboard;
use MoonShine\Contracts\Core\DependencyInjection\ConfiguratorContract;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

#[AsController]
final class DashboardController extends MoonShineController
{
    #[Route('/', name: 'moonshine.index')]
    public function index(ConfiguratorContract $config): Response
    {
        return new Response(
            (string) $config->getPage('dashboard', Dashboard::class)->render(),
        );
    }
}