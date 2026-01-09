<?php

class Payment {
    private $conn;
    private $table = 'payments';

    public function __construct($db) {
        $this->conn = $db;
    }

    public function create($orderId, $data) {
        $transactionId = $data['transaction_id'] ?? 'TXN-' . time() . '-' . rand(1000, 9999);
        
        $query = "INSERT INTO " . $this->table . " 
                  (order_id, payment_method, transaction_id, amount, currency, 
                   status, gateway_response, ip_address) 
                  VALUES (:order_id, :payment_method, :transaction_id, :amount, :currency,
                          :status, :gateway_response, :ip_address)";
        
        $stmt = $this->conn->prepare($query);
        
        $stmt->bindParam(':order_id', $orderId);
        $stmt->bindParam(':payment_method', $data['payment_method']);
        $stmt->bindParam(':transaction_id', $transactionId);
        $stmt->bindParam(':amount', $data['amount']);
        $stmt->bindParam(':currency', $data['currency'] ?? 'USD');
        $stmt->bindParam(':status', $data['status'] ?? 'pending');
        $stmt->bindParam(':gateway_response', json_encode($data['gateway_response'] ?? []));
        $stmt->bindParam(':ip_address', $_SERVER['REMOTE_ADDR'] ?? null);
        
        if ($stmt->execute()) {
            $paymentId = $this->conn->lastInsertId();
            
            // Update order payment status if payment is completed
            if (($data['status'] ?? 'pending') === 'completed') {
                $this->markAsPaid($orderId, $paymentId);
            }
            
            return $paymentId;
        }
        
        return false;
    }

    private function markAsPaid($orderId, $paymentId) {
        // Update payment record
        $query = "UPDATE " . $this->table . " SET 
                  status = 'completed', 
                  paid_at = NOW() 
                  WHERE id = :payment_id";
        
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':payment_id', $paymentId);
        $stmt->execute();
        
        // Update order status
        $order = new Order($this->conn);
        $order->updatePaymentStatus($orderId, 'paid');
        
        // Optionally update order status to processing
        $order->updateStatus($orderId, 'processing');
    }

    public function getByOrderId($orderId) {
        $query = "SELECT * FROM " . $this->table . " WHERE order_id = :order_id ORDER BY created_at DESC";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':order_id', $orderId);
        $stmt->execute();
        
        return $stmt->fetchAll();
    }

    public function processRefund($paymentId, $amount, $reason = '') {
        // Check if payment exists and is completed
        $query = "SELECT * FROM " . $this->table . " WHERE id = :payment_id AND status = 'completed'";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':payment_id', $paymentId);
        $stmt->execute();
        
        $payment = $stmt->fetch();
        
        if (!$payment) {
            return false;
        }
        
        // Create refund record
        $refundData = [
            'order_id' => $payment['order_id'],
            'payment_method' => $payment['payment_method'],
            'transaction_id' => 'REFUND-' . $payment['transaction_id'],
            'amount' => $amount,
            'currency' => $payment['currency'],
            'status' => 'refunded',
            'gateway_response' => ['reason' => $reason]
        ];
        
        return $this->create($payment['order_id'], $refundData);
    }
}