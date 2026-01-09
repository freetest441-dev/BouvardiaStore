<?php

require_once __DIR__ . '/../models/User.php';

class AuthController {
    private $userModel;
    private $db;

    public function __construct($db) {
        $this->db = $db;
        $this->userModel = new User($db);
    }

    public function register($request) {
        // Validate input
        $required = ['email', 'password', 'first_name', 'last_name'];
        foreach ($required as $field) {
            if (empty($request[$field])) {
                http_response_code(400);
                return ['error' => "Missing required field: $field"];
            }
        }

        // Validate email
        if (!filter_var($request['email'], FILTER_VALIDATE_EMAIL)) {
            http_response_code(400);
            return ['error' => 'Invalid email format'];
        }

        // Check if email exists
        $query = "SELECT id FROM users WHERE email = :email";
        $stmt = $this->db->prepare($query);
        $stmt->bindParam(':email', $request['email']);
        $stmt->execute();
        
        if ($stmt->rowCount() > 0) {
            http_response_code(409);
            return ['error' => 'Email already registered'];
        }

        // Hash password
        $hashedPassword = password_hash($request['password'], PASSWORD_DEFAULT);

        $userData = [
            'email' => $request['email'],
            'password_hash' => $hashedPassword,
            'first_name' => $request['first_name'],
            'last_name' => $request['last_name'],
            'phone' => $request['phone'] ?? null,
            'is_admin' => false
        ];

        if ($this->userModel->register($userData)) {
            http_response_code(201);
            return [
                'message' => 'User registered successfully',
                'user' => [
                    'email' => $userData['email'],
                    'first_name' => $userData['first_name'],
                    'last_name' => $userData['last_name']
                ]
            ];
        }

        http_response_code(500);
        return ['error' => 'Failed to register user'];
    }

    public function login($request) {
        if (empty($request['email']) || empty($request['password'])) {
            http_response_code(400);
            return ['error' => 'Email and password are required'];
        }

        $result = $this->userModel->login($request['email'], $request['password']);

        if ($result) {
            return [
                'message' => 'Login successful',
                'user' => $result
            ];
        }

        http_response_code(401);
        return ['error' => 'Invalid email or password'];
    }

    public function getProfile($userId) {
        $user = $this->userModel->getById($userId);
        
        if ($user) {
            unset($user['password_hash']);
            return ['user' => $user];
        }

        http_response_code(404);
        return ['error' => 'User not found'];
    }

    public function updateProfile($userId, $data) {
        // Remove fields that shouldn't be updated
        unset($data['id'], $data['email'], $data['is_admin'], $data['password_hash']);
        
        if ($this->userModel->update($userId, $data)) {
            return ['message' => 'Profile updated successfully'];
        }

        http_response_code(500);
        return ['error' => 'Failed to update profile'];
    }

    public function changePassword($userId, $currentPassword, $newPassword) {
        // Get current user
        $user = $this->userModel->getById($userId);
        
        if (!$user) {
            http_response_code(404);
            return ['error' => 'User not found'];
        }

        // Verify current password
        if (!password_verify($currentPassword, $user['password_hash'])) {
            http_response_code(400);
            return ['error' => 'Current password is incorrect'];
        }

        // Update password
        $newHashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);
        
        if ($this->userModel->update($userId, ['password_hash' => $newHashedPassword])) {
            return ['message' => 'Password changed successfully'];
        }

        http_response_code(500);
        return ['error' => 'Failed to change password'];
    }
}