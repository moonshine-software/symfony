<?php

declare(strict_types=1);

namespace MoonShine\Symfony\Components;

use MoonShine\UI\Components\MoonShineComponent;
use Symfony\Component\Security\Core\User\UserInterface;

final class Profile extends MoonShineComponent
{
    protected string $view = 'moonshine::components.layout.profile';

    protected array $translates = [
        'logout' => 'moonshine::ui.login.logout',
    ];

    public function __construct(private readonly UserInterface $user)
    {
        parent::__construct();
    }

    protected function viewData(): array
    {
        return [
            'route' => '',
            'logOutRoute' => $this->getCore()->getRouter()->to('logout'),
            'avatar' => $this->getAssetManager()->getAsset('/vendor/moonshine/avatar.jpg'),
            'nameOfUser' => $this->user->getUserIdentifier(),
            'username' => '',
            'menu' => null,
        ];
    }
}
