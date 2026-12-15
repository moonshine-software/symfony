<?php

declare(strict_types=1);

namespace App\MoonShine\Handlers;

use MoonShine\Contracts\UI\ActionButtonContract;
use MoonShine\Crud\Handlers\Handler;
use MoonShine\UI\Components\ActionButton;
use Symfony\Component\HttpFoundation\Response;

/** Answers with the "echo" input of the request */
final class TestPingHandler extends Handler
{
    public function handle(): Response
    {
        return new Response('handled ' . $this->getCore()->getRequest()->getScalar('echo'));
    }

    public function getButton(): ActionButtonContract
    {
        return $this->prepareButton(ActionButton::make($this->getLabel(), $this->getUrl()));
    }
}
