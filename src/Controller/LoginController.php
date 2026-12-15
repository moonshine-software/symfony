<?php

declare(strict_types=1);

namespace MoonShine\Symfony\Controller;

use LogicException;
use MoonShine\Contracts\Core\DependencyInjection\ConfiguratorContract;
use MoonShine\Symfony\Pages\LoginPage;
use MoonShine\Symfony\Security\Auth;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

#[AsController]
final class LoginController extends MoonShineController
{
    #[Route('/login', name: 'moonshine.login', methods: ['GET'])]
    public function index(ConfiguratorContract $config, Auth $auth): Response
    {
        $page = $config->getPage('login', LoginPage::class);

        if ($auth->getUser() !== null) {
            return new RedirectResponse($this->core->getRouter()->getEndpoints()->home());
        }

        return new Response(
            (string) $page->render(),
        );
    }

    // The firewall handles both routes before the controller; see README, "Authentication"
    #[Route('/login', name: 'moonshine.authenticate', methods: ['POST'])]
    public function authenticate(): never
    {
        throw new LogicException('Configure form_login with check_path: moonshine.authenticate.');
    }

    #[Route('/logout', name: 'moonshine.logout', methods: ['POST', 'DELETE'])]
    public function logout(): never
    {
        throw new LogicException('Configure logout with path: moonshine.logout.');
    }
}
