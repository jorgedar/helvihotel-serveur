<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/init.php';

use App\Core\Request;

// Simulation d'une requête HTTP GET.
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['HTTP_ACCEPT'] = 'application/json';
$_GET['page'] = '2';

echo "TEST REQUEST - HELVIHOTEL V2\n";
echo "----------------------------\n";

echo "Méthode HTTP : " . Request::getMethod() . "\n";
echo "En-tête Accept : " . Request::getHeader('Accept') . "\n";
echo "Paramètre page : " . Request::getQueryParam('page') . "\n";
