<?php

declare(strict_types=1);

namespace MoonShine\Symfony\Pages;

use MoonShine\Core\Attributes\Layout;
use MoonShine\Crud\Forms\LoginForm;
use MoonShine\Crud\Pages\Page;
use MoonShine\MenuManager\Attributes\SkipMenu;
use MoonShine\Symfony\Layout\LoginLayout;
use MoonShine\Symfony\Security\Auth;
use MoonShine\UI\Components\Alert;

#[SkipMenu]
#[Layout(LoginLayout::class)]
final class LoginPage extends Page
{
    protected function components(): iterable
    {
        $error = $this->getCore()->getContainer(Auth::class)->getLastError();

        return [
            ...($error === null ? [] : [Alert::make(type: 'error')->content($error)]),
            $this->getCore()->getConfig()->getForm(
                'login',
                LoginForm::class,
                action: $this->getRouter()->to('authenticate'),
                core: $this->getCore(),
            ),
        ];
    }
}
