<?php

require_once __DIR__ . '/../validators.php';
require_once __DIR__ . '/../handlers.php';
class Product
{
    public static function retreiveAllProducts($PDO)
    {
        $headers = getallheaders();
        $authentication  = Validator::isAuthenticated($headers);

        if (!$authentication['authenticated']) {
            http_response_code(401);
            return json_encode(['message' => 'not authorized']);
        }


        $request_data = json_decode(file_get_contents('php://input'), true) ?? $_GET;

        $limit = 20;
        $page = isset($request_data['page']) ? (int)$request_data['page'] : 1;

        if ($page < 1) {
            $page = 1;
        }
        try {
            $stmt_total = $PDO->query(
                "SELECT COUNT(*) FROM produit p INNER JOIN categorie c ON c.id = p.categorie"
            );
            $count = $stmt_total->fetchColumn();

            $total_pages = max(1, ceil($count / $limit));

            if ($page > $total_pages) {
                http_response_code(400);
                return json_encode(['message' => 'Page not available']);
            }
            $offset = ($page - 1) * $limit;

            $stmt = $PDO->prepare(
                'SELECT 
                    p.id AS product_id, 
                    p.nom AS product_name, 
                    p.prix AS price, 
                    p.quantite AS stock_quantity, 
                    p.image AS product_image, 
                    p.expiration, 
                    p.ordonnance_requise,
                    c.id AS category_id,
                    c.nom AS category_name
                FROM produit p 
                INNER JOIN categorie c ON c.id = p.categorie
                LIMIT :limit OFFSET :offset'
            );
            $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
            $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
            $stmt->execute();
            $data = $stmt->fetchAll(PDO::FETCH_ASSOC);

            http_response_code(200);
            return json_encode([
                'data' => $data,
                'page' => $page,
                'total_pages' => $total_pages
            ]);
        } catch (PDOException $e) {
            http_response_code(500);
            return json_encode(['message' => 'Database error encountered']);
        }
    }

