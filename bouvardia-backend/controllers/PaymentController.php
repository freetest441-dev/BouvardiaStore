<?php

require_once __DIR__ . '/../models/Payment.php';
require_once __DIR__ . '/../models/Order.php';

class PaymentController {
    private $paymentModel;
    private $orderModel;
    private $db;

    public function __construct($db) {
        $this->db = $db;
        $this->paymentModel = new Payment($db);
        $this->orderModel = new Order($db);
    }

    public function processPayment($orderId, $request) {
        // Validate order exists
        $order = $this->orderModel->getById($orderId);
        
        if (!$order) {
            http_response_code(404);
            return ['error' => 'Order not found'];
        }

        // Check if order is already paid
        if ($order['payment_status'] === 'paid') {
            http_response_code(400);
            return ['error' => 'Order is already paid'];
        }

        // Validate payment data
        $required = ['payment_method'];
        foreach ($required as $field) {
            if (empty($request[$field])) {
                http_response_code(400);
                return ['error' => "Missing required field: $field"];
            }
        }

        // Validate payment amount matches order total
        if (isset($request['amount']) && $request['amount'] != $order['total_amount']) {
            http_response_code(400);
            return ['error' => 'Payment amount does not match order total'];
        }

        // Process payment based on method
        $paymentResult = $this->processByMethod($orderId, $request, $order['total_amount']);
        
        if ($paymentResult['success']) {
            // Update order payment status
            $this->orderModel->updatePaymentStatus($orderId, 'paid');
            
            // Update order status to processing
            if ($order['order_status'] === 'pending') {
                $this->orderModel->updateStatus($orderId, 'processing');
            }

            return [
                'message' => 'Payment processed successfully',
                'payment' => $paymentResult['data']
            ];
        } else {
            // Update order payment status to failed
            $this->orderModel->updatePaymentStatus($orderId, 'failed');
            
            http_response_code(400);
            return ['error' => 'Payment failed: ' . $paymentResult['error']];
        }
    }

    private function processByMethod($orderId, $paymentData, $amount) {
        $method = $paymentData['payment_method'];
        
        switch ($method) {
            case 'credit_card':
                return $this->processCreditCard($orderId, $paymentData, $amount);
                
            case 'paypal':
                return $this->processPayPal($orderId, $paymentData, $amount);
                
            case 'bank_transfer':
                return $this->processBankTransfer($orderId, $paymentData, $amount);
                
            case 'cash_on_delivery':
                return $this->processCashOnDelivery($orderId, $paymentData, $amount);
                
            default:
                return [
                    'success' => false,
                    'error' => 'Unsupported payment method'
                ];
        }
    }

    private function processCreditCard($orderId, $paymentData, $amount) {
        // Validate credit card data
        $required = ['card_number', 'card_holder', 'expiry_month', 'expiry_year', 'cvv'];
        foreach ($required as $field) {
            if (empty($paymentData[$field])) {
                return [
                    'success' => false,
                    'error' => "Missing credit card field: $field"
                ];
            }
        }

        // In production, use a payment gateway like Stripe, Square, etc.
        // This is a simulation for demo purposes
        
        // Simulate card validation
        $cardNumber = str_replace(' ', '', $paymentData['card_number']);
        if (!preg_match('/^[0-9]{16}$/', $cardNumber)) {
            return [
                'success' => false,
                'error' => 'Invalid card number'
            ];
        }

        // Check expiry
        $currentYear = date('Y');
        $currentMonth = date('m');
        
        if ($paymentData['expiry_year'] < $currentYear || 
            ($paymentData['expiry_year'] == $currentYear && $paymentData['expiry_month'] < $currentMonth)) {
            return [
                'success' => false,
                'error' => 'Card has expired'
            ];
        }

        // Simulate payment processing
        // In reality, this would call a payment gateway API
        $transactionId = 'CC-' . time() . '-' . rand(1000, 9999);
        
        $paymentResult = [
            'payment_method' => 'credit_card',
            'transaction_id' => $transactionId,
            'amount' => $amount,
            'status' => 'completed',
            'gateway_response' => [
                'auth_code' => 'AUTH' . rand(100000, 999999),
                'transaction_type' => 'sale',
                'card_last4' => substr($cardNumber, -4),
                'card_brand' => $this->detectCardBrand($cardNumber)
            ]
        ];

        // Create payment record
        $paymentId = $this->paymentModel->create($orderId, $paymentResult);
        
        return [
            'success' => true,
            'data' => array_merge($paymentResult, ['payment_id' => $paymentId])
        ];
    }

    private function detectCardBrand($cardNumber) {
        $firstDigit = substr($cardNumber, 0, 1);
        $firstTwoDigits = substr($cardNumber, 0, 2);
        
        if ($firstDigit == '4') return 'visa';
        if ($firstTwoDigits >= '51' && $firstTwoDigits <= '55') return 'mastercard';
        if ($firstTwoDigits == '34' || $firstTwoDigits == '37') return 'amex';
        if ($firstTwoDigits >= '60' && $firstTwoDigits <= '65') return 'discover';
        
        return 'unknown';
    }

