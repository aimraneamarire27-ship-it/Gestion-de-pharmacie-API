<?php
include __DIR__ . '/../../vendor/autoload.php';

use Dotenv\Dotenv;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;

$dotenv = Dotenv::createImmutable(__DIR__ . '/../../');
$dotenv->load();



class Auth
{
    public static function login($PDO)
    {
        $user_request = json_decode(file_get_contents('php://input'), true) ?? $_POST;

        $username = $user_request['username'] ?? null;
        $password = $user_request['password'] ?? null;

        if ($username && $password) {
            $user = $PDO->prepare('SELECT * FROM personne WHERE user = :user');
            $user->execute(['user' => $username]);
            $data = $user->fetch(PDO::FETCH_ASSOC);

            if ($data && password_verify($password, $data['mot_pass'])) {
                $exp = time() + 86400;
                $payload = [
                    'exp'  => $exp,
                    'user' => $data['user'],
                    'role' => (int)$data['role']
                ];
                $jwt = JWT::encode($payload, $_ENV['secret_key'], 'HS256');
                http_response_code(200);
                return json_encode(['token' => $jwt]);
            }

            http_response_code(401);
            return json_encode(['message' => 'Invalid username or password']);
        }

        http_response_code(400);
        return json_encode(['message' => 'Credentials not provided']);
    }

    public static function createAccount($PDO)
    {
        $headers = getallheaders();
        $authentication = Validator::isAuthenticated($headers);

        if (!$authentication['authenticated']) {
            http_response_code(401);
            return json_encode(["message" => "Access denied. Token missing."]);
        }

        if (!Validator::isRole($authentication['data'], Validator::ADMIN_ROLE_ID)) {
            http_response_code(403);
            return json_encode(["message" => "Forbidden. Only admins can create accounts."]);
        }

        $new_user_data = json_decode(file_get_contents('php://input'), true) ?? $_POST;

        $new_user_name = $new_user_data['username'] ?? null;
        $new_nom       = $new_user_data['nom'] ?? null;
        $new_prenom    = $new_user_data['prenom'] ?? null;
        $new_email     = $new_user_data['email'] ?? null;
        $new_password  = $new_user_data['password'] ?? null;
        $new_role      = isset($new_user_data['role']) ? (int)$new_user_data['role'] : null;

        if (!$new_user_name || !$new_nom || !$new_prenom || !$new_email || !$new_password || !$new_role) {
            http_response_code(400);
            return json_encode(["message" => "Missing required fields"]);
        }

        $new_profile = isset($_FILES['profile']) ? fileHandler::profileImageHandle($_FILES['profile']) : null;

        try {
            $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);

            $stmt = $PDO->prepare("
                INSERT INTO personne (user, nom, prenom, profile, email, mot_pass, role) 
                VALUES (:user, :nom, :prenom, :profile, :email, :mot_pass, :role)
            ");

            $stmt->execute([
                'user'     => $new_user_name,
                'nom'      => $new_nom,
                'prenom'   => $new_prenom,
                'profile'  => $new_profile,
                'email'    => $new_email,
                'mot_pass' => $hashed_password,
                'role'     => $new_role
            ]);

            http_response_code(201);
            return json_encode(["message" => "Account created successfully"]);
        } catch (PDOException $e) {
            http_response_code(409);
            return json_encode(["message" => "Username or Email already exists"]);
        }
    }

    public static function getUserDataMe($PDO)
    {
        $headers = getallheaders();
        $authentication = Validator::isAuthenticated($headers);

        if (!$authentication['authenticated']) {
            http_response_code(401);
            return json_encode(["message" => "Access denied. Token missing."]);
        }

        $username = $authentication['data']->user;

        try {
            $stmt = $PDO->prepare('SELECT user, nom, prenom, profile, email, role FROM personne WHERE user = :user');
            $stmt->execute(['user' => $username]);
            $userData = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($userData) {
                $userData['role'] = (int)$userData['role'];
            }

            http_response_code(200);
            return json_encode($userData);
        } catch (PDOException $e) {
            http_response_code(500);
            return json_encode(['message' => 'Something went wrong']);
        }
    }

    public static function getAllUsers($PDO)
    {
        $headers = getallheaders();
        $authentication = Validator::isAuthenticated($headers);

        if (!$authentication['authenticated']) {
            http_response_code(401);
            return json_encode(["message" => "Access denied. Token missing."]);
        }

        if (!Validator::isRole($authentication['data'], Validator::ADMIN_ROLE_ID)) {
            http_response_code(403);
            return json_encode(["message" => "Access denied. Admin Only."]);
        }

        try {
            $stmt = $PDO->prepare('SELECT user, nom, prenom, profile, email, role FROM personne');
            $stmt->execute();
            $users = $stmt->fetchAll(PDO::FETCH_ASSOC);

            http_response_code(200);
            return json_encode($users);
        } catch (PDOException $e) {
            http_response_code(500);
            return json_encode(['message' => 'Something went wrong']);
        }
    }

    public static function ModifyUserData($PDO, $user)
    {
        $headers = getallheaders();
        $authentication = Validator::isAuthenticated($headers);

        if (!$authentication['authenticated']) {
            http_response_code(401);
            return json_encode(["message" => "Access denied. Token missing."]);
        }

        if (!Validator::isRole($authentication['data'], Validator::ADMIN_ROLE_ID)) {
            http_response_code(403);
            return json_encode(['message' => "Access denied. Admin only."]);
        }

        return self::executeProfileUpdate($PDO, $user);
    }

    public static function ModifyUserDataMe($PDO)
    {
        $headers = getallheaders();
        $authentication = Validator::isAuthenticated($headers);

        if (!$authentication['authenticated']) {
            http_response_code(401);
            return json_encode(["message" => "Access denied. Token missing."]);
        }

        $user = $authentication['data']->user;
        return self::executeProfileUpdate($PDO, $user);
    }

    private static function executeProfileUpdate($PDO, $targetUser)
    {
        $json_request = json_decode(file_get_contents('php://input'), true);
        $modification = [];

        if (isset($json_request['username'])) {
            $modification['user'] = $json_request['username'];
        }
        if (isset($json_request['nom'])) {
            $modification['nom'] = $json_request['nom'];
        }
        if (isset($json_request['prenom'])) {
            $modification['prenom'] = $json_request['prenom'];
        }
        if (isset($json_request['email'])) {
            $modification['email'] = $json_request['email'];
        }
        if (isset($json_request['role'])) {
            $modification['role'] = (int)$json_request['role'];
        }
        if (isset($json_request['password'])) {
            $modification['mot_pass'] = password_hash($json_request['password'], PASSWORD_DEFAULT);
        }

        if (isset($_FILES['profile'])) {
            $imagePath = fileHandler::profileImageHandle($_FILES['profile']);
            if ($imagePath !== null) {
                $modification['profile'] = $imagePath;
            }
        }

        if (empty($modification)) {
            http_response_code(400);
            return json_encode(['message' => 'No valid fields provided for update']);
        }

        try {
            $fieldsToSet = [];
            foreach ($modification as $column => $value) {
                $fieldsToSet[] = "$column = :$column";
            }

            $sql = "UPDATE personne SET " . implode(', ', $fieldsToSet) . " WHERE user = :modifieduser";
            $stmt = $PDO->prepare($sql);

            $modification['modifieduser'] = $targetUser;
            $stmt->execute($modification);

            http_response_code(200);
            return json_encode(['message' => 'Profile updated successfully']);
        } catch (PDOException $e) {
            http_response_code(500);
            return json_encode(['message' => 'Database error']);
        }
    }
}
