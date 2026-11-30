<?php

use App\Mercure\KeyGenerator;
use Symfony\Component\Dotenv\Dotenv;

require dirname(__DIR__).'/vendor/autoload.php';

if (method_exists(Dotenv::class, 'bootEnv')) {
    (new Dotenv())->bootEnv(dirname(__DIR__).'/.env');
}

if ($_SERVER['APP_DEBUG']) {
    umask(0000);
}

// Throwaway keys for tests (paths: .env.test)
foreach (['publisher', 'subscriber'] as $name) {
    $keyFile = dirname(__DIR__).'/var/test-jwt/'.$name.'.pem';
    if (!is_file($keyFile) || !is_file(KeyGenerator::publicKeyFile($keyFile))) {
        (new KeyGenerator())->generate($keyFile);
    }
}
