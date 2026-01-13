<?php

// index.php

header("Content-Type: application/json; charset=UTF-8");
header("Access-Control-Allow-Methods: GET, POST, PUT, DELETE");

require_once 'db.php';

// Ambil Method dan URI
$method = $_SERVER['REQUEST_METHOD'];
$uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$uriParts = explode('/', trim($uri, '/'));

// Cek apakah endpoint diawali dengan 'carts'
if (isset($uriParts[0]) && $uriParts[0] === 'carts') {

    $id = $uriParts[1] ?? null; // Ambil ID jika ada (contoh: carts/1)

    // --- GET: Index (Ambil semua data) ---
    if ($method === 'GET' && $id === null) {
        try {
            $stmt = $pdo->query("SELECT * FROM cart_items");
            $items = $stmt->fetchAll();

            // Hitung total manual seperti di Lumen: $items->sum(...)
            $total = 0;
            foreach ($items as $item) {
                $total += $item['price'] * $item['quantity'];
            }

            echo json_encode([
                'data' => $items,
                'total_cart_value' => $total
            ]);
        } catch (Exception $e) {
            sendError($e->getMessage());
        }
    }

    // --- POST: Store (Tambah data) ---
    elseif ($method === 'POST' && $id === null) {
        $input = getJsonInput();

        // Validasi
        if (empty($input['product_name']) || empty($input['quantity']) || empty($input['price'])) {
            http_response_code(422);
            echo json_encode(['message' => 'Validation Error']);
            exit;
        }

        try {
            // 1. CEK DULU: Apakah produk ini sudah ada di keranjang?
            $checkStmt = $pdo->prepare("SELECT id, quantity FROM cart_items WHERE product_name = ? LIMIT 1");
            $checkStmt->execute([$input['product_name']]);
            $existingItem = $checkStmt->fetch();

            if ($existingItem) {
                // --- SKENARIO A: BARANG SUDAH ADA (UPDATE QTY) ---

                // Tambahkan quantity lama + quantity baru
                $newQuantity = $existingItem['quantity'] + $input['quantity'];

                $updateSql = "UPDATE cart_items SET quantity = ?, updated_at = NOW() WHERE id = ?";
                $stmt = $pdo->prepare($updateSql);
                $stmt->execute([$newQuantity, $existingItem['id']]);

                // Ambil data terbaru untuk response
                $finalItem = $pdo->query("SELECT * FROM cart_items WHERE id = " . $existingItem['id'])->fetch();

                http_response_code(200); // OK
                echo json_encode($finalItem);

            } else {
                // --- SKENARIO B: BARANG BARU (INSERT) ---

                $sql = "INSERT INTO cart_items (product_name, quantity, price, created_at, updated_at) VALUES (?, ?, ?, NOW(), NOW())";
                $stmt = $pdo->prepare($sql);
                $stmt->execute([$input['product_name'], $input['quantity'], $input['price']]);

                $lastId = $pdo->lastInsertId();
                $newItem = $pdo->query("SELECT * FROM cart_items WHERE id = $lastId")->fetch();

                http_response_code(201); // Created
                echo json_encode($newItem);
            }

        } catch (Exception $e) {
            sendError($e->getMessage());
        }
    }

    // --- PUT: Update (Edit data) ---
    elseif ($method === 'PUT' && $id !== null) {
        $input = getJsonInput();

        try {
            // Cek apakah data ada
            $checkStmt = $pdo->prepare("SELECT id FROM cart_items WHERE id = ?");
            $checkStmt->execute([$id]);
            if ($checkStmt->rowCount() === 0) {
                http_response_code(404);
                echo json_encode(['message' => 'Not found']);
                exit;
            }

            // Bangun query update dinamis
            $fields = [];
            $params = [];

            if (isset($input['product_name'])) {
                $fields[] = "product_name = ?";
                $params[] = $input['product_name'];
            }
            if (isset($input['quantity'])) {
                $fields[] = "quantity = ?";
                $params[] = $input['quantity'];
            }
            if (isset($input['price'])) {
                $fields[] = "price = ?";
                $params[] = $input['price'];
            }

            if (count($fields) > 0) {
                $fields[] = "updated_at = NOW()"; // Selalu update timestamp
                $params[] = $id; // Untuk WHERE clause

                $sql = "UPDATE cart_items SET " . implode(", ", $fields) . " WHERE id = ?";
                $stmt = $pdo->prepare($sql);
                $stmt->execute($params);
            }

            // Return data terupdate
            $updatedItem = $pdo->prepare("SELECT * FROM cart_items WHERE id = ?");
            $updatedItem->execute([$id]);
            echo json_encode($updatedItem->fetch());

        } catch (Exception $e) {
            sendError($e->getMessage());
        }
    }

    // --- DELETE: Destroy (Hapus data) ---
    elseif ($method === 'DELETE' && $id !== null) {
        try {
            // Cek data dulu
            $checkStmt = $pdo->prepare("SELECT id FROM cart_items WHERE id = ?");
            $checkStmt->execute([$id]);
            if ($checkStmt->rowCount() === 0) {
                http_response_code(404);
                echo json_encode(['message' => 'Not found']);
                exit;
            }

            $stmt = $pdo->prepare("DELETE FROM cart_items WHERE id = ?");
            $stmt->execute([$id]);

            echo json_encode(['message' => 'Item deleted']);
        } catch (Exception $e) {
            sendError($e->getMessage());
        }
    }

    // Method tidak dikenali
    else {
        http_response_code(405);
        echo json_encode(['message' => 'Method Not Allowed']);
    }

}
// Root URL '/'
elseif ($uri === '/' || empty($uriParts[0])) {
    echo "Cart Service Database Ready!";
}
// 404 Not Found
else {
    http_response_code(404);
    echo json_encode(['message' => 'Endpoint Not Found']);
}

// --- Helper Functions ---

// Fungsi untuk membaca input JSON (pengganti $request->all())
function getJsonInput()
{
    return json_decode(file_get_contents('php://input'), true) ?? [];
}

// Fungsi helper error global
function sendError($msg)
{
    http_response_code(500);
    echo json_encode(['message' => 'Internal Server Error', 'error' => $msg]);
    exit;
}
