<?php

class Order {
    private $conn;
    private $table = 'orders';

    public function __construct($db) {
        $this->conn = $db;
    }

    public function create($data) {
        $orderNumber = 'ORD-' . date('Ymd') . '-' . strtoupper(uniqid());
        
        $query = "INSERT INTO " . $this->table . " 
                  (order_number, user_id, customer_email, customer_first_name, customer_last_name, 
                   customer_phone, shipping_address, billing_address, subtotal, tax_amount,
                   shipping_amount, discount_amount, total_amount, coupon_id, coupon_code,
                   shipping_method, ip_address, user_agent) 
                  VALUES (:order_number, :user_id, :customer_email, :customer_first_name, :customer_last_name,
                          :customer_phone, :shipping_address, :billing_address, :subtotal, :tax_amount,
                          :shipping_amount, :discount_amount, :total_amount, :coupon_id, :coupon_code,
                          :shipping_method, :ip_address, :user_agent)";
        
        $stmt = $this->conn->prepare($query);
        
        $stmt->bindParam(':order_number', $orderNumber);
        $stmt->bindParam(':user_id', $data['user_id']);
        $stmt->bindParam(':customer_email', $data['customer_email']);
        $stmt->bindParam(':customer_first_name', $data['customer_first_name']);
        $stmt->bindParam(':customer_last_name', $data['customer_last_name']);
        $stmt->bindParam(':customer_phone', $data['customer_phone']);
        $stmt->bindParam(':shipping_address', json_encode($data['shipping_address']));
        $stmt->bindParam(':billing_address', json_encode($data['billing_address']));
        $stmt->bindParam(':subtotal', $data['subtotal']);
        $stmt->bindParam(':tax_amount', $data['tax_amount'] ?? 0);
        $stmt->bindParam(':shipping_amount', $data['shipping_amount'] ?? 0);
        $stmt->bindParam(':discount_amount', $data['discount_amount'] ?? 0);
        $stmt->bindParam(':total_amount', $data['total_amount']);
        $stmt->bindParam(':coupon_id', $data['coupon_id']);
        $stmt->bindParam(':coupon_code', $data['coupon_code']);
        $stmt->bindParam(':shipping_method', $data['shipping_method']);
        $stmt->bindParam(':ip_address', $_SERVER['REMOTE_ADDR'] ?? null);
        $stmt->bindParam(':user_agent', $_SERVER['HTTP_USER_AGENT'] ?? null);

        if ($stmt->execute()) {
            return [
                'id' => $this->conn->lastInsertId(),
                'order_number' => $orderNumber
            ];
        }
        
        return false;
    }

    public function addOrderItem($orderId, $item) {
        $query = "INSERT INTO order_items 
                  (order_id, product_id, variant_id, sku, product_name, variant_name,
                   unit_price, quantity, total_price, attributes) 
                  VALUES (:order_id, :product_id, :variant_id, :sku, :product_name, :variant_name,
                          :unit_price, :quantity, :total_price, :attributes)";
        
        $stmt = $this->conn->prepare($query);
        
        $totalPrice = $item['unit_price'] * $item['quantity'];
        
        $stmt->bindParam(':order_id', $orderId);
        $stmt->bindParam(':product_id', $item['product_id']);
        $stmt->bindParam(':variant_id', $item['variant_id']);
        $stmt->bindParam(':sku', $item['sku']);
        $stmt->bindParam(':product_name', $item['product_name']);
        $stmt->bindParam(':variant_name', $item['variant_name']);
        $stmt->bindParam(':unit_price', $item['unit_price']);
        $stmt->bindParam(':quantity', $item['quantity']);
        $stmt->bindParam(':total_price', $totalPrice);
        $stmt->bindParam(':attributes', json_encode($item['attributes'] ?? []));
        
        return $stmt->execute();
    }

