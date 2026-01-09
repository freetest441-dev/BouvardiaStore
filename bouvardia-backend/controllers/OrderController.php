<?php

require_once __DIR__ . '/../models/Order.php';
require_once __DIR__ . '/../models/Payment.php';
require_once __DIR__ . '/../models/Product.php';

class OrderController {
    private $orderModel;
    private $paymentModel;
    private $productModel;
    private $db;

    public function __construct($db) {
        $this->db = $db;
        $this->orderModel = new Order($db);
        $this->paymentModel = new Payment($db);
        $this->productModel = new Product($db);
    }

    public function create($request, $userId = null) {
        // Validate required fields
        $required = ['customer_email', 'shipping_address', 'billing_address', 'items'];
        foreach ($required as $field) {
            if (empty($request[$field])) {
                http_response_code(400);
                return ['error' => "Missing required field: $field"];
            }
        }

        // Validate items
        if (!is_array($request['items']) || empty($request['items'])) {
            http_response_code(400);
            return ['error' => 'Order must contain at least one item'];
        }

        // Check stock availability
        foreach ($request['items'] as $item) {
            $stock = $this->checkStock($item);
            if (!$stock['available']) {
                http_response_code(400);
                return ['error' => "Insufficient stock for product: {$stock['product_name']}"];
            }
        }

        // Calculate totals
        $totals = $this->calculateTotals($request['items'], $request);
        
        // Create order
        $orderData = [
            'user_id' => $userId,
            'customer_email' => $request['customer_email'],
            'customer_first_name' => $request['customer_first_name'] ?? '',
            'customer_last_name' => $request['customer_last_name'] ?? '',
            'customer_phone' => $request['customer_phone'] ?? '',
            'shipping_address' => $request['shipping_address'],
            'billing_address' => $request['billing_address'],
            'subtotal' => $totals['subtotal'],
            'tax_amount' => $totals['tax'],
            'shipping_amount' => $totals['shipping'],
            'discount_amount' => $totals['discount'],
            'total_amount' => $totals['total'],
            'coupon_id' => $request['coupon_id'] ?? null,
            'coupon_code' => $request['coupon_code'] ?? null,
            'shipping_method' => $request['shipping_method'] ?? 'standard'
        ];

        $orderResult = $this->orderModel->create($orderData);
        
        if (!$orderResult) {
            http_response_code(500);
            return ['error' => 'Failed to create order'];
        }

        $orderId = $orderResult['id'];
        
        // Add order items
        foreach ($request['items'] as $item) {
            $this->addOrderItem($orderId, $item);
        }

        // Process payment if provided
        $paymentResult = null;
        if (!empty($request['payment'])) {
            $paymentResult = $this->processPayment($orderId, $request['payment'], $totals['total']);
        }

        return [
            'message' => 'Order created successfully',
            'order' => [
                'id' => $orderId,
                'order_number' => $orderResult['order_number'],
                'total_amount' => $totals['total'],
                'payment' => $paymentResult
            ]
        ];
    }

    private function checkStock($item) {
        if (!empty($item['variant_id'])) {
            // Check variant stock
            $query = "SELECT pv.stock_quantity, p.name 
                     FROM product_variants pv
                     JOIN products p ON pv.product_id = p.id
                     WHERE pv.id = :variant_id AND pv.is_active = 1";
            $stmt = $this->db->prepare($query);
            $stmt->bindParam(':variant_id', $item['variant_id']);
            $stmt->execute();
            $variant = $stmt->fetch();
            
            return [
                'available' => $variant && $variant['stock_quantity'] >= $item['quantity'],
                'product_name' => $variant ? $variant['name'] : 'Unknown'
            ];
        } else {
            // Check product stock
            $query = "SELECT p.name, i.stock_quantity 
                     FROM products p
                     LEFT JOIN inventory i ON p.id = i.product_id
                     WHERE p.id = :product_id AND p.is_active = 1";
            $stmt = $this->db->prepare($query);
            $stmt->bindParam(':product_id', $item['product_id']);
            $stmt->execute();
            $product = $stmt->fetch();
            
            return [
                'available' => $product && $product['stock_quantity'] >= $item['quantity'],
                'product_name' => $product ? $product['name'] : 'Unknown'
            ];
        }
    }