    private function processPayPal($orderId, $paymentData, $amount) {
        // Validate PayPal data
        if (empty($paymentData['paypal_token'])) {
            return [
                'success' => false,
                'error' => 'PayPal token is required'
            ];
        }

        // In production, this would call PayPal API
        // Simulate PayPal processing
        $transactionId = 'PP-' . time() . '-' . rand(1000, 9999);
        
        $paymentResult = [
            'payment_method' => 'paypal',
            'transaction_id' => $transactionId,
            'amount' => $amount,
            'status' => 'completed',
            'gateway_response' => [
                'paypal_transaction_id' => $transactionId,
                'payer_email' => $paymentData['payer_email'] ?? 'customer@example.com',
                'payer_id' => 'PAYER' . rand(100000, 999999)
            ]
        ];

        $paymentId = $this->paymentModel->create($orderId, $paymentResult);
        
        return [
            'success' => true,
            'data' => array_merge($paymentResult, ['payment_id' => $paymentId])
        ];
    }

    private function processBankTransfer($orderId, $paymentData, $amount) {
        // Bank transfer doesn't process immediately
        $transactionId = 'BT-' . time() . '-' . rand(1000, 9999);
        
        $paymentResult = [
            'payment_method' => 'bank_transfer',
            'transaction_id' => $transactionId,
            'amount' => $amount,
            'status' => 'pending',
            'gateway_response' => [
                'reference' => 'REF' . rand(100000, 999999),
                'instructions' => 'Please transfer the amount to Bank Account: XXX-XXXX-XXXX'
            ]
        ];

        $paymentId = $this->paymentModel->create($orderId, $paymentResult);
        
        return [
            'success' => true,
            'data' => array_merge($paymentResult, ['payment_id' => $paymentId])
        ];
    }

    private function processCashOnDelivery($orderId, $paymentData, $amount) {
        // Cash on delivery - mark as pending
        $transactionId = 'COD-' . time() . '-' . rand(1000, 9999);
        
        $paymentResult = [
            'payment_method' => 'cash_on_delivery',
            'transaction_id' => $transactionId,
            'amount' => $amount,
            'status' => 'pending',
            'gateway_response' => [
                'notes' => 'Payment to be collected on delivery'
            ]
        ];

        $paymentId = $this->paymentModel->create($orderId, $paymentResult);
        
        return [
            'success' => true,
            'data' => array_merge($paymentResult, ['payment_id' => $paymentId])
        ];
    }

    public function confirmBankTransfer($paymentId, $request) {
        // Get payment
        $payment = $this->getPaymentById($paymentId);
        
        if (!$payment) {
            http_response_code(404);
            return ['error' => 'Payment not found'];
        }

        if ($payment['payment_method'] !== 'bank_transfer') {
            http_response_code(400);
            return ['error' => 'Only bank transfer payments can be confirmed'];
        }

        if ($payment['status'] !== 'pending') {
            http_response_code(400);
            return ['error' => 'Payment is not pending'];
        }

        // Update payment status
        $query = "UPDATE payments SET 
                  status = 'completed',
                  paid_at = NOW(),
                  gateway_response = JSON_MERGE_PATCH(gateway_response, :confirmation_data)
                  WHERE id = :payment_id";
        
        $stmt = $this->db->prepare($query);
        
        $confirmationData = json_encode([
            'confirmed_by' => $request['confirmed_by'] ?? 'admin',
            'confirmation_date' => date('Y-m-d H:i:s'),
            'reference_number' => $request['reference_number'] ?? ''
        ]);
        
        $stmt->bindParam(':confirmation_data', $confirmationData);
        $stmt->bindParam(':payment_id', $paymentId);
        
        if ($stmt->execute()) {
            // Update order payment status
            $this->orderModel->updatePaymentStatus($payment['order_id'], 'paid');
            
            return ['message' => 'Bank transfer confirmed successfully'];
        }

        http_response_code(500);
        return ['error' => 'Failed to confirm bank transfer'];
    }

    public function getPaymentById($paymentId) {
        $query = "SELECT * FROM payments WHERE id = :payment_id";
        $stmt = $this->db->prepare($query);
        $stmt->bindParam(':payment_id', $paymentId);
        $stmt->execute();
        
        return $stmt->fetch();
    }

    public function getPaymentsByOrder($orderId) {
        $payments = $this->paymentModel->getByOrderId($orderId);
        
        return ['payments' => $payments];
    }

