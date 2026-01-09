<?php
// BouvardiaStore.php - Main API Entry Point
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/utils/JWT.php';
require_once __DIR__ . '/middleware/AuthMiddleware.php';
require_once __DIR__ . '/middleware/AdminMiddleware.php';

// Controllers
require_once __DIR__ . '/controllers/AuthController.php';
require_once __DIR__ . '/controllers/ProductController.php';
require_once __DIR__ . '/controllers/OrderController.php';
require_once __DIR__ . '/controllers/PaymentController.php';
require_once __DIR__ . '/controllers/ReportController.php';
require_once __DIR__ . '/controllers/UserController.php';

// Load environment variables from .env file
if (file_exists(__DIR__ . '/.env')) {
    $env = parse_ini_file(__DIR__ . '/.env');
    foreach ($env as $key => $value) {
        putenv("$key=$value");
    }
}

// Set headers for API
header("Content-Type: application/json; charset=UTF-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With");

// Handle preflight requests
if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS') {
    http_response_code(200);
    exit();
}

// Initialize database connection
$database = new Database();
$db = $database->connect();

if (!$db) {
    http_response_code(500);
    echo json_encode(['error' => 'Database connection failed']);
    exit();
}

// Initialize controllers
$authController = new AuthController($db);
$productController = new ProductController($db);
$orderController = new OrderController($db);
$paymentController = new PaymentController($db);
$reportController = new ReportController($db);
$userController = new UserController($db);

// Parse request
$method = $_SERVER['REQUEST_METHOD'];
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$queryString = parse_url($_SERVER['REQUEST_URI'], PHP_URL_QUERY);
parse_str($queryString, $queryParams);

// Remove base path if exists
$basePath = '/bouvardiastore/api';
if (strpos($path, $basePath) === 0) {
    $path = substr($path, strlen($basePath));
}

// Get request data
$requestData = [];
if ($method === 'POST' || $method === 'PUT') {
    $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
    if (strpos($contentType, 'application/json') !== false) {
        $requestData = json_decode(file_get_contents('php://input'), true);
    } else {
        $requestData = $_POST;
    }
}

// Merge GET parameters
$requestData = array_merge($requestData, $queryParams);

// Helper function to send response
function sendResponse($data, $statusCode = 200) {
    http_response_code($statusCode);
    echo json_encode($data);
    exit();
}