    private function calculateTotals($items, $request) {
        $subtotal = 0;
        
        foreach ($items as $item) {
            $price = $this->getItemPrice($item);
            $subtotal += $price * $item['quantity'];
        }
        
        // Calculate tax (default 8%)
        $taxRate = $request['tax_rate'] ?? 0.08;
        $tax = $subtotal * $taxRate;
        
        // Calculate shipping (free over $50)
        $shipping = 0;
        $shippingMethod = $request['shipping_method'] ?? 'standard';
        if ($shippingMethod === 'express') {
            $shipping = 9.99;
        } elseif ($shippingMethod === 'standard' && $subtotal < 50) {
            $shipping = 5.99;
        }
        
        // Calculate discount
        $discount = 0;
        if (!empty($request['coupon_code'])) {
            // In real app, validate coupon from database
            $discount = $subtotal * 0.1; // 10% discount example
        }
        
        $total = $subtotal + $tax + $shipping - $discount;
        
        return [
            'subtotal' => $subtotal,
            'tax' => $tax,
            'shipping' => $shipping,
            'discount' => $discount,
            'total' => $total
        ];
    }

    private function getItemPrice($item) {
        if (!empty($item['variant_id'])) {
            $query = "SELECT price FROM product_variants WHERE id = :variant_id";
            $stmt = $this->db->prepare($query);
            $stmt->bindParam(':variant_id', $item['variant_id']);
            $stmt->execute();
            $variant = $stmt->fetch();
            return $variant['price'] ?? 0;
        } else {
            $query = "SELECT price FROM products WHERE id = :product_id";
            $stmt = $this->db->prepare($query);
            $stmt->bindParam(':product_id', $item['product_id']);
            $stmt->execute();
            $product = $stmt->fetch();
            return $product['price'] ?? 0;
        }
    }

    private function addOrderItem($orderId, $item) {
        // Get product details
        $productDetails = $this->getProductDetails($item);
        
        $itemData = [
            'product_id' => $item['product_id'],
            'variant_id' => $item['variant_id'] ?? null,
            'sku' => $productDetails['sku'],
            'product_name' => $productDetails['name'],
            'variant_name' => $productDetails['variant_name'] ?? null,
            'unit_price' => $productDetails['price'],
            'quantity' => $item['quantity'],
            'attributes' => $item['attributes'] ?? []
        ];
        
        return $this->orderModel->addOrderItem($orderId, $itemData);
    }

    private function getProductDetails($item) {
        if (!empty($item['variant_id'])) {
            $query = "SELECT pv.price, pv.sku, pv.variant_name, p.name 
                     FROM product_variants pv
                     JOIN products p ON pv.product_id = p.id
                     WHERE pv.id = :variant_id";
            $stmt = $this->db->prepare($query);
            $stmt->bindParam(':variant_id', $item['variant_id']);
            $stmt->execute();
            return $stmt->fetch();
        } else {
            $query = "SELECT price, sku, name FROM products WHERE id = :product_id";
            $stmt = $this->db->prepare($query);
            $stmt->bindParam(':product_id', $item['product_id']);
            $stmt->execute();
            return $stmt->fetch();
        }
    }

    private function processPayment($orderId, $paymentData, $amount) {
        $paymentData['amount'] = $amount;
        return $this->paymentModel->create($orderId, $paymentData);
    }

    public function getAll($request) {
        $page = $request['page'] ?? 1;
        $limit = $request['limit'] ?? 20;
        
        $filters = [];
        if (!empty($request['status'])) {
            $filters['status'] = $request['status'];
        }
        if (!empty($request['customer_email'])) {
            $filters['customer_email'] = $request['customer_email'];
        }
        if (!empty($request['date_from'])) {
            $filters['date_from'] = $request['date_from'];
        }
        if (!empty($request['date_to'])) {
            $filters['date_to'] = $request['date_to'];
        }

        $orders = $this->orderModel->getAll($filters, $page, $limit);
        
        // Get total count
        $totalQuery = "SELECT COUNT(*) as total FROM orders";
        if (!empty($filters)) {
            $where = [];
            $params = [];
            foreach ($filters as $key => $value) {
                $where[] = "$key = :$key";
                $params[":$key"] = $value;
            }
            $totalQuery .= " WHERE " . implode(' AND ', $where);
        }
        
        $totalStmt = $this->db->prepare($totalQuery);
        foreach ($params ?? [] as $key => $value) {
            $totalStmt->bindValue($key, $value);
        }
        $totalStmt->execute();
        $total = $totalStmt->fetch()['total'];

        return [
            'orders' => $orders,
            'pagination' => [
                'page' => (int)$page,
                'limit' => (int)$limit,
                'total' => (int)$total,
                'pages' => ceil($total / $limit)
            ]
        ];
    }