    public static function retreiveProduct($PDO, int $id)
    {
        $headers = getallheaders();
        $authentication  = Validator::isAuthenticated($headers);

        if (!$authentication['authenticated']) {
            http_response_code(401);
            return json_encode(['message' => 'not authorized']);
        }

        try {
            $stmt = $PDO->prepare(
                'SELECT
                    p.id AS product_id, 
                    p.nom AS product_name, 
                    p.prix AS price, 
                    p.quantite AS stock_quantity, 
                    p.image AS product_image, 
                    p.expiration, 
                    p.ordonnance_requise,
                    c.id AS category_id,
                    c.nom AS category_name
                FROM produit p 
                INNER JOIN categorie c ON c.id = p.categorie
                where p.id=:id'
            );
            $stmt->bindValue(':id', $id, PDO::PARAM_INT);
            $stmt->execute();

            $data = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$data) {
                http_response_code(404);
                return json_encode(['message' => 'Product not found']);
            }

            http_response_code(200);
            return json_encode($data);
        } catch (PDOException $e) {
            http_response_code(500);
            return json_encode(['message' => 'Database error encountered']);
        }
    }

    public static function addProduct($PDO)
    {
        $headers = getallheaders();
        $authentication = Validator::isAuthenticated($headers);

        if (!$authentication['authenticated']) {
            http_response_code(401);
            return json_encode(['message' => 'not authenticated']);
        }

        $decoded_jwt = $authentication['data'];
        $isAuthorized = Validator::isRole($decoded_jwt, Validator::ADMIN_ROLE_ID) ||  Validator::isRole($decoded_jwt, Validator::PHARMACIEN_ROLE_ID);

        if (!$isAuthorized) {
            http_response_code(403);
            return json_encode(['message' => 'not authorized']);
        }

        $request_data = json_decode(file_get_contents('php://input'), true) ?? $_POST;

        $product_name = isset($request_data['name']) ? $request_data['name'] : null;
        $product_price = isset($request_data['price']) ? $request_data['price'] : null;
        $product_quantity = isset($request_data['quantity']) ? $request_data['quantity'] : null;
        $product_image = isset($_FILES['image']) ? fileHandler::productImageHandle($_FILES['image']) : null;
        $product_expiration = isset($request_data['expiration']) ? $request_data['expiration'] : null;
        $product_ordonnance_requise = isset($request_data['ordonnance_requise']) ? $request_data['ordonnance_requise'] : null;
        $product_categorie = isset($request_data['categorie']) ? $request_data['categorie'] : null;

        if (!$product_name || $product_price === null || $product_quantity === null || !$product_categorie) {
            http_response_code(400);
            return json_encode(['message' => 'Missing required fields: name, price, quantity, categorie']);
        }

        try {
            $stmt = $PDO->prepare('insert into produit(nom,prix,quantite,image,expiration,ordonnance_requise,categorie) 
        values (:nom , :prix , :quantity , :image , :expiration , :ordonnance_requise , :categorie)');

            $stmt->bindValue(':nom', $product_name, PDO::PARAM_STR);

            $stmt->bindValue(':prix', $product_price, PDO::PARAM_STR);

            $stmt->bindValue(':quantity', (int)$product_quantity, PDO::PARAM_INT);

            $stmt->bindValue(
                ':image',
                $product_image,
                $product_image === null ? PDO::PARAM_NULL : PDO::PARAM_STR
            );

            $stmt->bindValue(
                ':expiration',
                $product_expiration,
                $product_expiration === null ? PDO::PARAM_NULL : PDO::PARAM_STR
            );

            $stmt->bindValue(
                ':ordonnance_requise',
                $product_ordonnance_requise !== null ? (int)$product_ordonnance_requise : 0,
                PDO::PARAM_INT
            );

            $stmt->bindValue(
                ':categorie',
                $product_categorie !== null ? (int)$product_categorie : null,
                $product_categorie === null ? PDO::PARAM_NULL : PDO::PARAM_INT
            );

            $stmt->execute();

            http_response_code(201);
            return json_encode(['message' => 'product created']);
        } catch (PDOException $e) {
            http_response_code(400);
            return json_encode(['message' => 'Error']);
        }
    }

    public static function modifyProduct($PDO, int $id)
    {
        $headers = getallheaders();
        $authentication = Validator::isAuthenticated($headers);

        if (!$authentication['authenticated']) {
            http_response_code(401);
            return json_encode(['message' => 'not authenticated']);
        }

        $decoded_jwt = $authentication['data'];
        $isAuthorized = Validator::isRole($decoded_jwt, Validator::ADMIN_ROLE_ID) ||  Validator::isRole($decoded_jwt, Validator::PHARMACIEN_ROLE_ID);

        if (!$isAuthorized) {
            http_response_code(403);
            return json_encode(['message' => 'not authorized']);
        }

        $request_data = json_decode(file_get_contents('php://input'), true) ?? $_POST;
        if (empty($request_data)) {
            http_response_code(400);
            return json_encode(['message' => 'No fields provided for update']);
        }

        $allowed_fields = [
            'name'               => ['col' => 'nom', 'type' => PDO::PARAM_STR],
            'price'              => ['col' => 'prix', 'type' => PDO::PARAM_STR],
            'quantity'           => ['col' => 'quantite', 'type' => PDO::PARAM_INT],
            'image'              => ['col' => 'image', 'type' => PDO::PARAM_STR],
            'expiration'         => ['col' => 'expiration', 'type' => PDO::PARAM_STR],
            'ordonnance_requise' => ['col' => 'ordonnance_requise', 'type' => PDO::PARAM_INT],
            'categorie'          => ['col' => 'categorie', 'type' => PDO::PARAM_INT]
        ];

        $update_parts = [];
        $fields_to_bind = [];

        foreach ($request_data as $key => $value) {
            if (array_key_exists($key, $allowed_fields)) {
                $db_col = $allowed_fields[$key]['col'];
                $update_parts[] = "{$db_col} = :{$db_col}";
                $fields_to_bind[$db_col] = [
                    'value' => $value,
                    'type'  => $allowed_fields[$key]['type']
                ];
            }
        }

        if (empty($update_parts)) {
            http_response_code(400);
            return json_encode(['message' => 'No valid fields provided for update']);
        }

        try {
            $sql = 'UPDATE produit SET ' . implode(', ', $update_parts) . ' WHERE id = :id';
            $stmt = $PDO->prepare($sql);

            $stmt->bindValue(':id', $id, PDO::PARAM_INT);

            foreach ($fields_to_bind as $column => $meta) {
                $val = $meta['value'];
                $type = $meta['type'];

                if ($val === null) {
                    $stmt->bindValue(":{$column}", null, PDO::PARAM_NULL);
                } else {
                    if ($type === PDO::PARAM_INT) $val = (int)$val;
                    $stmt->bindValue(":{$column}", $val, $type);
                }
            }

            $stmt->execute();

            if ($stmt->rowCount() === 0) {
                $check = $PDO->prepare('SELECT id FROM produit WHERE id = :id');
                $check->execute(['id' => $id]);
                if (!$check->fetch()) {
                    http_response_code(404);
                    return json_encode(['message' => 'Product not found']);
                }
            }

            http_response_code(200);
            return json_encode(['message' => 'Product updated']);
        } catch (PDOException $e) {
            http_response_code(500);
            return json_encode(['message' => 'Database error encountered: ' . $e->getMessage()]);
        }
    }

    public static function deleteProduct($PDO, int $id)
    {
        $headers = getallheaders();
        $authentication = Validator::isAuthenticated($headers);

        if (!$authentication['authenticated']) {
            http_response_code(401);
            return json_encode(['message' => 'Not authenticated']);
        }

        $decoded_jwt = $authentication['data'];
        $isAuthorized = Validator::isRole($decoded_jwt, Validator::ADMIN_ROLE_ID) ||  Validator::isRole($decoded_jwt, Validator::PHARMACIEN_ROLE_ID);

        if (!$isAuthorized) {
            http_response_code(403);
            return json_encode(['message' => 'not authorized']);
        }

        try {
            $stmt = $PDO->prepare('DELETE FROM produit WHERE id = :id');
            $stmt->bindValue(':id', $id, PDO::PARAM_INT);
            $stmt->execute();

            if ($stmt->rowCount() === 0) {
                http_response_code(404);
                return json_encode(['message' => 'Product not found']);
            }

            http_response_code(200);
            return json_encode(['message' => 'Product deleted']);
        } catch (PDOException $e) {
            http_response_code(500);
            return json_encode(['message' => 'Database error encountered: ' . $e->getMessage()]);
        }
    }
}
