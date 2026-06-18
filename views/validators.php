<?php

use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Dotenv\Dotenv;

$dotenv = Dotenv::createImmutable(__DIR__ . '/../');
$dotenv->load();

class Validator
{
    const ADMIN_ROLE_ID = 1;
    const PHARMACIEN_ROLE_ID = 2;
    const CAISSIER_ROLE_ID = 3;

    public static function isRole($decoded_jwt, int $role)
    {
        return isset($decoded_jwt->role) && (int)$decoded_jwt->role === $role;
    }

    public static function isAuthenticated($headers)
    {
        $authHeader = $headers['Authorization'] ?? $headers['authorization'] ?? null;

        if (!$authHeader) {
            return ['authenticated' => false, 'jwt' => '', 'error' => 'No token provided', 'data' => null];
        }

        list($jwt) = sscanf($authHeader, 'Bearer %s');
        if (!$jwt) {
            return ['authenticated' => false, 'jwt' => '', 'error' => 'Malformed header', 'data' => null];
        }

        try {
            $decoded_jwt = JWT::decode($jwt, new Key($_ENV['secret_key'], 'HS256'));
            return [
                'authenticated' => true,
                'jwt' => $jwt,
                'error' => null,
                'data' => $decoded_jwt
            ];
        } catch (Exception $e) {
            return [
                'authenticated' => false,
                'jwt' => '',
                'error' => $e->getMessage(),
                'data' => null
            ];
        }
    }
}
