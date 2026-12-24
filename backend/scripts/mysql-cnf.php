<?php

use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$conexao = config('database.connections.'.config('database.default'));

if (! in_array($conexao['driver'] ?? null, ['mysql', 'mariadb'], true)) {
    fwrite(STDERR, "O backup só atende MySQL ou MariaDB.\n");
    exit(1);
}

if (($argv[1] ?? null) === '--banco') {
    echo $conexao['database'];
    exit;
}

$valor = fn ($texto) => '"'.addcslashes((string) $texto, '\\"').'"';

echo "[client]\n";
echo 'user='.$valor($conexao['username'])."\n";
echo 'password='.$valor($conexao['password'])."\n";

if (! empty($conexao['unix_socket'])) {
    echo 'socket='.$valor($conexao['unix_socket'])."\n";
} else {
    echo 'host='.$valor($conexao['host'])."\n";
    echo 'port='.$valor($conexao['port'])."\n";
}