    public function getById($id) {
        $order = $this->orderModel->getById($id);
        
        if ($order) {
            return ['order' => $order];
        }

        http_response_code(404);
        return ['error' => 'Order not found'];
    }

    public function getByUserId($userId, $page = 1, $limit = 10) {
        $orders = $this->orderModel->getByUserId($userId, $page, $limit);
        
        // Get total count
        $totalQuery = "SELECT COUNT(*) as total FROM orders WHERE user_id = :user_id";
        $totalStmt = $this->db->prepare($totalQuery);
        $totalStmt->bindParam(':user_id', $userId);
        $totalStmt->execute();
        $total = $totalStmt->fetch()['total'];

        return [
            'orders' => $orders,
            'pagination' => [
                'page' => (int)$page,
                'limit' => (int)$limit,
                'total' => (int)$total,
                'pages' => ceil($total / $limit)
            ]
        ];
    }

    public function updateStatus($id, $status) {
        $order = $this->orderModel->getById($id);
        
        if (!$order) {
            http_response_code(404);
            return ['error' => 'Order not found'];
        }

        $validStatuses = ['pending', 'processing', 'shipped', 'delivered', 'cancelled', 'refunded'];
        if (!in_array($status, $validStatuses)) {
            http_response_code(400);
            return ['error' => 'Invalid order status'];
        }

        if ($this->orderModel->updateStatus($id, $status)) {
            // If order is cancelled, stock will be restored via trigger
            return ['message' => 'Order status updated successfully'];
        }

        http_response_code(500);
        return ['error' => 'Failed to update order status'];
    }

    public function addTracking($id, $trackingNumber) {
        $order = $this->orderModel->getById($id);
        
        if (!$order) {
            http_response_code(404);
            return ['error' => 'Order not found'];
        }

        if ($this->orderModel->addTracking($id, $trackingNumber)) {
            // Update status to shipped if not already
            if ($order['order_status'] !== 'shipped') {
                $this->orderModel->updateStatus($id, 'shipped');
            }
            
            return ['message' => 'Tracking number added successfully'];
        }

        http_response_code(500);
        return ['error' => 'Failed to add tracking number'];
    }

    public function cancel($id) {
        $order = $this->orderModel->getById($id);
        
        if (!$order) {
            http_response_code(404);
            return ['error' => 'Order not found'];
        }

        // Only pending or processing orders can be cancelled
        if (!in_array($order['order_status'], ['pending', 'processing'])) {
            http_response_code(400);
            return ['error' => 'Only pending or processing orders can be cancelled'];
        }

        if ($this->orderModel->updateStatus($id, 'cancelled')) {
            // Stock will be automatically restored by database trigger
            return ['message' => 'Order cancelled successfully'];
        }

        http_response_code(500);
        return ['error' => 'Failed to cancel order'];
    }

    public function processRefund($id, $amount, $reason = '') {
        $order = $this->orderModel->getById($id);
        
        if (!$order) {
            http_response_code(404);
            return ['error' => 'Order not found'];
        }

        // Check if order can be refunded
        if ($order['order_status'] !== 'delivered' && $order['payment_status'] !== 'paid') {
            http_response_code(400);
            return ['error' => 'Only paid and delivered orders can be refunded'];
        }

        // Check amount
        if ($amount > $order['total_amount']) {
            http_response_code(400);
            return ['error' => 'Refund amount cannot exceed order total'];
        }

        // Process refund through payment gateway
        // This is a simplified example
        $refundData = [
            'payment_method' => 'refund',
            'amount' => $amount,
            'status' => 'refunded',
            'gateway_response' => ['reason' => $reason]
        ];

        $refundId = $this->paymentModel->processRefund($id, $amount, $reason);
        
        if ($refundId) {
            // Update order status
            $this->orderModel->updateStatus($id, 'refunded');
            $this->orderModel->updatePaymentStatus($id, 'refunded');
            
            return [
                'message' => 'Refund processed successfully',
                'refund_id' => $refundId
            ];
        }

        http_response_code(500);
        return ['error' => 'Failed to process refund'];
    }

    public function getStats($period = 'month') {
        $stats = $this->orderModel->getStats($period);
        
        return [
            'period' => $period,
            'stats' => $stats
        ];
    }
}