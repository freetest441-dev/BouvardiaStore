<?php

class Report {
    private $conn;

    public function __construct($db) {
        $this->conn = $db;
    }

    public function getSalesReport($startDate, $endDate) {
        $query = "SELECT 
                  DATE(o.created_at) as date,
                  COUNT(DISTINCT o.id) as order_count,
                  COUNT(DISTINCT o.customer_email) as customer_count,
                  SUM(o.total_amount) as total_revenue,
                  AVG(o.total_amount) as avg_order_value,
                  SUM(oi.quantity) as total_items_sold
                  FROM orders o
                  LEFT JOIN order_items oi ON o.id = oi.order_id
                  WHERE o.order_status NOT IN ('cancelled', 'refunded')
                  AND DATE(o.created_at) BETWEEN :start_date AND :end_date
                  GROUP BY DATE(o.created_at)
                  ORDER BY date DESC";
        
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':start_date', $startDate);
        $stmt->bindParam(':end_date', $endDate);
        $stmt->execute();
        
        return $stmt->fetchAll();
    }

    public function getProductPerformance($startDate, $endDate, $limit = 10) {
        $query = "SELECT 
                  p.id,
                  p.name,
                  p.sku,
                  SUM(oi.quantity) as units_sold,
                  SUM(oi.total_price) as revenue,
                  AVG(oi.unit_price) as avg_price,
                  COUNT(DISTINCT o.id) as order_count
                  FROM products p
                  JOIN order_items oi ON p.id = oi.product_id
                  JOIN orders o ON oi.order_id = o.id
                  WHERE o.order_status NOT IN ('cancelled', 'refunded')
                  AND DATE(o.created_at) BETWEEN :start_date AND :end_date
                  GROUP BY p.id, p.name, p.sku
                  ORDER BY revenue DESC
                  LIMIT :limit";
        
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':start_date', $startDate);
        $stmt->bindParam(':end_date', $endDate);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        
        return $stmt->fetchAll();
    }

    public function getCustomerReport($startDate, $endDate) {
        $query = "SELECT 
                  o.customer_email,
                  CONCAT(o.customer_first_name, ' ', o.customer_last_name) as customer_name,
                  COUNT(DISTINCT o.id) as order_count,
                  SUM(o.total_amount) as total_spent,
                  MAX(o.created_at) as last_order_date,
                  AVG(o.total_amount) as avg_order_value
                  FROM orders o
                  WHERE o.order_status NOT IN ('cancelled', 'refunded')
                  AND DATE(o.created_at) BETWEEN :start_date AND :end_date
                  GROUP BY o.customer_email, o.customer_first_name, o.customer_last_name
                  ORDER BY total_spent DESC";
        
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':start_date', $startDate);
        $stmt->bindParam(':end_date', $endDate);
        $stmt->execute();
        
        return $stmt->fetchAll();
    }

    public function getInventoryReport() {
        $query = "SELECT 
                  p.name,
                  p.sku,
                  i.stock_quantity,
                  i.is_in_stock,
                  COALESCE(SUM(oi.quantity), 0) as units_sold_last_30_days
                  FROM products p
                  LEFT JOIN inventory i ON p.id = i.product_id
                  LEFT JOIN order_items oi ON p.id = oi.product_id
                  LEFT JOIN orders o ON oi.order_id = o.id 
                  AND o.order_status NOT IN ('cancelled', 'refunded')
                  AND o.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
                  WHERE p.is_active = 1
                  GROUP BY p.id, p.name, p.sku, i.stock_quantity, i.is_in_stock
                  ORDER BY i.stock_quantity ASC";
        
        $stmt = $this->conn->prepare($query);
        $stmt->execute();
        
        return $stmt->fetchAll();
    }

    public function getDashboardStats() {
        $stats = [];
        
        // Total orders
        $query = "SELECT 
                  COUNT(*) as total_orders,
                  SUM(CASE WHEN order_status = 'pending' THEN 1 ELSE 0 END) as pending_orders,
                  SUM(CASE WHEN order_status = 'processing' THEN 1 ELSE 0 END) as processing_orders,
                  SUM(CASE WHEN order_status = 'shipped' THEN 1 ELSE 0 END) as shipped_orders,
                  SUM(CASE WHEN payment_status = 'paid' THEN 1 ELSE 0 END) as paid_orders
                  FROM orders
                  WHERE DATE(created_at) = CURDATE()";
        
        $stmt = $this->conn->prepare($query);
        $stmt->execute();
        $stats['orders_today'] = $stmt->fetch();
        
        // Revenue
        $query = "SELECT 
                  SUM(total_amount) as total_revenue,
                  COUNT(DISTINCT customer_email) as unique_customers
                  FROM orders
                  WHERE order_status NOT IN ('cancelled', 'refunded')
                  AND DATE(created_at) = CURDATE()";
        
        $stmt = $this->conn->prepare($query);
        $stmt->execute();
        $stats['revenue_today'] = $stmt->fetch();
        
        // Low stock products
        $query = "SELECT COUNT(*) as low_stock_count
                  FROM inventory
                  WHERE stock_quantity <= low_stock_threshold
                  AND is_in_stock = 1";
        
        $stmt = $this->conn->prepare($query);
        $stmt->execute();
        $stats['low_stock'] = $stmt->fetch();
        
        // Recent orders
        $query = "SELECT 
                  o.id,
                  o.order_number,
                  o.customer_email,
                  CONCAT(o.customer_first_name, ' ', o.customer_last_name) as customer_name,
                  o.total_amount,
                  o.order_status,
                  o.created_at
                  FROM orders o
                  ORDER BY o.created_at DESC
                  LIMIT 10";
        
        $stmt = $this->conn->prepare($query);
        $stmt->execute();
        $stats['recent_orders'] = $stmt->fetchAll();
        
        return $stats;
    }
}