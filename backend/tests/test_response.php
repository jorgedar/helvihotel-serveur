<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/init.php';

use App\Core\Response;

Response::success(
    'Test de réponse API réussi.',
    [
        'module' => 'HelviHotel V2',
        'test' => 'Response',
        'status' => 'success',
    ],
    200
);
