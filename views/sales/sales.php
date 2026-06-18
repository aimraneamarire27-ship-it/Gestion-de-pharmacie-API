<?php
require_once __DIR__ . '/../handlers.php';
require_once __DIR__ . '/../validators.php';

class Sale
{
    public static function getSales($PDO)
    {
        $headers = getallheaders();
        $authentication = Validator::isAuthenticated($headers);

        if (!$authentication['authenticated']) {
            http_response_code(401);
            return json_encode(['message' => 'not authenticated']);
        }
        $decoded_jwt = $authentication['data'];

        $user = $decoded_jwt->user;
        $role = $decoded_jwt->role;

        if ($role == Validator::ADMIN_ROLE_ID) {
            try {
                $stmt = $PDO->prepare('
          SELECT 
              v.id AS sale_id, 
              v.date AS sale_date, 
              v.total AS total_amount, 
              v.statut AS payment_status, 
              v.cree_par AS created_by,
              COUNT(lv.idProduit) AS unique_products_count,
              SUM(lv.quantite) AS total_items_quantity
          FROM vente v
          INNER JOIN ligne_vente lv ON v.id = lv.idVente
          GROUP BY v.id
        ');
                $stmt->execute();
                $summary_sales = $stmt->fetchAll(PDO::FETCH_ASSOC);
                http_response_code(200);
                return json_encode($summary_sales);
            } catch (PDOException $e) {
                http_response_code(500);
                return json_encode(['message' => 'Database error encountered']);
            }
        }
        try {
            $stmt = $PDO->prepare('
        SELECT 
            v.id AS sale_id, 
            v.date AS sale_date, 
            v.total AS total_amount, 
            v.statut AS payment_status, 
            v.cree_par AS created_by,
            COUNT(lv.idProduit) AS unique_products_count,
            SUM(lv.quantite) AS total_items_quantity
        FROM vente v
        INNER JOIN ligne_vente lv ON v.id = lv.idVente
        where v.cree_par = :user
        GROUP BY v.id
      ');
            $stmt->execute(['user' => $user]);
            $summary_sales = $stmt->fetchAll(PDO::FETCH_ASSOC);
            http_response_code(200);
            return json_encode($summary_sales);
        } catch (PDOException $e) {
            http_response_code(500);
            return json_encode(['message' => 'Database error encountered']);
        }
    }

    public static function getSaleDetails($PDO, int $id)
    {
        $headers = getallheaders();
        $authentication = Validator::isAuthenticated($headers);

        if (!$authentication['authenticated']) {
            http_response_code(401);
            return json_encode(['message' => 'not authenticated']);
        }

        $decoded_jwt = $authentication['data'];
        $user = $decoded_jwt->user;
        $role = $decoded_jwt->role;

        try {
            $stmt = $PDO->prepare('
                SELECT 
                    v.id AS sale_id, 
                    v.date AS sale_date, 
                    v.total AS total_amount, 
                    v.reduction AS discount_amount,
                    v.statut AS payment_status, 
                    v.cree_par AS created_by,
                    p.id AS product_id,
                    p.nom AS product_name,
                    p.image AS product_image,
                    lv.quantite AS item_quantity,
                    lv.prix_produit AS item_price_at_sale
                FROM vente v
                INNER JOIN ligne_vente lv ON v.id = lv.idVente
                INNER JOIN produit p ON p.id = lv.idProduit
                WHERE v.id = :id
            ');

            $stmt->execute(['id' => $id]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            if (empty($rows)) {
                http_response_code(404);
                return json_encode(['message' => 'Sale not found']);
            }

            if ($role !== Validator::ADMIN_ROLE_ID && $rows[0]['created_by'] !== $user) {
                http_response_code(403);
                return json_encode(['message' => 'not authorized to view this sale']);
            }

            $sale_details = [
                'sale_id'         => $rows[0]['sale_id'],
                'sale_date'       => $rows[0]['sale_date'],
                'total_amount'    => $rows[0]['total_amount'],
                'discount_amount' => $rows[0]['discount_amount'],
                'payment_status'  => $rows[0]['payment_status'],
                'created_by'      => $rows[0]['created_by'],
                'products'        => []
            ];

            foreach ($rows as $row) {
                $sale_details['products'][] = [
                    'product_id'    => $row['product_id'],
                    'product_name'  => $row['product_name'],
                    'product_image' => $row['product_image'],
                    'quantity'      => (int)$row['item_quantity'],
                    'unit_price'    => $row['item_price_at_sale']
                ];
            }

            http_response_code(200);
            return json_encode($sale_details);
        } catch (PDOException $e) {
            http_response_code(500);
            return json_encode(['message' => 'Database error encountered']);
        }
    }

    public static function createSale($PDO)
    {
        $headers = getallheaders();
        $authentication = Validator::isAuthenticated($headers);

        if (!$authentication['authenticated']) {
            http_response_code(401);
            return json_encode(['message' => 'not authenticated']);
        }

        $decoded_jwt = $authentication['data'];
        $createdBy = $decoded_jwt->user;

        $request_data = json_decode(file_get_contents('php://input'), true);

        $totalAmount = $request_data['total_amount'] ?? null;
        $discount    = $request_data['discount_amount'] ?? 0.00;
        $status      = $request_data['payment_status'] ?? 'payer';
        $items       = $request_data['items'] ?? [];

        if (empty($totalAmount) || empty($items)) {
            http_response_code(400);
            return json_encode(['message' => 'Missing transaction total amount or items array']);
        }

        try {
            $PDO->beginTransaction();

            $stmtSale = $PDO->prepare('
            INSERT INTO vente (total, reduction, statut, cree_par) 
            VALUES (:total, :reduction, :statut, :cree_par)
        ');
            $stmtSale->execute([
                'total'     => $totalAmount,
                'reduction' => $discount,
                'statut'    => $status,
                'cree_par'  => $createdBy
            ]);

            $newSaleId = $PDO->lastInsertId();

            $stmtLine = $PDO->prepare('
            INSERT INTO ligne_vente (idProduit, idVente, prix_produit, quantite) 
            VALUES (:id_product, :id_sale, :historical_price, :quantity)
        ');

            $stmtCheckStock = $PDO->prepare('SELECT nom, quantite, prix FROM produit WHERE id = :id FOR UPDATE');

            $stmtDeductStock = $PDO->prepare('
            UPDATE produit 
            SET quantite = quantite - :quantity_bought 
            WHERE id = :id
        ');

            foreach ($items as $item) {
                $productId = $item['product_id'] ?? null;
                $qtyBought = isset($item['quantity']) ? (int)$item['quantity'] : 0;

                if (!$productId || $qtyBought <= 0) {
                    throw new Exception("Invalid product selection structure or quantity count.");
                }

                $stmtCheckStock->execute(['id' => $productId]);
                $productInDb = $stmtCheckStock->fetch(PDO::FETCH_ASSOC);

                if (!$productInDb) {
                    throw new Exception("Product ID {$productId} does not exist in inventory.");
                }

                if ($productInDb['quantite'] < $qtyBought) {
                    throw new Exception("Insufficient stock available for '{$productInDb['nom']}'. Only {$productInDb['quantite']} remaining.");
                }

                $stmtLine->execute([
                    'id_product'       => $productId,
                    'id_sale'          => $newSaleId,
                    'historical_price' => $productInDb['prix'],
                    'quantity'         => $qtyBought
                ]);

                $stmtDeductStock->execute([
                    'quantity_bought' => $qtyBought,
                    'id'              => $productId
                ]);
            }

            $PDO->commit();

            http_response_code(201);
            return json_encode([
                'message' => 'Sale processed and created successfully',
                'sale_id' => $newSaleId
            ]);
        } catch (Exception $e) {
            if ($PDO->inTransaction()) {
                $PDO->rollBack();
            }

            http_response_code(400);
            return json_encode(['message' => 'Transaction aborted: ' . $e->getMessage()]);
        }
    }

    public static function updateSale($PDO, int $id)
    {
        $headers = getallheaders();
        $authentication = Validator::isAuthenticated($headers);

        if (!$authentication['authenticated']) {
            http_response_code(401);
            return json_encode(['message' => 'not authenticated']);
        }

        $decoded_jwt = $authentication['data'];
        $user = $decoded_jwt->user;
        $role = $decoded_jwt->role;

        $request_data = json_decode(file_get_contents('php://input'), true);
        if (empty($request_data)) {
            http_response_code(400);
            return json_encode(['message' => 'No fields provided for update']);
        }

        try {
            $PDO->beginTransaction();

            $stmtCheckSale = $PDO->prepare('SELECT cree_par, statut FROM vente WHERE id = :id FOR UPDATE');
            $stmtCheckSale->execute(['id' => $id]);
            $currentSale = $stmtCheckSale->fetch(PDO::FETCH_ASSOC);

            if (!$currentSale) {
                http_response_code(404);
                throw new Exception("Sale not found.");
            }

            if ($role !== Validator::ADMIN_ROLE_ID && $currentSale['cree_par'] !== $user) {
                http_response_code(403);
                throw new Exception("not authorized to modify this sale");
            }

            $master_fields = [
                'total_amount'   => ['col' => 'total', 'type' => PDO::PARAM_STR],
                'discount_amount' => ['col' => 'reduction', 'type' => PDO::PARAM_STR],
                'payment_status' => ['col' => 'statut', 'type' => PDO::PARAM_STR]
            ];

            $update_parts = [];
            $params = ['id' => $id];

            foreach ($request_data as $key => $value) {
                if (array_key_exists($key, $master_fields)) {
                    $colName = $master_fields[$key]['col'];
                    $update_parts[] = "{$colName} = :{$colName}";
                    $params[$colName] = $value;
                }
            }

            if (!empty($update_parts)) {
                $sqlMaster = 'UPDATE vente SET ' . implode(', ', $update_parts) . ' WHERE id = :id';
                $stmtMaster = $PDO->prepare($sqlMaster);
                $stmtMaster->execute($params);
            }

            if (isset($request_data['items']) && is_array($request_data['items'])) {

                $stmtGetLine = $PDO->prepare('
                    SELECT quantite 
                    FROM ligne_vente 
                    WHERE idVente = :id_sale AND idProduit = :id_product 
                    FOR UPDATE
                ');

                $stmtCheckStock = $PDO->prepare('SELECT nom, quantite FROM produit WHERE id = :id FOR UPDATE');
                $stmtUpdateStock = $PDO->prepare('UPDATE produit SET quantite = quantite + :stock_diff WHERE id = :id');
                $stmtUpdateLine  = $PDO->prepare('
                    UPDATE ligne_vente 
                    SET quantite = :new_qty 
                    WHERE idVente = :id_sale AND idProduit = :id_product
                ');

                foreach ($request_data['items'] as $item) {
                    $productId = $item['product_id'] ?? null;
                    $newQty    = isset($item['quantity']) ? (int)$item['quantity'] : null;

                    if (!$productId || $newQty === null || $newQty < 0) {
                        throw new Exception("Invalid item modifications provided.");
                    }

                    $stmtGetLine->execute(['id_sale' => $id, 'id_product' => $productId]);
                    $currentLine = $stmtGetLine->fetch(PDO::FETCH_ASSOC);

                    if (!$currentLine) {
                        throw new Exception("Product ID {$productId} is not part of this original sale record.");
                    }

                    $oldQty = (int)$currentLine['quantite'];

                    if ($newQty === $oldQty) continue;

                    $stockDiff = $oldQty - $newQty;

                    if ($stockDiff < 0) {
                        $stmtCheckStock->execute(['id' => $productId]);
                        $product = $stmtCheckStock->fetch(PDO::FETCH_ASSOC);

                        if ($product['quantite'] < abs($stockDiff)) {
                            throw new Exception("Insufficient stock for '{$product['nom']}'. Cannot increase sale quantity.");
                        }
                    }

                    $stmtUpdateLine->execute([
                        'new_qty'    => $newQty,
                        'id_sale'    => $id,
                        'id_product' => $productId
                    ]);

                    $stmtUpdateStock->execute([
                        'stock_diff' => $stockDiff,
                        'id'         => $productId
                    ]);
                }
            }

            $PDO->commit();
            http_response_code(200);
            return json_encode(['message' => 'Sale updated successfully (PATCH)']);
        } catch (Exception $e) {
            if ($PDO->inTransaction()) {
                $PDO->rollBack();
            }
            http_response_code(http_response_code() >= 400 ? http_response_code() : 400);
            return json_encode(['message' => 'Update aborted: ' . $e->getMessage()]);
        }
    }
    public static function deleteSale($PDO, int $id)
    {
        $headers = getallheaders();
        $authentication = Validator::isAuthenticated($headers);

        if (!$authentication['authenticated']) {
            http_response_code(401);
            return json_encode(['message' => 'not authenticated']);
        }

        $decoded_jwt = $authentication['data'];
        $user = $decoded_jwt->user;
        $role = $decoded_jwt->role;

        try {
            $PDO->beginTransaction();

            $stmtCheck = $PDO->prepare('SELECT cree_par FROM vente WHERE id = :id FOR UPDATE');
            $stmtCheck->execute(['id' => $id]);
            $sale = $stmtCheck->fetch(PDO::FETCH_ASSOC);

            if (!$sale) {
                http_response_code(404);
                throw new Exception("Sale not found.");
            }

            if ($role !== Validator::ADMIN_ROLE_ID && $sale['cree_par'] !== $user) {
                http_response_code(403);
                throw new Exception("not authorized to delete this sale");
            }

            $stmtGetLines = $PDO->prepare('
                SELECT idProduit, quantite 
                FROM ligne_vente 
                WHERE idVente = :id_sale 
                FOR UPDATE
            ');
            $stmtGetLines->execute(['id_sale' => $id]);
            $lines = $stmtGetLines->fetchAll(PDO::FETCH_ASSOC);

            $stmtRestoreStock = $PDO->prepare('
                UPDATE produit 
                SET quantite = quantite + :qty_to_restore 
                WHERE id = :product_id
            ');

            foreach ($lines as $line) {
                $stmtRestoreStock->execute([
                    'qty_to_restore' => (int)$line['quantite'],
                    'product_id'     => (int)$line['idProduit']
                ]);
            }

            $stmtDeleteLines = $PDO->prepare('DELETE FROM ligne_vente WHERE idVente = :id_sale');
            $stmtDeleteLines->execute(['id_sale' => $id]);

            $stmtDeleteSale = $PDO->prepare('DELETE FROM vente WHERE id = :id');
            $stmtDeleteSale->execute(['id' => $id]);

            $PDO->commit();

            http_response_code(200);
            return json_encode(['message' => 'Sale deleted successfully and inventory restored']);
        } catch (Exception $e) {
            if ($PDO->inTransaction()) {
                $PDO->rollBack();
            }

            http_response_code(http_response_code() >= 400 ? http_response_code() : 400);
            return json_encode(['message' => 'Deletion aborted: ' . $e->getMessage()]);
        }
    }
}
