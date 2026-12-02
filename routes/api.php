<?php
declare(strict_types=1);

use App\Controllers\Api\BotController;
use App\Controllers\Api\LicenseController;
use App\Core\Router;

$router = new Router();
$router->get('/api/v1/license', [LicenseController::class, 'check']);

// Discord bot (discord/bot) – see discord/README.md
$router->get('/api/v1/bot/ping', [BotController::class, 'ping']);
$router->get('/api/v1/bot/events', [BotController::class, 'events']);
$router->get('/api/v1/bot/members', [BotController::class, 'members']);
$router->get('/api/v1/bot/member', [BotController::class, 'member']);
$router->post('/api/v1/bot/link', [BotController::class, 'link']);
$router->post('/api/v1/bot/unlink', [BotController::class, 'unlink']);
$router->get('/api/v1/bot/staff/customers', [BotController::class, 'searchCustomers']);
$router->get('/api/v1/bot/staff/customer', [BotController::class, 'customer']);
$router->post('/api/v1/bot/staff/customer/action', [BotController::class, 'customerAction']);
$router->get('/api/v1/bot/staff/tickets', [BotController::class, 'tickets']);
$router->get('/api/v1/bot/staff/ticket', [BotController::class, 'ticket']);
$router->post('/api/v1/bot/staff/ticket/reply', [BotController::class, 'ticketReply']);
$router->post('/api/v1/bot/staff/ticket/status', [BotController::class, 'ticketStatus']);

return $router;
