<?php

/**
 * Bootstrap de PHPUnit: autoloader PSR-4 propio (sin Composer) y stubs mínimos de las clases de GLPI que el código
 * puro solo necesita como tipo. Los tests unitarios no arrancan GLPI (eso lo cubre tests/e2e).
 */

declare(strict_types=1);

date_default_timezone_set('UTC');

// PSR-4: el plugin en src/ y las clases de test en tests/Unit/. GLPI hace el equivalente en ejecución.
spl_autoload_register(static function (string $class): void {
    $map = [
        'GlpiPlugin\\Ldappwdreminder\\Tests\\' => __DIR__ . '/Unit/',
        'GlpiPlugin\\Ldappwdreminder\\'          => dirname(__DIR__) . '/src/',
    ];
    foreach ($map as $prefix => $dir) {
        if (str_starts_with($class, $prefix)) {
            $file = $dir . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
            if (is_file($file)) {
                require $file;
            }

            return;
        }
    }
});

if (!class_exists('AuthLDAP')) {
    class AuthLDAP
    {
        /** @var array<string, mixed> */
        public array $fields = [];

        public function getID(): int
        {
            return 0;
        }
    }
}

if (!class_exists('Config')) {
    class Config
    {
    }
}
