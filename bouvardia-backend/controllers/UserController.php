<?php

require_once __DIR__ . '/../models/User.php';

class UserController {
    private $userModel;
    private $db;

    public function __construct($db) {
        $this->db = $db;
        $this->userModel = new User($db);
    }

    public function getAllUsers($request) {
        $page = $request['page'] ?? 1;
        $limit = $request['limit'] ?? 20;
        
        $users = $this->userModel->getAll($page, $limit);
        
        // Get total count
        $query = "SELECT COUNT(*) as total FROM users WHERE is_admin = 0";
        $stmt = $this->db->prepare($query);
        $stmt->execute();
        $total = $stmt->fetch()['total'];
        
        // Remove sensitive data
        foreach ($users as &$user) {
            unset($user['password_hash']);
        }
        
        return [
            'users' => $users,
            'pagination' => [
                'page' => (int)$page,
                'limit' => (int)$limit,
                'total' => (int)$total,
                'pages' => ceil($total / $limit)
            ]
        ];
    }

    public function getUserById($userId) {
        $user = $this->userModel->getById($userId);
        
        if (!$user) {
            http_response_code(404);
            return ['error' => 'User not found'];
        }
        
        // Remove sensitive data
        unset($user['password_hash']);
        
        // Get user's order summary
        $user['order_summary'] = $this->getUserOrderSummary($userId);
        
        return ['user' => $user];
    }

    private function getUserOrderSummary($userId) {
        $query = "SELECT 
                  COUNT(*) as total_orders,
                  SUM(total_amount) as total_spent,
                  MAX(created_at) as last_order_date
                  FROM orders
                  WHERE user_id = :user_id
                  AND order_status NOT IN ('cancelled')";
        
        $stmt = $this->db->prepare($query);
        $stmt->bindParam(':user_id', $userId);
        $stmt->execute();
        
        return $stmt->fetch();
    }

    public function updateUser($userId, $data) {
        $user = $this->userModel->getById($userId);
        
        if (!$user) {
            http_response_code(404);
            return ['error' => 'User not found'];
        }
        
        // Remove fields that shouldn't be updated
        unset($data['id'], $data['uuid'], $data['email'], $data['password_hash'], $data['created_at']);
        
        if ($this->userModel->update($userId, $data)) {
            return ['message' => 'User updated successfully'];
        }
        
        http_response_code(500);
        return ['error' => 'Failed to update user'];
    }

    public function deactivateUser($userId) {
        $user = $this->userModel->getById($userId);
        
        if (!$user) {
            http_response_code(404);
            return ['error' => 'User not found'];
        }
        
        if ($this->userModel->delete($userId)) {
            return ['message' => 'User deactivated successfully'];
        }
        
        http_response_code(500);
        return ['error' => 'Failed to deactivate user'];
    }

    public function activateUser($userId) {
        $query = "UPDATE users SET is_active = 1 WHERE id = :id";
        $stmt = $this->db->prepare($query);
        $stmt->bindParam(':id', $userId);
        
        if ($stmt->execute()) {
            return ['message' => 'User activated successfully'];
        }
        
        http_response_code(500);
        return ['error' => 'Failed to activate user'];
    }

    public function searchUsers($searchTerm) {
        $query = "SELECT id, email, first_name, last_name, phone, created_at 
                  FROM users 
                  WHERE (email LIKE :search OR first_name LIKE :search OR last_name LIKE :search)
                  AND is_admin = 0
                  ORDER BY created_at DESC
                  LIMIT 50";
        
        $stmt = $this->db->prepare($query);
        $searchParam = "%$searchTerm%";
        $stmt->bindParam(':search', $searchParam);
        $stmt->execute();
        
        return ['users' => $stmt->fetchAll()];
    }
}