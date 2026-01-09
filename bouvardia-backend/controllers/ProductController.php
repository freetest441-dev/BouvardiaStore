<?php

require_once __DIR__ . '/../models/Product.php';

class ProductController {
    private $productModel;
    private $db;

    public function __construct($db) {
        $this->db = $db;
        $this->productModel = new Product($db);
    }

    public function create($request) {
        $required = ['name', 'sku', 'price'];
        foreach ($required as $field) {
            if (empty($request[$field])) {
                http_response_code(400);
                return ['error' => "Missing required field: $field"];
            }
        }

        // Check if SKU exists
        $query = "SELECT id FROM products WHERE sku = :sku";
        $stmt = $this->db->prepare($query);
        $stmt->bindParam(':sku', $request['sku']);
        $stmt->execute();
        
        if ($stmt->rowCount() > 0) {
            http_response_code(409);
            return ['error' => 'SKU already exists'];
        }

        $productId = $this->productModel->create($request);

        if ($productId) {
            http_response_code(201);
            return [
                'message' => 'Product created successfully',
                'product_id' => $productId
            ];
        }

        http_response_code(500);
        return ['error' => 'Failed to create product'];
    }

    public function getAll($request) {
        $page = $request['page'] ?? 1;
        $limit = $request['limit'] ?? 20;
        
        $filters = [];
        if (!empty($request['category_id'])) {
            $filters['category_id'] = $request['category_id'];
        }
        if (!empty($request['is_featured'])) {
            $filters['is_featured'] = $request['is_featured'];
        }
        if (!empty($request['search'])) {
            $filters['search'] = $request['search'];
        }

        $products = $this->productModel->getAll($filters, $page, $limit);
        
        // Get total count for pagination
        $totalQuery = "SELECT COUNT(*) as total FROM products WHERE is_active = 1";
        $totalStmt = $this->db->prepare($totalQuery);
        $totalStmt->execute();
        $total = $totalStmt->fetch()['total'];

        return [
            'products' => $products,
            'pagination' => [
                'page' => (int)$page,
                'limit' => (int)$limit,
                'total' => (int)$total,
                'pages' => ceil($total / $limit)
            ]
        ];
    }

    public function getById($id) {
        $product = $this->productModel->getById($id);
        
        if ($product) {
            return ['product' => $product];
        }

        http_response_code(404);
        return ['error' => 'Product not found'];
    }

    public function update($id, $request) {
        $product = $this->productModel->getById($id);
        
        if (!$product) {
            http_response_code(404);
            return ['error' => 'Product not found'];
        }

        // Remove fields that shouldn't be updated
        unset($request['id'], $request['uuid'], $request['created_at']);
        
        if ($this->productModel->update($id, $request)) {
            // Update inventory if quantity is provided
            if (isset($request['stock_quantity'])) {
                $this->productModel->updateInventory($id, $request['stock_quantity']);
            }
            
            return ['message' => 'Product updated successfully'];
        }

        http_response_code(500);
        return ['error' => 'Failed to update product'];
    }

    public function delete($id) {
        $product = $this->productModel->getById($id);
        
        if (!$product) {
            http_response_code(404);
            return ['error' => 'Product not found'];
        }

        if ($this->productModel->delete($id)) {
            return ['message' => 'Product deleted successfully'];
        }

        http_response_code(500);
        return ['error' => 'Failed to delete product'];
    }

    public function updateStock($id, $quantity) {
        $product = $this->productModel->getById($id);
        
        if (!$product) {
            http_response_code(404);
            return ['error' => 'Product not found'];
        }

        if ($this->productModel->updateInventory($id, $quantity)) {
            return ['message' => 'Stock updated successfully'];
        }

        http_response_code(500);
        return ['error' => 'Failed to update stock'];
    }

    public function addVariant($productId, $request) {
        $product = $this->productModel->getById($productId);
        
        if (!$product) {
            http_response_code(404);
            return ['error' => 'Product not found'];
        }

        $required = ['sku', 'price'];
        foreach ($required as $field) {
            if (empty($request[$field])) {
                http_response_code(400);
                return ['error' => "Missing required field: $field"];
            }
        }

        $query = "INSERT INTO product_variants 
                  (product_id, variant_name, sku, price, compare_price, stock_quantity, attributes) 
                  VALUES (:product_id, :variant_name, :sku, :price, :compare_price, :stock_quantity, :attributes)";
        
        $stmt = $this->db->prepare($query);
        
        $stmt->bindParam(':product_id', $productId);
        $stmt->bindParam(':variant_name', $request['variant_name']);
        $stmt->bindParam(':sku', $request['sku']);
        $stmt->bindParam(':price', $request['price']);
        $stmt->bindParam(':compare_price', $request['compare_price'] ?? null);
        $stmt->bindParam(':stock_quantity', $request['stock_quantity'] ?? 0);
        $stmt->bindParam(':attributes', json_encode($request['attributes'] ?? []));
        
        if ($stmt->execute()) {
            http_response_code(201);
            return [
                'message' => 'Variant added successfully',
                'variant_id' => $this->db->lastInsertId()
            ];
        }

        http_response_code(500);
        return ['error' => 'Failed to add variant'];
    }
}