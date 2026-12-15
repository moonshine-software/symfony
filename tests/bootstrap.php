<?php

declare(strict_types=1);

use Symfony\Component\Filesystem\Filesystem;

require \dirname(__DIR__) . '/vendor/autoload.php';

// Compiled test containers survive between runs, so every run starts from an empty directory
(new Filesystem())->remove(sys_get_temp_dir() . '/moonshine-symfony-tests');
