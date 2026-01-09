<?php

use Firebase\JWT\JWT;
use Firebase\JWT\Key;

class JWTUtil {
    private static $secret;
    private static $algorithm = 'HS256';

    public static function init() {
        self::$secret = getenv('JWT_SECRET') ?: 'your_default_secret';
    }

    public static function generateToken($userId, $isAdmin = false) {
        $payload = [
            'iat' => time(),
            'exp' => time() + (int)(getenv('JWT_EXPIRE') ?: 86400),
            'userId' => $userId,
            'isAdmin' => $isAdmin
        ];

        return JWT::encode($payload, self::$secret, self::$algorithm);
    }

    public static function validateToken($token) {
        try {
            $decoded = JWT::decode($token, new Key(self::$secret, self::$algorithm));
            return (array) $decoded;
        } catch (Exception $e) {
            return null;
        }
    }

    public static function getUserIdFromToken($token) {
        $data = self::validateToken($token);
        return $data ? $data['userId'] : null;
    }

    public static function isAdminFromToken($token) {
        $data = self::validateToken($token);
        return $data ? $data['isAdmin'] : false;
    }
}

JWTUtil::init();