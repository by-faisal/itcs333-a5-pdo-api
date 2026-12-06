<?php
declare(strict_types=1);

/**
 * ITCS333 A5 — products CRUD API per README contract.
 * Uses db() from src/db.php and PREPARED STATEMENTS for all queries.
 */

header('Content-Type: application/json');

require_once __DIR__ . '/../../src/db.php';

function respond(int $status, array $payload): void
{
    http_response_code($status);
    echo json_encode($payload);
    exit;
}

function validateProduct(array $data): array
{
    $errors = [];

    // name: required, 1–100 chars
    if (!isset($data['name']) || !is_string($data['name'])) {
        $errors['name'] = 'Name is required and must be a string.';
    } else {
        $trimmed = trim($data['name']);
        $len = mb_strlen($trimmed);
        if ($len < 1 || $len > 100) {
            $errors['name'] = 'Name must be between 1 and 100 characters.';
        }
    }

    // price: required, number >= 0
    if (!isset($data['price']) || is_bool($data['price']) || !is_numeric($data['price']) || (float)$data['price'] < 0) {
        $errors['price'] = 'Price is required and must be a number >= 0.';
    }

    // stock: optional int >= 0 (default 0)
    if (isset($data['stock']) && $data['stock'] !== '') {
        if (is_bool($data['stock']) || filter_var($data['stock'], FILTER_VALIDATE_INT) === false || (int)$data['stock'] < 0) {
            $errors['stock'] = 'Stock must be an integer >= 0.';
        }
    }

    return $errors;
}

function formatProduct(array $row): array
{
    $row['id'] = (int)$row['id'];
    $row['price'] = (float)$row['price'];
    if (isset($row['stock'])) {
        $row['stock'] = (int)$row['stock'];
    }
    return $row;
}

try {
    $pdo = db();
    $method = $_SERVER['REQUEST_METHOD'];
    $idParam = $_GET['id'] ?? null;

    switch ($method) {
        case 'GET':
            if ($idParam !== null) {
                $id = filter_var($idParam, FILTER_VALIDATE_INT);
                if ($id === false || $id <= 0) {
                    respond(404, ['error' => 'not found']);
                }

                $stmt = $pdo->prepare('SELECT * FROM products WHERE id = :id');
                $stmt->execute([':id' => $id]);
                $product = $stmt->fetch(PDO::FETCH_ASSOC);

                if (!$product) {
                    respond(404, ['error' => 'not found']);
                }

                respond(200, formatProduct($product));
            } else {
                $stmt = $pdo->prepare('SELECT * FROM products ORDER BY id ASC');
                $stmt->execute();
                $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

                $products = array_map('formatProduct', $rows);
                respond(200, $products);
            }
            break;

        case 'POST':
            $data = json_decode((string)file_get_contents('php://input'), true);
            if (!is_array($data)) {
                respond(422, [
                    'error' => 'validation',
                    'fields' => ['body' => 'Invalid JSON body.']
                ]);
            }

            $errors = validateProduct($data);
            if (!empty($errors)) {
                respond(422, [
                    'error' => 'validation',
                    'fields' => $errors
                ]);
            }

            $name = trim($data['name']);
            $price = (float)$data['price'];
            $stock = (isset($data['stock']) && $data['stock'] !== '') ? (int)$data['stock'] : 0;

            $stmt = $pdo->prepare('INSERT INTO products (name, price, stock) VALUES (:name, :price, :stock)');
            $stmt->execute([
                ':name' => $name,
                ':price' => $price,
                ':stock' => $stock,
            ]);

            $newId = (int)$pdo->lastInsertId();

            $fetchStmt = $pdo->prepare('SELECT * FROM products WHERE id = :id');
            $fetchStmt->execute([':id' => $newId]);
            $created = $fetchStmt->fetch(PDO::FETCH_ASSOC);

            respond(201, $created ? formatProduct($created) : [
                'id' => $newId,
                'name' => $name,
                'price' => $price,
                'stock' => $stock,
            ]);
            break;

        case 'PUT':
            $id = filter_var($idParam, FILTER_VALIDATE_INT);
            if ($id === false || $id <= 0) {
                respond(404, ['error' => 'not found']);
            }

            $checkStmt = $pdo->prepare('SELECT id FROM products WHERE id = :id');
            $checkStmt->execute([':id' => $id]);
            if (!$checkStmt->fetch(PDO::FETCH_ASSOC)) {
                respond(404, ['error' => 'not found']);
            }

            $data = json_decode((string)file_get_contents('php://input'), true);
            if (!is_array($data)) {
                respond(422, [
                    'error' => 'validation',
                    'fields' => ['body' => 'Invalid JSON body.']
                ]);
            }

            $errors = validateProduct($data);
            if (!empty($errors)) {
                respond(422, [
                    'error' => 'validation',
                    'fields' => $errors
                ]);
            }

            $name = trim($data['name']);
            $price = (float)$data['price'];
            $stock = (isset($data['stock']) && $data['stock'] !== '') ? (int)$data['stock'] : 0;

            $updateStmt = $pdo->prepare('UPDATE products SET name = :name, price = :price, stock = :stock WHERE id = :id');
            $updateStmt->execute([
                ':name' => $name,
                ':price' => $price,
                ':stock' => $stock,
                ':id' => $id,
            ]);

            $fetchStmt = $pdo->prepare('SELECT * FROM products WHERE id = :id');
            $fetchStmt->execute([':id' => $id]);
            $updated = $fetchStmt->fetch(PDO::FETCH_ASSOC);

            respond(200, $updated ? formatProduct($updated) : [
                'id' => $id,
                'name' => $name,
                'price' => $price,
                'stock' => $stock,
            ]);
            break;

        case 'DELETE':
            $id = filter_var($idParam, FILTER_VALIDATE_INT);
            if ($id === false || $id <= 0) {
                respond(404, ['error' => 'not found']);
            }

            $stmt = $pdo->prepare('DELETE FROM products WHERE id = :id');
            $stmt->execute([':id' => $id]);

            if ($stmt->rowCount() === 0) {
                respond(404, ['error' => 'not found']);
            }

            respond(200, ['deleted' => true]);
            break;

        default:
            respond(405, ['error' => 'method not allowed']);
    }
} catch (Throwable $e) {
    respond(400, ['error' => 'bad request']);
}