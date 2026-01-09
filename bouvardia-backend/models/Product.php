<?php

class Product {
    private $conn;
    private $table = 'products';

    public function __construct($db) {
        $this->conn = $db;
    }

    public function create($data) {
        $query = "INSERT INTO " . $this->table . " 
                  (name, slug, description, short_description, sku, category_id, 
                   price, compare_price, cost_price, featured_image, weight, 
                   dimensions, tags, is_featured, is_digital, download_url,
                   seo_title, seo_description, seo_keywords) 
                  VALUES (:name, :slug, :description, :short_description, :sku, :category_id,
                          :price, :compare_price, :cost_price, :featured_image, :weight,
                          :dimensions, :tags, :is_featured, :is_digital, :download_url,
                          :seo_title, :seo_description, :seo_keywords)";
        
        $stmt = $this->conn->prepare($query);
        
        // Generate slug if not provided
        if (empty($data['slug'])) {
            $data['slug'] = $this->generateSlug($data['name']);
        }
        
        $stmt->bindParam(':name', $data['name']);
        $stmt->bindParam(':slug', $data['slug']);
        $stmt->bindParam(':description', $data['description']);
        $stmt->bindParam(':short_description', $data['short_description']);
        $stmt->bindParam(':sku', $data['sku']);
        $stmt->bindParam(':category_id', $data['category_id']);
        $stmt->bindParam(':price', $data['price']);
        $stmt->bindParam(':compare_price', $data['compare_price']);
        $stmt->bindParam(':cost_price', $data['cost_price']);
        $stmt->bindParam(':featured_image', $data['featured_image']);
        $stmt->bindParam(':weight', $data['weight']);
        $stmt->bindParam(':dimensions', $data['dimensions']);
        $stmt->bindParam(':tags', json_encode($data['tags'] ?? []));
        $stmt->bindParam(':is_featured', $data['is_featured'] ?? false);
        $stmt->bindParam(':is_digital', $data['is_digital'] ?? false);
        $stmt->bindParam(':download_url', $data['download_url']);
        $stmt->bindParam(':seo_title', $data['seo_title']);
        $stmt->bindParam(':seo_description', $data['seo_description']);
        $stmt->bindParam(':seo_keywords', $data['seo_keywords']);

        if ($stmt->execute()) {
            $productId = $this->conn->lastInsertId();
            
            // Create inventory record
            $this->createInventory($productId, $data['sku'], $data['stock_quantity'] ?? 0);
            
            // Handle product categories
            if (!empty($data['categories'])) {
                $this->addProductCategories($productId, $data['categories']);
            }
            
            return $productId;
        }
        
        return false;
    }

    private function generateSlug($name) {
        $slug = strtolower(trim(preg_replace('/[^A-Za-z0-9-]+/', '-', $name), '-'));
        $originalSlug = $slug;
        $counter = 1;
        
        while ($this->slugExists($slug)) {
            $slug = $originalSlug . '-' . $counter;
            $counter++;
        }
        
        return $slug;
    }

    private function slugExists($slug) {
        $query = "SELECT COUNT(*) as count FROM " . $this->table . " WHERE slug = :slug";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':slug', $slug);
        $stmt->execute();
        
        $result = $stmt->fetch();
        return $result['count'] > 0;
    }

    private function createInventory($productId, $sku, $quantity) {
        $query = "INSERT INTO inventory (product_id, sku, stock_quantity) VALUES (:product_id, :sku, :quantity)";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':product_id', $productId);
        $stmt->bindParam(':sku', $sku);
        $stmt->bindParam(':quantity', $quantity);
        
        return $stmt->execute();
    }

    private function addProductCategories($productId, $categories) {
        foreach ($categories as $categoryId) {
            $query = "INSERT INTO product_categories (product_id, category_id) VALUES (:product_id, :category_id)";
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(':product_id', $productId);
            $stmt->bindParam(':category_id', $categoryId);
            $stmt->execute();
        }
    }

    public function getAll($filters = [], $page = 1, $limit = 20) {
        $offset = ($page - 1) * $limit;
        $where = [];
        $params = [];
        
        if (!empty($filters['category_id'])) {
            $where[] = "p.category_id = :category_id";
            $params[':category_id'] = $filters['category_id'];
        }
        
        if (!empty($filters['is_featured'])) {
            $where[] = "p.is_featured = :is_featured";
            $params[':is_featured'] = $filters['is_featured'];
        }
        
        if (!empty($filters['search'])) {
            $where[] = "MATCH(p.name, p.short_description) AGAINST(:search IN NATURAL LANGUAGE MODE)";
            $params[':search'] = $filters['search'];
        }
        
        $whereClause = !empty($where) ? "WHERE " . implode(' AND ', $where) : "";
        
        $query = "SELECT p.*, i.stock_quantity, i.is_in_stock, c.name as category_name
                  FROM products p
                  LEFT JOIN inventory i ON p.id = i.product_id
                  LEFT JOIN categories c ON p.category_id = c.id
                  $whereClause
                  ORDER BY p.created_at DESC
                  LIMIT :limit OFFSET :offset";
        
        $stmt = $this->conn->prepare($query);
        
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();
        
        return $stmt->fetchAll();
    }

    public function getById($id) {
        $query = "SELECT p.*, i.stock_quantity, i.is_in_stock, c.name as category_name
                  FROM products p
                  LEFT JOIN inventory i ON p.id = i.product_id
                  LEFT JOIN categories c ON p.category_id = c.id
                  WHERE p.id = :id";
        
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':id', $id);
        $stmt->execute();
        
        $product = $stmt->fetch();
        
        if ($product) {
            // Get variants
            $product['variants'] = $this->getVariants($id);
            // Get categories
            $product['categories'] = $this->getProductCategories($id);
        }
        
        return $product;
    }

    public function getVariants($productId) {
        $query = "SELECT * FROM product_variants WHERE product_id = :product_id AND is_active = 1";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':product_id', $productId);
        $stmt->execute();
        
        return $stmt->fetchAll();
    }

    public function getProductCategories($productId) {
        $query = "SELECT c.id, c.name FROM product_categories pc
                  JOIN categories c ON pc.category_id = c.id
                  WHERE pc.product_id = :product_id";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':product_id', $productId);
        $stmt->execute();
        
        return $stmt->fetchAll();
    }

    public function update($id, $data) {
        $fields = [];
        $params = [':id' => $id];
        
        foreach ($data as $key => $value) {
            if ($key !== 'id') {
                if ($key === 'tags' && is_array($value)) {
                    $value = json_encode($value);
                }
                $fields[] = "$key = :$key";
                $params[":$key"] = $value;
            }
        }
        
        if (empty($fields)) return false;
        
        $query = "UPDATE " . $this->table . " SET " . implode(', ', $fields) . " WHERE id = :id";
        $stmt = $this->conn->prepare($query);
        
        return $stmt->execute($params);
    }

    public function updateInventory($productId, $quantity) {
        $query = "UPDATE inventory SET stock_quantity = :quantity WHERE product_id = :product_id";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':quantity', $quantity);
        $stmt->bindParam(':product_id', $productId);
        
        return $stmt->execute();
    }

    public function delete($id) {
        $query = "UPDATE " . $this->table . " SET is_active = 0 WHERE id = :id";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':id', $id);
        
        return $stmt->execute();
    }
}