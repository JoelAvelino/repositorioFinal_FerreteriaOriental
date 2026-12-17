<?php

use App\Support\LoginAttemptLimiter;

require __DIR__ . '/../../app/Support/LoginAttemptLimiter.php';

$assertions = 0;
$assert = static function (bool $condition, string $message) use (&$assertions): void {
    $assertions++;
    if (!$condition) {
        throw new RuntimeException($message);
    }
};
$assertThrows = static function (string $exceptionClass, callable $operation, string $message) use ($assert): void {
    // Act
    $caught = null;
    try {
        $operation();
    } catch (Throwable $exception) {
        $caught = $exception;
    }

    // Assert
    if ($caught !== null) {
        $assert($caught instanceof $exceptionClass, $message . ': ' . $caught::class);
        return;
    }

    $assert(false, $message . ': no lanzó la excepción esperada.');
};

// Arrange
$storagePath = tempnam(sys_get_temp_dir(), 'ferreteria-login-limit-');
if ($storagePath === false) {
    throw new RuntimeException('No se pudo crear el archivo temporal de prueba.');
}

try {
    $limiter = new LoginAttemptLimiter($storagePath);

    // Act
    $initialRetryAfter = $limiter->retryAfter('192.0.2.10', 'usuario');

    // Assert
    $assert(
        $initialRetryAfter === 0,
        'Una identidad nueva no debe estar limitada.'
    );

    for ($attempt = 1; $attempt <= 5; $attempt++) {
        // Act
        $reservation = $limiter->reserveAttempt('192.0.2.10', 'usuario');

        // Assert
        $assert(
            $reservation === 0,
            'Los primeros cinco intentos deben poder reservarse.'
        );
    }

    // Act
    $retryAfter = $limiter->retryAfter('192.0.2.10', 'usuario');

    // Assert
    $assert(
        $retryAfter > 0 && $retryAfter <= 900,
        'El quinto intento reservado debe activar una espera máxima de 15 minutos.'
    );
    // Act
    $sixthAttempt = $limiter->reserveAttempt('192.0.2.10', 'usuario');

    // Assert
    $assert(
        $sixthAttempt > 0,
        'Un sexto intento no debe reservarse.'
    );
    // Act
    $otherUserRetryAfter = $limiter->retryAfter('192.0.2.10', 'otro-usuario');
    $otherIpRetryAfter = $otherUserRetryAfter === 0
        ? $limiter->retryAfter('192.0.2.11', 'usuario') : null;

    // Assert
    $assert(
        $otherUserRetryAfter === 0 && $otherIpRetryAfter === 0,
        'El límite debe aislarse por combinación de IP y usuario.'
    );

    // Act
    $limiter->clear('192.0.2.10', 'usuario');
    $clearedRetryAfter = $limiter->retryAfter('192.0.2.10', 'usuario');

    // Assert
    $assert(
        $clearedRetryAfter === 0,
        'Un login correcto debe poder limpiar el contador de esa combinación.'
    );

    // Arrange
    $parallelStoragePath = $storagePath . '.parallel';
    $releasePath = $storagePath . '.release';
    $workerCount = 12;
    $workers = [];
    $readyPaths = [];
    $childScript = 'require ' . var_export(
        __DIR__ . '/../../app/Support/LoginAttemptLimiter.php',
        true
    ) . ';'
        . 'file_put_contents($argv[1], "ready");'
        . 'while (!is_file($argv[2])) { usleep(1000); }'
        . '$limiter = new \\App\\Support\\LoginAttemptLimiter($argv[3]);'
        . 'echo $limiter->reserveAttempt("192.0.2.99", "account:999") === 0 ? "allowed" : "blocked";';

    try {
        // Act
        for ($worker = 0; $worker < $workerCount; $worker++) {
            $readyPath = $storagePath . '.ready-' . $worker;
            $readyPaths[] = $readyPath;
            $pipes = [];
            $process = proc_open(
                [
                    PHP_BINARY,
                    '-r',
                    $childScript,
                    $readyPath,
                    $releasePath,
                    $parallelStoragePath,
                ],
                [
                    0 => ['pipe', 'r'],
                    1 => ['pipe', 'w'],
                    2 => ['pipe', 'w'],
                ],
                $pipes
            );
            if (!is_resource($process)) {
                throw new RuntimeException('No se pudo iniciar un proceso de prueba concurrente.');
            }
            fclose($pipes[0]);
            $workers[] = ['process' => $process, 'pipes' => $pipes];
        }

        $deadline = microtime(true) + 10;
        while (
            count(array_filter($readyPaths, 'is_file')) < $workerCount
            && microtime(true) < $deadline
        ) {
            usleep(10000);
        }
        if (count(array_filter($readyPaths, 'is_file')) !== $workerCount) {
            throw new RuntimeException('Los procesos concurrentes no alcanzaron la barrera de inicio.');
        }
        if (file_put_contents($releasePath, 'start') === false) {
            throw new RuntimeException('No se pudo liberar la barrera de inicio concurrente.');
        }

        $allowedAttempts = 0;
        $blockedAttempts = 0;
        foreach ($workers as $workerIndex => $workerState) {
            $output = trim((string) stream_get_contents($workerState['pipes'][1]));
            $errorOutput = trim((string) stream_get_contents($workerState['pipes'][2]));
            fclose($workerState['pipes'][1]);
            fclose($workerState['pipes'][2]);
            $exitCode = proc_close($workerState['process']);
            $workers[$workerIndex] = null;
            // Assert
            $assert(
                $exitCode === 0 && $errorOutput === '',
                'Cada proceso concurrente debe completar sin errores.'
            );
            if ($output === 'allowed') {
                $allowedAttempts++;
            } elseif ($output === 'blocked') {
                $blockedAttempts++;
            }
        }
        $workers = [];

        // Assert
        $assert(
            $allowedAttempts === 5 && $blockedAttempts === $workerCount - 5,
            'Solicitudes simultáneas no deben reservar más de cinco intentos para la misma identidad.'
        );
    } finally {
        if (!is_file($releasePath)) {
            file_put_contents($releasePath, 'start');
        }
        foreach ($workers as $workerState) {
            if ($workerState === null) {
                continue;
            }
            foreach ([1, 2] as $pipeIndex) {
                if (is_resource($workerState['pipes'][$pipeIndex])) {
                    stream_get_contents($workerState['pipes'][$pipeIndex]);
                    fclose($workerState['pipes'][$pipeIndex]);
                }
            }
            if (is_resource($workerState['process'])) {
                proc_close($workerState['process']);
            }
        }
        foreach ($readyPaths as $readyPath) {
            if (is_file($readyPath)) {
                unlink($readyPath);
            }
        }
        foreach ([$releasePath, $parallelStoragePath] as $temporaryPath) {
            if (is_file($temporaryPath)) {
                unlink($temporaryPath);
            }
        }
    }

    // Arrange
    $syntheticState = [];
    for ($identity = 0; $identity < 5000; $identity++) {
        $syntheticState[hash('sha256', 'identity-' . $identity)] = [time()];
    }
    file_put_contents($storagePath, json_encode($syntheticState, JSON_THROW_ON_ERROR));
    // Act
    $limiter->reserveAttempt('192.0.2.10', 'usuario-nuevo');
    $storedState = json_decode((string) file_get_contents($storagePath), true, 512, JSON_THROW_ON_ERROR);
    // Assert
    $assert(
        count($storedState) === 5000
            && isset($storedState[hash('sha256', "192.0.2.10\0usuario-nuevo")]),
        'Una saturación de identidades debe desalojar la entrada más antigua sin bloquear todos los logins.'
    );

    // Act y Assert
    $assertThrows(
        InvalidArgumentException::class,
        static fn () => $limiter->retryAfter('ip-invalida', 'usuario'),
        'La dirección IP debe validarse antes de aplicar el límite.'
    );

    // Arrange
    file_put_contents($storagePath, '{invalid');

    // Act y Assert
    $assertThrows(
        RuntimeException::class,
        static fn () => $limiter->retryAfter('192.0.2.10', 'usuario'),
        'Un estado temporal corrupto debe producir un error explícito.'
    );
} finally {
    if (is_file($storagePath)) {
        unlink($storagePath);
    }
}

echo "Limitador de intentos de login: {$assertions} comprobaciones OK." . PHP_EOL;
