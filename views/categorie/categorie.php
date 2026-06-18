<?php
require_once __DIR__ . '/../handlers.php';
require_once __DIR__ . '/../validators.php';

class Categorie
{

  private static function checkPrivilegedAccess()
  {
    $headers = getallheaders();
    $authentication = Validator::isAuthenticated($headers);

    if (!$authentication['authenticated']) {
      http_response_code(401);
      echo json_encode(['message' => 'not authenticated']);
      exit;
    }

    $decoded_jwt = $authentication['data'];

    $isAuthorized = Validator::isRole($decoded_jwt, Validator::ADMIN_ROLE_ID) ||
      Validator::isRole($decoded_jwt, Validator::PHARMACIEN_ROLE_ID);

    if (!$isAuthorized) {
      http_response_code(403);
      echo json_encode(['message' => 'not authorized']);
      exit;
    }

    return $decoded_jwt;
  }

  public static function getCategories($PDO)
  {
    $headers = getallheaders();
    $authentication = Validator::isAuthenticated($headers);

    if (!$authentication['authenticated']) {
      http_response_code(401);
      return json_encode(['message' => 'not authenticated']);
    }

    try {
      $stmt = $PDO->prepare('SELECT * FROM categorie');
      $stmt->execute();
      $categories = $stmt->fetchAll(PDO::FETCH_ASSOC);

      http_response_code(200);
      return json_encode(['data' => $categories]);
    } catch (PDOException $e) {
      http_response_code(500);
      return json_encode(['message' => 'Database error encountered']);
    }
  }

  public static function addCategory($PDO)
  {
    self::checkPrivilegedAccess();

    $request_data = json_decode(file_get_contents('php://input'), true) ?? $_POST;

    $name        = $request_data['name'] ?? null;
    $description = $request_data['description'] ?? null;
    $image       = isset($_FILES['image']) ? fileHandler::categoryImageHandle($_FILES['image']) : ($request_data['image'] ?? null);

    if (empty($name)) {
      http_response_code(400);
      return json_encode(['message' => 'Category name is required']);
    }

    try {
      $stmt = $PDO->prepare('INSERT INTO categorie (nom, description, image) VALUES (:nom, :description, :image)');

      $stmt->bindValue(':nom', $name, PDO::PARAM_STR);
      $stmt->bindValue(':description', $description, $description === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
      $stmt->bindValue(':image', $image, $image === null ? PDO::PARAM_NULL : PDO::PARAM_STR);

      $stmt->execute();

      http_response_code(201);
      return json_encode(['message' => 'Category created successfully']);
    } catch (PDOException $e) {
      http_response_code(500);
      return json_encode(['message' => 'Database error encountered: ' . $e->getMessage()]);
    }
  }

  public static function updateCategory($PDO, int $id)
  {
    self::checkPrivilegedAccess();

    $request_data = json_decode(file_get_contents('php://input'), true);
    if (empty($request_data)) {
      http_response_code(400);
      return json_encode(['message' => 'No fields provided for update']);
    }

    $allowed_fields = [
      'name'        => ['col' => 'nom', 'type' => PDO::PARAM_STR],
      'description' => ['col' => 'description', 'type' => PDO::PARAM_STR],
      'image'       => ['col' => 'image', 'type' => PDO::PARAM_STR]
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
      $sql = 'UPDATE categorie SET ' . implode(', ', $update_parts) . ' WHERE id = :id';
      $stmt = $PDO->prepare($sql);
      $stmt->bindValue(':id', $id, PDO::PARAM_INT);

      foreach ($fields_to_bind as $column => $meta) {
        $val = $meta['value'];
        $type = $meta['type'];
        $stmt->bindValue(":{$column}", $val, $val === null ? PDO::PARAM_NULL : $type);
      }

      $stmt->execute();

      if ($stmt->rowCount() === 0) {
        $check = $PDO->prepare('SELECT id FROM categorie WHERE id = :id');
        $check->execute(['id' => $id]);
        if (!$check->fetch()) {
          http_response_code(404);
          return json_encode(['message' => 'Category not found']);
        }
      }

      http_response_code(200);
      return json_encode(['message' => 'Category updated successfully (PATCH)']);
    } catch (PDOException $e) {
      http_response_code(500);
      return json_encode(['message' => 'Database error encountered']);
    }
  }

  public static function deleteCategory($PDO, int $id)
  {
    self::checkPrivilegedAccess();

    try {
      $checkProducts = $PDO->prepare('SELECT COUNT(*) FROM produit WHERE categorie = :id');
      $checkProducts->execute(['id' => $id]);
      if ($checkProducts->fetchColumn() > 0) {
        http_response_code(400);
        return json_encode(['message' => 'Cannot delete category: It contains active products. Reassign the products first.']);
      }

      $stmt = $PDO->prepare('DELETE FROM categorie WHERE id = :id');
      $stmt->bindValue(':id', $id, PDO::PARAM_INT);
      $stmt->execute();

      if ($stmt->rowCount() === 0) {
        http_response_code(404);
        return json_encode(['message' => 'Category not found']);
      }

      http_response_code(200);
      return json_encode(['message' => 'Category deleted successfully']);
    } catch (PDOException $e) {
      http_response_code(500);
      return json_encode(['message' => 'Database error encountered']);
    }
  }
}
