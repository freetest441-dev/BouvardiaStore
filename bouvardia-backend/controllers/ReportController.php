<?php

require_once __DIR__ . '/../models/Report.php';
require_once __DIR__ . '/../models/Order.php';

class ReportController {
    private $reportModel;
    private $orderModel;
    private $db;

    public function __construct($db) {
        $this->db = $db;
        $this->reportModel = new Report($db);
        $this->orderModel = new Order($db);
    }

    public function getDashboardStats() {
        $stats = $this->reportModel->getDashboardStats();
        
        return [
            'dashboard' => $stats
        ];
    }

    public function getSalesReport($request) {
        // Validate date parameters
        $startDate = $request['start_date'] ?? date('Y-m-01'); // First day of current month
        $endDate = $request['end_date'] ?? date('Y-m-d'); // Today
        
        if (!$this->validateDate($startDate) || !$this->validateDate($endDate)) {
            http_response_code(400);
            return ['error' => 'Invalid date format. Use YYYY-MM-DD'];
        }
        
        if ($startDate > $endDate) {
            http_response_code(400);
            return ['error' => 'Start date cannot be after end date'];
        }

        $salesData = $this->reportModel->getSalesReport($startDate, $endDate);
        
        // Calculate summary
        $summary = $this->calculateSalesSummary($salesData);
        
        return [
            'report' => [
                'period' => [
                    'start_date' => $startDate,
                    'end_date' => $endDate
                ],
                'data' => $salesData,
                'summary' => $summary
            ]
        ];
    }

    private function calculateSalesSummary($salesData) {
        $summary = [
            'total_orders' => 0,
            'total_revenue' => 0,
            'total_customers' => 0,
            'total_items_sold' => 0,
            'avg_order_value' => 0
        ];
        
        foreach ($salesData as $day) {
            $summary['total_orders'] += $day['order_count'];
            $summary['total_revenue'] += $day['total_revenue'];
            $summary['total_customers'] += $day['customer_count'];
            $summary['total_items_sold'] += $day['total_items_sold'];
        }
        
        if ($summary['total_orders'] > 0) {
            $summary['avg_order_value'] = $summary['total_revenue'] / $summary['total_orders'];
        }
        
        return $summary;
    }

    public function getProductPerformance($request) {
        $startDate = $request['start_date'] ?? date('Y-m-01');
        $endDate = $request['end_date'] ?? date('Y-m-d');
        $limit = $request['limit'] ?? 10;
        
        if (!$this->validateDate($startDate) || !$this->validateDate($endDate)) {
            http_response_code(400);
            return ['error' => 'Invalid date format. Use YYYY-MM-DD'];
        }

        $products = $this->reportModel->getProductPerformance($startDate, $endDate, $limit);
        
        return [
            'report' => [
                'period' => [
                    'start_date' => $startDate,
                    'end_date' => $endDate
                ],
                'top_products' => $products
            ]
        ];
    }

    public function getCustomerReport($request) {
        $startDate = $request['start_date'] ?? date('Y-m-01');
        $endDate = $request['end_date'] ?? date('Y-m-d');
        
        if (!$this->validateDate($startDate) || !$this->validateDate($endDate)) {
            http_response_code(400);
            return ['error' => 'Invalid date format. Use YYYY-MM-DD'];
        }

        $customers = $this->reportModel->getCustomerReport($startDate, $endDate);
        
        // Calculate customer segments
        $segments = $this->segmentCustomers($customers);
        
        return [
            'report' => [
                'period' => [
                    'start_date' => $startDate,
                    'end_date' => $endDate
                ],
                'customers' => $customers,
                'segments' => $segments
            ]
        ];
    }

    private function segmentCustomers($customers) {
        $segments = [
            'vip' => ['count' => 0, 'total_spent' => 0],
            'regular' => ['count' => 0, 'total_spent' => 0],
            'new' => ['count' => 0, 'total_spent' => 0]
        ];
        
        foreach ($customers as $customer) {
            if ($customer['total_spent'] > 1000) {
                $segments['vip']['count']++;
                $segments['vip']['total_spent'] += $customer['total_spent'];
            } elseif ($customer['order_count'] > 3) {
                $segments['regular']['count']++;
                $segments['regular']['total_spent'] += $customer['total_spent'];
            } else {
                $segments['new']['count']++;
                $segments['new']['total_spent'] += $customer['total_spent'];
            }
        }
        
        return $segments;
    }

