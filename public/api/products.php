<?php
declare(strict_types=1);

/**
 * ITCS333 A5 starter — implement the products CRUD API per README contract.
 * Use db() from src/db.php and PREPARED STATEMENTS for all queries.
 */

header('Content-Type: application/json');

require_once __DIR__ . '/../../src/db.php';

function respond(int $status, mixed $data): never
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function formatProduct(array $row): array
{
    return [
        'id'    => (int) $row['id'],
        'name'  => (string) $row['name'],
        'price' => (float) $row['price'],
        'stock' => (int) $row['stock'],
    ];
}

function validateProduct(mixed $data): array
{
    $errors = [];

    if (!is_array($data)) {
        return ['body' => 'Invalid JSON payload'];
    }

    if (!isset($data['name']) || !is_string($data['name'])) {
        $errors['name'] = 'Name is required and must be a string';
    } else {
        $trimmed = trim($data['name']);
        $len = mb_strlen($trimmed);
        if ($len < 1 || $len > 100) {
            $errors['name'] = 'Name must be between 1 and 100 characters';
        }
    }

    if (!isset($data['price']) || is_bool($data['price']) || !is_numeric($data['price'])) {
        $errors['price'] = 'Price is required and must be a number';
    } elseif ((float) $data['price'] < 0) {
        $errors['price'] = 'Price must be greater than or equal to 0';
    }

    if (array_key_exists('stock', $data) && $data['stock'] !== null) {
        if (is_bool($data['stock']) || filter_var($data['stock'], FILTER_VALIDATE_INT) === false) {
            $errors['stock'] = 'Stock must be an integer';
        } elseif ((int) $data['stock'] < 0) {
            $errors['stock'] = 'Stock must be greater than or equal to 0';
        }
    }

    return $errors;
}

function getQueryId(): ?int
{
    if (!isset($_GET['id'])) {
        return null;
    }

    $id = filter_var($_GET['id'], FILTER_VALIDATE_INT);
    if ($id === false || $id <= 0) {
        return null;
    }
    return $id;
}

try {
    $pdo = db();
    $method = $_SERVER['REQUEST_METHOD'];

    switch ($method) {
        case 'GET':
            if (isset($_GET['id'])) {
                $id = getQueryId();
                if ($id === null) {
                    respond(404, ['error' => 'not found']);
                }

                $stmt = $pdo->prepare("SELECT id, name, price, stock FROM products WHERE id = ?");
                $stmt->execute([$id]);
                $row = $stmt->fetch(PDO::FETCH_ASSOC);

                if (!$row) {
                    respond(404, ['error' => 'not found']);
                }

                respond(200, formatProduct($row));
            } else {
                $stmt = $pdo->prepare("SELECT id, name, price, stock FROM products ORDER BY id ASC");
                $stmt->execute();
                $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

                respond(200, array_map('formatProduct', $rows));
            }

        case 'POST':
            $raw = file_get_contents('php://input');
            $data = json_decode($raw ?: '', true);

            $errors = validateProduct($data);
            if (!empty($errors)) {
                respond(422, ['error' => 'validation', 'fields' => $errors]);
            }

            $name  = trim($data['name']);
            $price = (float) $data['price'];
            $stock = isset($data['stock']) ? (int) $data['stock'] : 0;

            $stmt = $pdo->prepare("INSERT INTO products (name, price, stock) VALUES (?, ?, ?)");
            $stmt->execute([$name, $price, $stock]);
            $newId = (int) $pdo->lastInsertId();

            $fetchStmt = $pdo->prepare("SELECT id, name, price, stock FROM products WHERE id = ?");
            $fetchStmt->execute([$newId]);
            $created = $fetchStmt->fetch(PDO::FETCH_ASSOC);

            respond(201, formatProduct($created));

        case 'PUT':
            $id = getQueryId();
            if ($id === null) {
                respond(404, ['error' => 'not found']);
            }

            $checkStmt = $pdo->prepare("SELECT id FROM products WHERE id = ?");
            $checkStmt->execute([$id]);
            if (!$checkStmt->fetch(PDO::FETCH_ASSOC)) {
                respond(404, ['error' => 'not found']);
            }

            $raw = file_get_contents('php://input');
            $data = json_decode($raw ?: '', true);

            $errors = validateProduct($data);
            if (!empty($errors)) {
                respond(422, ['error' => 'validation', 'fields' => $errors]);
            }

            $name  = trim($data['name']);
            $price = (float) $data['price'];
            $stock = isset($data['stock']) ? (int) $data['stock'] : 0;

            $stmt = $pdo->prepare("UPDATE products SET name = ?, price = ?, stock = ? WHERE id = ?");
            $stmt->execute([$name, $price, $stock, $id]);

            $fetchStmt = $pdo->prepare("SELECT id, name, price, stock FROM products WHERE id = ?");
            $fetchStmt->execute([$id]);
            $updated = $fetchStmt->fetch(PDO::FETCH_ASSOC);

            respond(200, formatProduct($updated));

        case 'DELETE':
            $id = getQueryId();
            if ($id === null) {
                respond(404, ['error' => 'not found']);
            }

            $stmt = $pdo->prepare("DELETE FROM products WHERE id = ?");
            $stmt->execute([$id]);

            if ($stmt->rowCount() === 0) {
                respond(404, ['error' => 'not found']);
            }

            respond(200, ['deleted' => true]);

        default:
            respond(405, ['error' => 'method not allowed']);
    }
} catch (Throwable $e) {
    respond(400, ['error' => 'bad request']);
}
