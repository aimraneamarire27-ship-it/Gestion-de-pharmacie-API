<?php
include 'vendor/autoload.php';
require_once 'PDOConnection.php';

use Dotenv\Dotenv;
use Phroute\Phroute\RouteCollector;
use Phroute\Phroute\Dispatcher;

require_once './views/users/auth.php';
require_once './views/product/product.php';
require_once './views/sales/sales.php';
require_once './views/categorie/categorie.php';

header('Content-Type: application/json');

$dotenv = Dotenv::createImmutable(__DIR__);
$dotenv->load();

$uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$methode = $_SERVER['REQUEST_METHOD'];

$router = new RouteCollector();

// GET
$router->get('/user/me', function () use ($PDO) {
    return Auth::getUserDataMe($PDO);
});

$router->get('/users', function () use ($PDO) {
    return Auth::getAllUsers($PDO);
});

$router->get('/products', function () use ($PDO) {
    return Product::retreiveAllProducts($PDO);
});

$router->get('/product/{id:\d+}', function ($id) use ($PDO) {
    return Product::retreiveProduct($PDO, (int)$id);
});

$router->get('/sales', function () use ($PDO) {
    return Sale::getSales($PDO);
});

$router->get('/sale/{id:\d+}', function ($id) use ($PDO) {
    return Sale::getSaleDetails($PDO, $id);
});

$router->get('/categories', function () use ($PDO) {
    return Categorie::getCategories($PDO);
});

// POST
$router->post('/auth/login', function () use ($PDO) {
    return Auth::login($PDO);
});

$router->post('/auth/cree', function () use ($PDO) {
    return Auth::createAccount($PDO);
});

$router->post('/product', function () use ($PDO) {
    return Product::addProduct($PDO);
});

$router->post('/sale', function () use ($PDO) {
    return Sale::createSale($PDO);
});
$router->post('/categorie', function () use ($PDO) {
    return Categorie::addCategory($PDO);
});



// PUT PATCH
$router->put('/user/me', function () use ($PDO) {
    return Auth::ModifyUserDataMe($PDO);
});
$router->patch('/user/me', function () use ($PDO) {
    return Auth::ModifyUserDataMe($PDO);
});

$router->put('/user/{user}', function ($user) use ($PDO) {
    return Auth::ModifyUserData($PDO, $user);
});
$router->patch('/user/{user}', function ($user) use ($PDO) {
    return Auth::ModifyUserData($PDO, $user);
});

$router->put('/product/{id:\d+}', function ($id) use ($PDO) {
    return Product::modifyProduct($PDO, $id);
});
$router->patch('/product/{id:\d+}', function ($id) use ($PDO) {
    return Product::modifyProduct($PDO, $id);
});

$router->put('/sale/{id:\d+}', function ($id) use ($PDO) {
    return Sale::updateSale($PDO, $id);
});
$router->patch('/sale/{id:\d+}', function ($id) use ($PDO) {
    return Sale::updateSale($PDO, $id);
});

$router->put('/categorie/{id:\d+}', function ($id) use ($PDO) {
    return Categorie::updateCategory($PDO, $id);
});
$router->patch('/categorie/{id:\d+}', function ($id) use ($PDO) {
    return Categorie::updateCategory($PDO, $id);
});

// DELETE

$router->delete('/product/{id:\d+}', function ($id) use ($PDO) {
    return Product::deleteProduct($PDO, $id);
});

$router->delete('/sale/{id:\d+}', function ($id) use ($PDO) {
    return Sale::deleteSale($PDO, $id);
});

$router->delete('/categorie/{id:\d+}', function ($id) use ($PDO) {
    return Categorie::deleteCategory($PDO, $id);
});


try {
    $dispatcher = new Dispatcher($router->getData());
    echo $dispatcher->dispatch($methode, $uri);
} catch (\Phroute\Phroute\Exception\HttpMethodNotAllowedException $e) {
    http_response_code(405);
    echo json_encode(['message' => 'Method not allowed']);
} catch (\Phroute\Phroute\Exception\HttpRouteNotFoundException $e) {
    http_response_code(404);
    echo json_encode(['message' => 'Not found']);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['message' => 'Internal server error']);
}