// Route requests
try {
    // Authentication routes (public)
    if ($path === '/auth/register' && $method === 'POST') {
        $response = $authController->register($requestData);
        sendResponse($response, http_response_code());
    }
    
    elseif ($path === '/auth/login' && $method === 'POST') {
        $response = $authController->login($requestData);
        sendResponse($response);
    }
    
    elseif ($path === '/auth/profile' && $method === 'GET') {
        $userData = AuthMiddleware::authenticate();
        $response = $authController->getProfile($userData['userId']);
        sendResponse($response);
    }
    
    elseif ($path === '/auth/profile' && $method === 'PUT') {
        $userData = AuthMiddleware::authenticate();
        $response = $authController->updateProfile($userData['userId'], $requestData);
        sendResponse($response);
    }
    
    elseif ($path === '/auth/change-password' && $method === 'POST') {
        $userData = AuthMiddleware::authenticate();
        $response = $authController->changePassword(
            $userData['userId'], 
            $requestData['current_password'], 
            $requestData['new_password']
        );
        sendResponse($response);
    }
    
    // Product routes
    elseif ($path === '/products' && $method === 'GET') {
        // Public access - no auth required for browsing products
        $response = $productController->getAll($requestData);
        sendResponse($response);
    }
    
    elseif (preg_match('/^\/products\/(\d+)$/', $path, $matches) && $method === 'GET') {
        $productId = $matches[1];
        $response = $productController->getById($productId);
        sendResponse($response);
    }
    
    elseif ($path === '/products' && $method === 'POST') {
        // Admin only
        $userData = AdminMiddleware::check();
        $response = $productController->create($requestData);
        sendResponse($response, 201);
    }
    
    elseif (preg_match('/^\/products\/(\d+)$/', $path, $matches) && $method === 'PUT') {
        // Admin only
        $userData = AdminMiddleware::check();
        $productId = $matches[1];
        $response = $productController->update($productId, $requestData);
        sendResponse($response);
    }
    
    elseif (preg_match('/^\/products\/(\d+)$/', $path, $matches) && $method === 'DELETE') {
        // Admin only
        $userData = AdminMiddleware::check();
        $productId = $matches[1];
        $response = $productController->delete($productId);
        sendResponse($response);
    }
    
    elseif (preg_match('/^\/products\/(\d+)\/stock$/', $path, $matches) && $method === 'PUT') {
        // Admin only
        $userData = AdminMiddleware::check();
        $productId = $matches[1];
        $response = $productController->updateStock($productId, $requestData['quantity']);
        sendResponse($response);
    }
    
    elseif (preg_match('/^\/products\/(\d+)\/variants$/', $path, $matches) && $method === 'POST') {
        // Admin only
        $userData = AdminMiddleware::check();
        $productId = $matches[1];
        $response = $productController->addVariant($productId, $requestData);
        sendResponse($response, 201);
    }
    
    // Order routes
    elseif ($path === '/orders' && $method === 'POST') {
        // Authenticated users or guest checkout
        $userId = null;
        try {
            $userData = AuthMiddleware::authenticate();
            $userId = $userData['userId'];
        } catch (Exception $e) {
            // Guest checkout allowed
        }
        
        $response = $orderController->create($requestData, $userId);
        sendResponse($response, 201);
    }
    
    elseif ($path === '/orders' && $method === 'GET') {
        // Admin only
        $userData = AdminMiddleware::check();
        $response = $orderController->getAll($requestData);
        sendResponse($response);
    }
    
    elseif (preg_match('/^\/orders\/(\d+)$/', $path, $matches) && $method === 'GET') {
        $orderId = $matches[1];
        // Check if user has permission to view this order
        $userData = AuthMiddleware::authenticate();
        $order = $orderController->getById($orderId);
        
        if ($order && isset($order['order'])) {
            // Admin can view all orders, users can only view their own
            if ($userData['isAdmin'] || $order['order']['user_id'] == $userData['userId']) {
                sendResponse($order);
            }
        }
        
        sendResponse(['error' => 'Order not found or access denied'], 404);
    }
    
    elseif ($path === '/my/orders' && $method === 'GET') {
        // User's own orders
        $userData = AuthMiddleware::authenticate();
        $response = $orderController->getByUserId($userData['userId'], $requestData['page'] ?? 1);
        sendResponse($response);
    }
    
    elseif (preg_match('/^\/orders\/(\d+)\/status$/', $path, $matches) && $method === 'PUT') {
        // Admin only
        $userData = AdminMiddleware::check();
        $orderId = $matches[1];
        $response = $orderController->updateStatus($orderId, $requestData['status']);
        sendResponse($response);
    }
    
    elseif (preg_match('/^\/orders\/(\d+)\/tracking$/', $path, $matches) && $method === 'POST') {
        // Admin only
        $userData = AdminMiddleware::check();
        $orderId = $matches[1];
        $response = $orderController->addTracking($orderId, $requestData['tracking_number']);
        sendResponse($response);
    }
    
    elseif (preg_match('/^\/orders\/(\d+)\/cancel$/', $path, $matches) && $method === 'POST') {
        $orderId = $matches[1];
        $userData = AuthMiddleware::authenticate();
        
        // Check if user has permission to cancel this order
        $order = $orderController->getById($orderId);
        if ($order && isset($order['order'])) {
            if ($userData['isAdmin'] || $order['order']['user_id'] == $userData['userId']) {
                $response = $orderController->cancel($orderId);
                sendResponse($response);
            }
        }
        
        sendResponse(['error' => 'Order not found or access denied'], 404);
    }
    
    // Payment routes
    elseif (preg_match('/^\/orders\/(\d+)\/pay$/', $path, $matches) && $method === 'POST') {
        $orderId = $matches[1];
        $response = $paymentController->processPayment($orderId, $requestData);
        sendResponse($response);
    }
    
    elseif (preg_match('/^\/payments\/(\d+)\/confirm-bank-transfer$/', $path, $matches) && $method === 'POST') {
        // Admin only
        $userData = AdminMiddleware::check();
        $paymentId = $matches[1];
        $response = $paymentController->confirmBankTransfer($paymentId, $requestData);
        sendResponse($response);
    }
    
    elseif (preg_match('/^\/payments\/(\d+)\/refund$/', $path, $matches) && $method === 'POST') {
        // Admin only
        $userData = AdminMiddleware::check();
        $paymentId = $matches[1];
        $response = $paymentController->refundPayment($paymentId, $requestData);
        sendResponse($response);
    }
    
    elseif (preg_match('/^\/orders\/(\d+)\/payments$/', $path, $matches) && $method === 'GET') {
        $orderId = $matches[1];
        $userData = AuthMiddleware::authenticate();
        
        // Check permission
        $order = $orderController->getById($orderId);
        if ($order && isset($order['order'])) {
            if ($userData['isAdmin'] || $order['order']['user_id'] == $userData['userId']) {
                $response = $paymentController->getPaymentsByOrder($orderId);
                sendResponse($response);
            }
        }
        
        sendResponse(['error' => 'Access denied'], 403);
    }
    
    // Report routes (Admin only)
    elseif ($path === '/reports/dashboard' && $method === 'GET') {
        $userData = AdminMiddleware::check();
        $response = $reportController->getDashboardStats();
        sendResponse($response);
    }
    
    elseif ($path === '/reports/sales' && $method === 'GET') {
        $userData = AdminMiddleware::check();
        $response = $reportController->getSalesReport($requestData);
        sendResponse($response);
    }
    
    elseif ($path === '/reports/products/top' && $method === 'GET') {
        $userData = AdminMiddleware::check();
        $response = $reportController->getProductPerformance($requestData);
        sendResponse($response);
    }
    
    elseif ($path === '/reports/customers' && $method === 'GET') {
        $userData = AdminMiddleware::check();
        $response = $reportController->getCustomerReport($requestData);
        sendResponse($response);
    }
    
    elseif ($path === '/reports/inventory' && $method === 'GET') {
        $userData = AdminMiddleware::check();
        $response = $reportController->getInventoryReport();
        sendResponse($response);
    }
    
    elseif ($path === '/reports/analytics/orders' && $method === 'GET') {
        $userData = AdminMiddleware::check();
        $response = $reportController->getOrderAnalytics($requestData);
        sendResponse($response);
    }
    
    elseif ($path === '/reports/revenue' && $method === 'GET') {
        $userData = AdminMiddleware::check();
        $response = $reportController->getRevenueReport($requestData);
        sendResponse($response);
    }
    
    elseif (preg_match('/^\/reports\/(sales|inventory|customers)\/export$/', $path, $matches) && $method === 'GET') {
        $userData = AdminMiddleware::check();
        $reportType = $matches[1];
        $response = $reportController->exportReport($reportType, $requestData);
        // Note: exportReport sends headers and exits
    }
    
    elseif ($path === '/reports/realtime' && $method === 'GET') {
        $userData = AdminMiddleware::check();
        $response = $reportController->getRealTimeStats();
        sendResponse($response);
    }
    
    // User management routes (Admin only)
    elseif ($path === '/admin/users' && $method === 'GET') {
        $userData = AdminMiddleware::check();
        $response = $userController->getAllUsers($requestData);
        sendResponse($response);
    }
    
    elseif (preg_match('/^\/admin\/users\/(\d+)$/', $path, $matches) && $method === 'GET') {
        $userData = AdminMiddleware::check();
        $userId = $matches[1];
        $response = $userController->getUserById($userId);
        sendResponse($response);
    }
    
    elseif (preg_match('/^\/admin\/users\/(\d+)$/', $path, $matches) && $method === 'PUT') {
        $userData = AdminMiddleware::check();
        $userId = $matches[1];
        $response = $userController->updateUser($userId, $requestData);
        sendResponse($response);
    }
    
    elseif (preg_match('/^\/admin\/users\/(\d+)\/deactivate$/', $path, $matches) && $method === 'POST') {
        $userData = AdminMiddleware::check();
        $userId = $matches[1];
        $response = $userController->deactivateUser($userId);
        sendResponse($response);
    }
    
    elseif (preg_match('/^\/admin\/users\/(\d+)\/activate$/', $path, $matches) && $method === 'POST') {
        $userData = AdminMiddleware::check();
        $userId = $matches[1];
        $response = $userController->activateUser($userId);
        sendResponse($response);
    }
    
    // Health check endpoint
    elseif ($path === '/health' && $method === 'GET') {
        sendResponse([
            'status' => 'healthy',
            'timestamp' => date('Y-m-d H:i:s'),
            'service' => 'BouvardiaStore API',
            'version' => '1.0.0'
        ]);
    }
    
    // API documentation
    elseif ($path === '/' || $path === '' || $path === '/docs') {
        sendResponse([
            'api' => 'BouvardiaStore E-commerce API',
            'version' => '1.0.0',
            'endpoints' => [
                'Authentication' => [
                    'POST /auth/register' => 'Register new user',
                    'POST /auth/login' => 'Login user',
                    'GET /auth/profile' => 'Get user profile (authenticated)',
                    'PUT /auth/profile' => 'Update profile (authenticated)',
                    'POST /auth/change-password' => 'Change password (authenticated)'
                ],
                'Products' => [
                    'GET /products' => 'Get all products (public)',
                    'GET /products/{id}' => 'Get product by ID (public)',
                    'POST /products' => 'Create product (admin)',
                    'PUT /products/{id}' => 'Update product (admin)',
                    'DELETE /products/{id}' => 'Delete product (admin)',
                    'PUT /products/{id}/stock' => 'Update stock (admin)'
                ],
                'Orders' => [
                    'POST /orders' => 'Create order (authenticated or guest)',
                    'GET /orders' => 'Get all orders (admin)',
                    'GET /orders/{id}' => 'Get order details',
                    'GET /my/orders' => 'Get user orders',
                    'PUT /orders/{id}/status' => 'Update order status (admin)',
                    'POST /orders/{id}/cancel' => 'Cancel order'
                ],
                'Payments' => [
                    'POST /orders/{id}/pay' => 'Process payment',
                    'GET /orders/{id}/payments' => 'Get order payments',
                    'POST /payments/{id}/refund' => 'Process refund (admin)'
                ],
                'Reports' => [
                    'GET /reports/dashboard' => 'Dashboard stats (admin)',
                    'GET /reports/sales' => 'Sales report (admin)',
                    'GET /reports/products/top' => 'Top products (admin)',
                    'GET /reports/customers' => 'Customer report (admin)',
                    'GET /reports/inventory' => 'Inventory report (admin)'
                ],
                'Admin' => [
                    'GET /admin/users' => 'Get all users (admin)',
                    'GET /admin/users/{id}' => 'Get user by ID (admin)'
                ],
                'System' => [
                    'GET /health' => 'Health check',
                    'GET /docs' => 'API documentation'
                ]
            ]
        ]);
    }
    
    else {
        sendResponse(['error' => 'Endpoint not found'], 404);
    }
    
} catch (Exception $e) {
    error_log("API Error: " . $e->getMessage());
    sendResponse([
        'error' => 'Internal server error',
        'message' => $e->getMessage()
    ], 500);
}