    public function getAll($filters = [], $page = 1, $limit = 20) {
        $offset = ($page - 1) * $limit;
        $where = [];
        $params = [];
        
        if (!empty($filters['status'])) {
            $where[] = "order_status = :status";
            $params[':status'] = $filters['status'];
        }
        
        if (!empty($filters['customer_email'])) {
            $where[] = "customer_email = :customer_email";
            $params[':customer_email'] = $filters['customer_email'];
        }
        
        if (!empty($filters['date_from'])) {
            $where[] = "DATE(created_at) >= :date_from";
            $params[':date_from'] = $filters['date_from'];
        }
        
        if (!empty($filters['date_to'])) {
            $where[] = "DATE(created_at) <= :date_to";
            $params[':date_to'] = $filters['date_to'];
        }
        
        $whereClause = !empty($where) ? "WHERE " . implode(' AND ', $where) : "";
        
        $query = "SELECT * FROM " . $this->table . " 
                  $whereClause
                  ORDER BY created_at DESC
                  LIMIT :limit OFFSET :offset";
        
        $stmt = $this->conn->prepare($query);
        
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();
        
        return $stmt->fetchAll();
    }

    public function getById($id) {
        $query = "SELECT o.*, 
                  (SELECT COUNT(*) FROM order_items WHERE order_id = o.id) as item_count,
                  (SELECT SUM(total_price) FROM order_items WHERE order_id = o.id) as items_total
                  FROM " . $this->table . " o 
                  WHERE o.id = :id";
        
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':id', $id);
        $stmt->execute();
        
        $order = $stmt->fetch();
        
        if ($order) {
            $order['items'] = $this->getOrderItems($id);
            $order['payments'] = $this->getOrderPayments($id);
        }
        
        return $order;
    }

    public function getByUserId($userId, $page = 1, $limit = 10) {
        $offset = ($page - 1) * $limit;
        
        $query = "SELECT * FROM " . $this->table . " 
                  WHERE user_id = :user_id 
                  ORDER BY created_at DESC
                  LIMIT :limit OFFSET :offset";
        
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':user_id', $userId);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();
        
        return $stmt->fetchAll();
    }

    private function getOrderItems($orderId) {
        $query = "SELECT oi.*, p.featured_image 
                  FROM order_items oi
                  LEFT JOIN products p ON oi.product_id = p.id
                  WHERE oi.order_id = :order_id";
        
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':order_id', $orderId);
        $stmt->execute();
        
        return $stmt->fetchAll();
    }

    private function getOrderPayments($orderId) {
        $query = "SELECT * FROM payments WHERE order_id = :order_id ORDER BY created_at DESC";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':order_id', $orderId);
        $stmt->execute();
        
        return $stmt->fetchAll();
    }

    public function updateStatus($id, $status) {
        $query = "UPDATE " . $this->table . " SET order_status = :status WHERE id = :id";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':status', $status);
        $stmt->bindParam(':id', $id);
        
        return $stmt->execute();
    }

    public function updatePaymentStatus($id, $status) {
        $query = "UPDATE " . $this->table . " SET payment_status = :status WHERE id = :id";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':status', $status);
        $stmt->bindParam(':id', $id);
        
        return $stmt->execute();
    }

    public function addTracking($id, $trackingNumber) {
        $query = "UPDATE " . $this->table . " SET tracking_number = :tracking_number WHERE id = :id";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':tracking_number', $trackingNumber);
        $stmt->bindParam(':id', $id);
        
        return $stmt->execute();
    }

    public function getStats($period = 'month') {
        $dateFormat = $period === 'day' ? '%Y-%m-%d' : '%Y-%m';
        
        $query = "SELECT 
                  DATE_FORMAT(created_at, '$dateFormat') as period,
                  COUNT(*) as order_count,
                  SUM(total_amount) as revenue,
                  AVG(total_amount) as avg_order_value
                  FROM " . $this->table . " 
                  WHERE order_status NOT IN ('cancelled', 'refunded')
                  AND created_at >= DATE_SUB(NOW(), INTERVAL 1 YEAR)
                  GROUP BY period
                  ORDER BY period DESC";
        
        $stmt = $this->conn->prepare($query);
        $stmt->execute();
        
        return $stmt->fetchAll();
    }
}