    public function getAllPayments($request) {
        $page = $request['page'] ?? 1;
        $limit = $request['limit'] ?? 20;
        $offset = ($page - 1) * $limit;
        
        $where = [];
        $params = [];
        
        if (!empty($request['status'])) {
            $where[] = "status = :status";
            $params[':status'] = $request['status'];
        }
        
        if (!empty($request['payment_method'])) {
            $where[] = "payment_method = :payment_method";
            $params[':payment_method'] = $request['payment_method'];
        }
        
        if (!empty($request['date_from'])) {
            $where[] = "DATE(created_at) >= :date_from";
            $params[':date_from'] = $request['date_from'];
        }
        
        if (!empty($request['date_to'])) {
            $where[] = "DATE(created_at) <= :date_to";
            $params[':date_to'] = $request['date_to'];
        }
        
        $whereClause = !empty($where) ? "WHERE " . implode(' AND ', $where) : "";
        
        $query = "SELECT p.*, o.order_number, o.customer_email 
                  FROM payments p
                  LEFT JOIN orders o ON p.order_id = o.id
                  $whereClause
                  ORDER BY p.created_at DESC
                  LIMIT :limit OFFSET :offset";
        
        $stmt = $this->db->prepare($query);
        
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();
        
        $payments = $stmt->fetchAll();
        
        // Get total count
        $totalQuery = "SELECT COUNT(*) as total FROM payments p $whereClause";
        $totalStmt = $this->db->prepare($totalQuery);
        
        foreach ($params as $key => $value) {
            $totalStmt->bindValue($key, $value);
        }
        
        $totalStmt->execute();
        $total = $totalStmt->fetch()['total'];

        return [
            'payments' => $payments,
            'pagination' => [
                'page' => (int)$page,
                'limit' => (int)$limit,
                'total' => (int)$total,
                'pages' => ceil($total / $limit)
            ]
        ];
    }

    public function refundPayment($paymentId, $request) {
        $payment = $this->getPaymentById($paymentId);
        
        if (!$payment) {
            http_response_code(404);
            return ['error' => 'Payment not found'];
        }

        if ($payment['status'] !== 'completed') {
            http_response_code(400);
            return ['error' => 'Only completed payments can be refunded'];
        }

        $amount = $request['amount'] ?? $payment['amount'];
        $reason = $request['reason'] ?? '';
        
        if ($amount > $payment['amount']) {
            http_response_code(400);
            return ['error' => 'Refund amount cannot exceed original payment'];
        }

        // Process refund based on payment method
        $refundResult = $this->processRefund($payment, $amount, $reason);
        
        if ($refundResult['success']) {
            return [
                'message' => 'Refund processed successfully',
                'refund' => $refundResult['data']
            ];
        } else {
            http_response_code(400);
            return ['error' => 'Refund failed: ' . $refundResult['error']];
        }
    }

    private function processRefund($payment, $amount, $reason) {
        // Create refund payment record
        $refundData = [
            'payment_method' => $payment['payment_method'],
            'transaction_id' => 'REFUND-' . $payment['transaction_id'],
            'amount' => $amount,
            'status' => 'refunded',
            'gateway_response' => [
                'original_transaction_id' => $payment['transaction_id'],
                'refund_reason' => $reason,
                'refund_date' => date('Y-m-d H:i:s')
            ]
        ];

        $refundId = $this->paymentModel->create($payment['order_id'], $refundData);
        
        if ($refundId) {
            // Update original payment if full refund
            if ($amount == $payment['amount']) {
                $query = "UPDATE payments SET 
                          status = 'refunded',
                          gateway_response = JSON_MERGE_PATCH(gateway_response, :refund_info)
                          WHERE id = :payment_id";
                
                $stmt = $this->db->prepare($query);
                
                $refundInfo = json_encode([
                    'fully_refunded' => true,
                    'refund_id' => $refundId,
                    'refund_date' => date('Y-m-d H:i:s')
                ]);
                
                $stmt->bindParam(':refund_info', $refundInfo);
                $stmt->bindParam(':payment_id', $payment['id']);
                $stmt->execute();
            }
            
            return [
                'success' => true,
                'data' => array_merge($refundData, ['refund_id' => $refundId])
            ];
        }
        
        return [
            'success' => false,
            'error' => 'Failed to create refund record'
        ];
    }

    public function getPaymentStats($period = 'month') {
        $dateFormat = $period === 'day' ? '%Y-%m-%d' : '%Y-%m';
        
        $query = "SELECT 
                  DATE_FORMAT(created_at, '$dateFormat') as period,
                  payment_method,
                  COUNT(*) as transaction_count,
                  SUM(amount) as total_amount,
                  SUM(CASE WHEN status = 'completed' THEN amount ELSE 0 END) as completed_amount,
                  SUM(CASE WHEN status = 'refunded' THEN amount ELSE 0 END) as refunded_amount
                  FROM payments
                  WHERE created_at >= DATE_SUB(NOW(), INTERVAL 1 YEAR)
                  GROUP BY period, payment_method
                  ORDER BY period DESC, total_amount DESC";
        
        $stmt = $this->db->prepare($query);
        $stmt->execute();
        
        $stats = $stmt->fetchAll();
        
        // Calculate totals
        $totals = [
            'total_transactions' => 0,
            'total_amount' => 0,
            'completed_amount' => 0,
            'refunded_amount' => 0
        ];
        
        foreach ($stats as $stat) {
            $totals['total_transactions'] += $stat['transaction_count'];
            $totals['total_amount'] += $stat['total_amount'];
            $totals['completed_amount'] += $stat['completed_amount'];
            $totals['refunded_amount'] += $stat['refunded_amount'];
        }
        
        return [
            'period' => $period,
            'stats' => $stats,
            'totals' => $totals
        ];
    }
}