    public function getInventoryReport() {
        $inventory = $this->reportModel->getInventoryReport();
        
        // Categorize by stock status
        $categories = [
            'out_of_stock' => [],
            'low_stock' => [],
            'in_stock' => []
        ];
        
        foreach ($inventory as $item) {
            if ($item['stock_quantity'] === 0) {
                $categories['out_of_stock'][] = $item;
            } elseif ($item['stock_quantity'] <= 10) { // Low stock threshold
                $categories['low_stock'][] = $item;
            } else {
                $categories['in_stock'][] = $item;
            }
        }
        
        // Calculate summary
        $summary = [
            'total_products' => count($inventory),
            'out_of_stock' => count($categories['out_of_stock']),
            'low_stock' => count($categories['low_stock']),
            'in_stock' => count($categories['in_stock'])
        ];
        
        return [
            'inventory_report' => [
                'summary' => $summary,
                'categories' => $categories
            ]
        ];
    }

    public function getOrderAnalytics($request) {
        $period = $request['period'] ?? 'month'; // day, week, month, year
        
        $validPeriods = ['day', 'week', 'month', 'year'];
        if (!in_array($period, $validPeriods)) {
            http_response_code(400);
            return ['error' => 'Invalid period. Use: day, week, month, year'];
        }
        
        $stats = $this->orderModel->getStats($period);
        
        // Calculate trends
        $trends = $this->calculateTrends($stats);
        
        return [
            'analytics' => [
                'period' => $period,
                'stats' => $stats,
                'trends' => $trends
            ]
        ];
    }

    private function calculateTrends($stats) {
        if (count($stats) < 2) {
            return ['message' => 'Insufficient data for trend analysis'];
        }
        
        $current = $stats[0];
        $previous = $stats[1];
        
        $trends = [
            'revenue_trend' => $this->calculatePercentageChange($current['revenue'], $previous['revenue']),
            'order_count_trend' => $this->calculatePercentageChange($current['order_count'], $previous['order_count']),
            'avg_order_value_trend' => $this->calculatePercentageChange($current['avg_order_value'], $previous['avg_order_value'])
        ];
        
        return $trends;
    }

    private function calculatePercentageChange($current, $previous) {
        if ($previous == 0) {
            return $current > 0 ? 100 : 0;
        }
        
        return (($current - $previous) / $previous) * 100;
    }

    public function getRevenueReport($request) {
        $groupBy = $request['group_by'] ?? 'day'; // day, week, month, year
        $startDate = $request['start_date'] ?? date('Y-m-01');
        $endDate = $request['end_date'] ?? date('Y-m-d');
        
        $validGroups = ['day', 'week', 'month', 'year'];
        if (!in_array($groupBy, $validGroups)) {
            http_response_code(400);
            return ['error' => 'Invalid group_by. Use: day, week, month, year'];
        }
        
        $dateFormat = $this->getDateFormat($groupBy);
        
        $query = "SELECT 
                  DATE_FORMAT(o.created_at, '$dateFormat') as period,
                  SUM(o.total_amount) as revenue,
                  COUNT(DISTINCT o.id) as order_count,
                  COUNT(DISTINCT o.customer_email) as customer_count,
                  AVG(o.total_amount) as avg_order_value
                  FROM orders o
                  WHERE o.order_status NOT IN ('cancelled', 'refunded')
                  AND DATE(o.created_at) BETWEEN :start_date AND :end_date
                  GROUP BY period
                  ORDER BY period DESC";
        
        $stmt = $this->db->prepare($query);
        $stmt->bindParam(':start_date', $startDate);
        $stmt->bindParam(':end_date', $endDate);
        $stmt->execute();
        
        $revenueData = $stmt->fetchAll();
        
        // Calculate growth
        $growth = $this->calculateRevenueGrowth($revenueData);
        
        return [
            'revenue_report' => [
                'period' => [
                    'start_date' => $startDate,
                    'end_date' => $endDate,
                    'group_by' => $groupBy
                ],
                'data' => $revenueData,
                'growth' => $growth
            ]
        ];
    }

    private function getDateFormat($groupBy) {
        switch ($groupBy) {
            case 'day': return '%Y-%m-%d';
            case 'week': return '%Y-%u'; // Year-Week number
            case 'month': return '%Y-%m';
            case 'year': return '%Y';
            default: return '%Y-%m-%d';
        }
    }

