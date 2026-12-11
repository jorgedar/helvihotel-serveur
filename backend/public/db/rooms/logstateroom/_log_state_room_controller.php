<?php
declare(strict_types=1);

require_once dirname(__DIR__, 4) . '/init.php';

use App\Controllers\LogStateRoomController;

function getLogStateRoomController(): LogStateRoomController
{
    return new LogStateRoomController();
}