    private function calculateRevenueGrowth($revenueData) {
        if (count($revenueData) < 2) {
            return null;
        }
        
        $currentPeriod = $revenueData[0]['revenue'] ?? 0;
        $previousPeriod = $revenueData[1]['revenue'] ?? 0;
        
        if ($previousPeriod == 0) {
            return $currentPeriod > 0 ? 100 : 0;
        }
        
        return (($currentPeriod - $previousPeriod) / $previousPeriod) * 100;
    }

    public function exportReport($type, $request) {
        switch ($type) {
            case 'sales':
                $data = $this->getSalesReport($request);
                $filename = 'sales_report_' . date('Y-m-d') . '.csv';
                return $this->exportToCSV($data['report']['data'], $filename);
                
            case 'inventory':
                $data = $this->getInventoryReport();
                $filename = 'inventory_report_' . date('Y-m-d') . '.csv';
                return $this->exportInventoryToCSV($data['inventory_report'], $filename);
                
            case 'customers':
                $data = $this->getCustomerReport($request);
                $filename = 'customer_report_' . date('Y-m-d') . '.csv';
                return $this->exportToCSV($data['report']['customers'], $filename);
                
            default:
                http_response_code(400);
                return ['error' => 'Invalid report type'];
        }
    }

    private function exportToCSV($data, $filename) {
        if (empty($data)) {
            http_response_code(404);
            return ['error' => 'No data to export'];
        }
        
        // Set headers for CSV download
        header('Content-Type: text/csv');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        
        $output = fopen('php://output', 'w');
        
        // Add headers
        if (!empty($data)) {
            fputcsv($output, array_keys($data[0]));
        }
        
        // Add data
        foreach ($data as $row) {
            fputcsv($output, $row);
        }
        
        fclose($output);
        exit;
    }

    private function exportInventoryToCSV($inventoryData, $filename) {
        $data = [];
        
        // Flatten the inventory data
        foreach ($inventoryData['categories'] as $category => $items) {
            foreach ($items as $item) {
                $item['stock_category'] = $category;
                $data[] = $item;
            }
        }
        
        return $this->exportToCSV($data, $filename);
    }

    private function validateDate($date) {
        $d = DateTime::createFromFormat('Y-m-d', $date);
        return $d && $d->format('Y-m-d') === $date;
    }

    public function getRealTimeStats() {
        // Get stats for the last 24 hours
        $query = "SELECT 
                  HOUR(created_at) as hour,
                  COUNT(*) as order_count,
                  SUM(total_amount) as revenue
                  FROM orders
                  WHERE created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
                  AND order_status NOT IN ('cancelled', 'refunded')
                  GROUP BY HOUR(created_at)
                  ORDER BY hour";
        
        $stmt = $this->db->prepare($query);
        $stmt->execute();
        $hourlyStats = $stmt->fetchAll();
        
        // Get top selling products today
        $query = "SELECT 
                  p.name,
                  SUM(oi.quantity) as units_sold
                  FROM order_items oi
                  JOIN products p ON oi.product_id = p.id
                  JOIN orders o ON oi.order_id = o.id
                  WHERE DATE(o.created_at) = CURDATE()
                  AND o.order_status NOT IN ('cancelled', 'refunded')
                  GROUP BY p.id, p.name
                  ORDER BY units_sold DESC
                  LIMIT 5";
        
        $stmt = $this->db->prepare($query);
        $stmt->execute();
        $topProducts = $stmt->fetchAll();
        
        // Get conversion rate (orders / visitors)
        // Note: In a real app, you'd have a visitors table
        $conversionRate = $this->estimateConversionRate();
        
        return [
            'realtime_stats' => [
                'hourly_stats' => $hourlyStats,
                'top_products_today' => $topProducts,
                'estimated_conversion_rate' => $conversionRate . '%'
            ]
        ];
    }

    private function estimateConversionRate() {
        // This is a simplified estimation
        // In production, you'd track actual visitors
        
        $query = "SELECT COUNT(*) as today_orders FROM orders 
                  WHERE DATE(created_at) = CURDATE()
                  AND order_status NOT IN ('cancelled', 'refunded')";
        
        $stmt = $this->db->prepare($query);
        $stmt->execute();
        $orders = $stmt->fetch()['today_orders'];
        
        // Estimate 100 visitors per order (adjust based on your business)
        $estimatedVisitors = $orders * 100;
        
        if ($estimatedVisitors > 0) {
            return round(($orders / $estimatedVisitors) * 100, 2);
        }
        
        return 0;
    }
}