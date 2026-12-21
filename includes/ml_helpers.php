<?php
/**
 * Smart Recommendations, Demand Analytics & Material Query Helpers
 */

require_once __DIR__ . '/../config/database.php';

function find_python_bin(): string {
    $candidates = [
        'C:\\Users\\Admin\\AppData\\Local\\Python\\pythoncore-3.15-64\\python.exe',
        'C:\\Users\\Admin\\AppData\\Local\\Python\\bin\\python.exe',
        'python',
        'py',
    ];
    foreach ($candidates as $cand) {
        if ($cand === 'python' || $cand === 'py') {
            return $cand;
        }
        if (is_file($cand)) {
            return $cand;
        }
    }
    return 'python';
}

function fetch_materials_list(array $filters = [], ?int $currentUserId = null, int $limit = 24, int $offset = 0): array {
    $where = ["m.status = 'Available'"];
    $params = [];

    if (!empty($filters['q'])) {
        $where[] = '(m.title LIKE ? OR m.description LIKE ? OR c.name LIKE ?)';
        $term = '%' . $filters['q'] . '%';
        $params[] = $term;
        $params[] = $term;
        $params[] = $term;
    }
    if (!empty($filters['category_id'])) {
        $where[] = 'm.category_id = ?';
        $params[] = (int)$filters['category_id'];
    }
    if (!empty($filters['condition'])) {
        $where[] = 'm.material_condition = ?';
        $params[] = $filters['condition'];
    }
    if (!empty($filters['city'])) {
        $where[] = '(m.city LIKE ? OR m.location_address LIKE ?)';
        $cityTerm = '%' . $filters['city'] . '%';
        $params[] = $cityTerm;
        $params[] = $cityTerm;
    }
    if (isset($filters['min_price']) && $filters['min_price'] !== '') {
        $where[] = 'm.expected_price >= ?';
        $params[] = (float)$filters['min_price'];
    }
    if (isset($filters['max_price']) && $filters['max_price'] !== '') {
        $where[] = 'm.expected_price <= ?';
        $params[] = (float)$filters['max_price'];
    }
    if (isset($filters['min_qty']) && $filters['min_qty'] !== '') {
        $where[] = 'm.available_stock >= ?';
        $params[] = (float)$filters['min_qty'];
    }

    $distSelect = 'NULL AS distance_km';
    $having = '';
    if (!empty($filters['lat']) && !empty($filters['lng'])) {
        $lat = (float)$filters['lat'];
        $lng = (float)$filters['lng'];
        $distSelect = "(6371 * acos(LEAST(1, cos(radians({$lat})) * cos(radians(m.latitude)) * cos(radians(m.longitude) - radians({$lng})) + sin(radians({$lat})) * sin(radians(m.latitude))))) AS distance_km";
        if (!empty($filters['radius_km'])) {
            $where[] = 'm.latitude IS NOT NULL AND m.longitude IS NOT NULL';
            $having = 'HAVING distance_km <= ' . (float)$filters['radius_km'];
        }
    }

    $favSelect = $currentUserId
        ? "(SELECT COUNT(*) FROM favorites f WHERE f.material_id = m.id AND f.user_id = " . (int)$currentUserId . ") AS is_favorited"
        : "0 AS is_favorited";

    $orderBy = match ($filters['sort'] ?? 'newest') {
        'price_asc' => 'm.expected_price ASC',
        'price_desc' => 'm.expected_price DESC',
        'popular' => '(m.views_count + (SELECT COUNT(*) FROM favorites fv WHERE fv.material_id = m.id) * 5) DESC, m.created_at DESC',
        'nearest' => (!empty($filters['lat']) && !empty($filters['lng'])) ? 'distance_km ASC' : 'm.created_at DESC',
        default => 'm.created_at DESC',
    };

    $sql = "SELECT m.*, c.name AS category_name, u.full_name AS seller_name, u.seller_verified,
                   (SELECT mi.image_path FROM material_images mi WHERE mi.material_id = m.id ORDER BY mi.is_primary DESC, mi.sort_order ASC LIMIT 1) AS primary_image,
                   {$favSelect}, {$distSelect}
            FROM materials m
            INNER JOIN categories c ON c.id = m.category_id
            INNER JOIN users u ON u.id = m.seller_id
            WHERE " . implode(' AND ', $where) . "
            {$having}
            ORDER BY {$orderBy}
            LIMIT " . (int)$limit . " OFFSET " . (int)$offset;

    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

/**
 * Smart Material Recommendations based on actual user search history, favorites, views & interactions
 */
function get_smart_recommendations(int $userId, int $limit = 4): array {
    $pdo = db();
    // Gather category scores from real user signals
    $catScores = [];
    $searchTerms = [];

    // 1. Favorite categories (weight 5)
    $stmt = $pdo->prepare('SELECT m.category_id FROM favorites f INNER JOIN materials m ON m.id = f.material_id WHERE f.user_id = ?');
    $stmt->execute([$userId]);
    foreach ($stmt->fetchAll() as $r) {
        $cid = (int)$r['category_id'];
        $catScores[$cid] = ($catScores[$cid] ?? 0) + 5;
    }

    // 2. Offers / conversations (weight 4)
    $stmt = $pdo->prepare('SELECT DISTINCT m.category_id FROM conversations c INNER JOIN materials m ON m.id = c.material_id WHERE c.buyer_id = ?');
    $stmt->execute([$userId]);
    foreach ($stmt->fetchAll() as $r) {
        $cid = (int)$r['category_id'];
        $catScores[$cid] = ($catScores[$cid] ?? 0) + 4;
    }

    // 3. Views & Searches from user_activity (weight 2-3)
    $stmt = $pdo->prepare('SELECT category_id, search_query, activity_type FROM user_activity WHERE user_id = ? ORDER BY created_at DESC LIMIT 40');
    $stmt->execute([$userId]);
    foreach ($stmt->fetchAll() as $r) {
        if (!empty($r['category_id'])) {
            $cid = (int)$r['category_id'];
            $catScores[$cid] = ($catScores[$cid] ?? 0) + ($r['activity_type'] === 'search' ? 3 : 2);
        }
        if (!empty($r['search_query'])) {
            $searchTerms[] = trim($r['search_query']);
        }
    }

    $hasHistory = !empty($catScores) || !empty($searchTerms);

    if (!$hasHistory) {
        // Honest fallback when user has no history yet
        $items = fetch_materials_list(['sort' => 'popular'], $userId, $limit, 0);
        return ['personalized' => false, 'items' => $items, 'reason' => 'Trending materials across the marketplace (browse or save items to personalize).'];
    }

    arsort($catScores);
    $topCatIds = array_slice(array_keys($catScores), 0, 4);

    $conditions = ["m.status = 'Available'", "m.seller_id != ?"];
    $params = [$userId];

    $orClauses = [];
    if ($topCatIds) {
        $placeholders = implode(',', array_fill(0, count($topCatIds), '?'));
        $orClauses[] = "m.category_id IN ({$placeholders})";
        $params = array_merge($params, $topCatIds);
    }
    foreach (array_slice(array_unique($searchTerms), 0, 3) as $term) {
        $orClauses[] = 'm.title LIKE ?';
        $params[] = '%' . $term . '%';
    }
    if ($orClauses) {
        $conditions[] = '(' . implode(' OR ', $orClauses) . ')';
    }

    $sql = "SELECT m.*, c.name AS category_name, u.full_name AS seller_name, u.seller_verified,
                   (SELECT mi.image_path FROM material_images mi WHERE mi.material_id = m.id ORDER BY mi.is_primary DESC, mi.sort_order ASC LIMIT 1) AS primary_image,
                   (SELECT COUNT(*) FROM favorites f WHERE f.material_id = m.id AND f.user_id = ?) AS is_favorited
            FROM materials m
            INNER JOIN categories c ON c.id = m.category_id
            INNER JOIN users u ON u.id = m.seller_id
            WHERE " . implode(' AND ', $conditions) . "
            ORDER BY m.views_count DESC, m.created_at DESC
            LIMIT " . (int)$limit;

    array_unshift($params, $userId);
    // Re-order param for is_favorited subquery at top of SELECT
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $items = $stmt->fetchAll();

    return [
        'personalized' => true,
        'items' => $items,
        'reason' => 'Recommended from your saved categories, searches, and recent material views.'
    ];
}

/**
 * Demand Analysis strictly from actual database activity, searches, favorites, offers & listings
 */
function get_demand_analysis(): array {
    $pdo = db();

    $popularMaterials = $pdo->query(
        "SELECT m.id, m.title, m.city, m.expected_price, m.views_count, c.name AS category_name,
                (SELECT COUNT(*) FROM favorites f WHERE f.material_id = m.id) AS fav_count,
                (SELECT COUNT(*) FROM offers o WHERE o.material_id = m.id) AS offer_count
         FROM materials m
         INNER JOIN categories c ON c.id = m.category_id
         ORDER BY (m.views_count + (SELECT COUNT(*) FROM favorites f WHERE f.material_id = m.id)*5 + (SELECT COUNT(*) FROM offers o WHERE o.material_id = m.id)*8) DESC
         LIMIT 6"
    )->fetchAll();

    $highDemandCategories = $pdo->query(
        "SELECT c.id, c.name,
                COUNT(DISTINCT m.id) AS listing_count,
                COALESCE(SUM(m.views_count), 0) AS total_views,
                COUNT(DISTINCT o.id) AS total_offers,
                COUNT(DISTINCT f.id) AS total_favorites
         FROM categories c
         LEFT JOIN materials m ON m.category_id = c.id
         LEFT JOIN offers o ON o.material_id = m.id
         LEFT JOIN favorites f ON f.material_id = m.id
         GROUP BY c.id, c.name
         ORDER BY (COALESCE(SUM(m.views_count),0) + COUNT(DISTINCT o.id)*10 + COUNT(DISTINCT f.id)*5) DESC
         LIMIT 8"
    )->fetchAll();

    $frequentSearches = $pdo->query(
        "SELECT search_query, COUNT(*) AS search_count
         FROM user_activity
         WHERE activity_type = 'search' AND search_query IS NOT NULL AND search_query != ''
         GROUP BY search_query
         ORDER BY search_count DESC
         LIMIT 8"
    )->fetchAll();

    $demandLocations = $pdo->query(
        "SELECT m.city,
                COUNT(DISTINCT m.id) AS listings,
                COALESCE(SUM(m.views_count), 0) AS views,
                COUNT(DISTINCT o.id) AS offers
         FROM materials m
         LEFT JOIN offers o ON o.material_id = m.id
         GROUP BY m.city
         ORDER BY (COALESCE(SUM(m.views_count),0) + COUNT(DISTINCT o.id)*10 + COUNT(DISTINCT m.id)*3) DESC
         LIMIT 6"
    )->fetchAll();

    return [
        'popular_materials' => $popularMaterials,
        'high_demand_categories' => $highDemandCategories,
        'frequent_searches' => $frequentSearches,
        'demand_locations' => $demandLocations,
    ];
}

/**
 * Canonical sub-types / grades per construction material category (matches material_resale_prices.csv).
 */
function get_material_subtypes_map(): array {
    return [
        'Bricks' => [
            'Red Clay Wire-Cut Bricks',
            'Fly-Ash Building Bricks',
            'AAC Lightweight Concrete Blocks',
        ],
        'Cement' => [
            'OPC 53 Grade Cement (50kg Bag)',
            'PPC Construction Cement (50kg Bag)',
            'White Cement / Wall Putty (40kg Bag)',
        ],
        'Tiles' => [
            'Vitrified Floor Tiles (600x600mm)',
            'Ceramic Wall Tiles (Glossy)',
            'Natural Granite / Stone Slab Tiles',
        ],
        'Steel' => [
            'Fe-550D TMT Steel Rebars (12mm)',
            'Mild Steel I-Beam Section',
            'MS Angle & Channel Fabrication Steel',
        ],
        'Sand' => [
            'Washed M-Sand (Plastering Grade)',
            'Natural River Sand (Screened)',
            'Coarse Concreting M-Sand',
        ],
        'Gravel' => [
            '20mm Crushed Stone Aggregate',
            '12mm Blue Metal Stone Chips',
            '40mm Foundation Ballast Stone',
        ],
        'Wood' => [
            'Burma Teak Timber Plank',
            'Marine BWR Plywood Sheet (18mm)',
            'Pine Shuttering Timber Batten',
        ],
        'Pipes' => [
            'CPVC Plumbing Pipe (1.5-inch, 3m)',
            'UPVC SWR Drainage Pipe (110mm)',
            'GI Heavy Duty Water Pipe (3m)',
        ],
        'Doors' => [
            'Solid Veneer Flush Main Door',
            'Seasoned Teak Panel Door',
            'Powder-Coated Steel Safety Door',
        ],
        'Windows' => [
            'UPVC Double-Glazed Sliding Window',
            'Aluminum 3-Track Glass Window',
            'Wooden Casement Window with Grill',
        ],
        'Electrical Materials' => [
            '2.5 sq.mm Copper Armoured Cable Coil',
            '8-Way Metal Distribution Board',
            'PVC Heavy Conduit Bundle (25mm)',
        ],
        'Plumbing Materials' => [
            'Brass & Cast Iron Gate Valve Lot',
            'Ceramic Wash Basin & Pedestal',
            'CPVC Brass Elbow & Tee Valve Pack',
        ],
        'Roofing Materials' => [
            'Galvanized Corrugated GI Sheet (10ft)',
            'Colour-Coated Profile Roofing Sheet',
            'Polycarbonate Daylight Roof Panel',
        ],
        'Other Construction Materials' => [
            'Modular Steel Scaffolding H-Frame',
            'Toughened Clear Glass Partition Panel',
            'Exterior Acrylic Primer Drum (20L)',
        ],
    ];
}

/**
 * Shared ML Resale Price Prediction helper used by both api/ai_price.php and api/ai_quality.php.
 * Runs ai/price_predictor.py against ai/dataset/material_resale_prices.csv + live MySQL records
 * and optionally logs the result to price_predictions.
 */
function run_ml_price_prediction(array $params, bool $saveRecord = true): array {
    $pdo = db();
    $categoryId = (int)($params['category_id'] ?? 0);
    if ($categoryId <= 0) {
        return ['status' => 'insufficient_data', 'message' => 'Material category is required for price prediction.'];
    }

    $catStmt = $pdo->prepare('SELECT name, default_unit FROM categories WHERE id = ? LIMIT 1');
    $catStmt->execute([$categoryId]);
    $catRow = $catStmt->fetch() ?: [];
    $categoryName = (string)($catRow['name'] ?? '');
    $defaultUnit = (string)($catRow['default_unit'] ?? 'Units');

    $refPrice = isset($params['reference_price']) && $params['reference_price'] !== '' ? (float)$params['reference_price'] : 0.0;
    $rawCond = (string)($params['material_condition'] ?? 'Good');
    $condition = in_array($rawCond, ['New', 'Good', 'Average', 'Damaged'], true) ? $rawCond : 'Good';
    $subtype = trim((string)($params['material_subtype'] ?? ''));
    $quantity = max(0.01, (float)($params['quantity'] ?? 1));
    $ageMonths = (isset($params['age_months']) && $params['age_months'] !== '' && $params['age_months'] !== null)
        ? max(0, (int)$params['age_months']) : null;
    $city = trim((string)($params['location_city'] ?? ''));
    $sellerPrice = (isset($params['seller_price']) && $params['seller_price'] !== '' && $params['seller_price'] !== null)
        ? (float)$params['seller_price'] : null;
    $userId = !empty($params['user_id']) ? (int)$params['user_id'] : null;
    $materialId = !empty($params['material_id']) ? (int)$params['material_id'] : null;

    $matRows = $pdo->query(
        "SELECT m.category_id, c.name AS category_name, m.title, m.quantity, m.expected_price, m.original_price,
                m.material_age_months AS age_months, m.material_condition AS `condition`, m.city
         FROM materials m
         LEFT JOIN categories c ON c.id = m.category_id
         WHERE m.expected_price > 0 AND m.quantity > 0"
    )->fetchAll();

    $txRows = $pdo->query(
        "SELECT m.category_id, c.name AS category_name, m.title, t.agreed_quantity AS quantity, t.total_amount AS expected_price,
                (CASE WHEN m.original_price IS NOT NULL AND m.quantity > 0 THEN m.original_price * (t.agreed_quantity / m.quantity) ELSE NULL END) AS original_price,
                m.material_age_months AS age_months, m.material_condition AS `condition`, m.city
         FROM transactions t
         INNER JOIN materials m ON m.id = t.material_id
         LEFT JOIN categories c ON c.id = m.category_id
         WHERE t.status IN ('confirmed', 'completed') AND t.total_amount > 0 AND t.agreed_quantity > 0"
    )->fetchAll();

    $trainingRows = array_merge($matRows, $txRows);
    $minSamples = (int)get_setting('ai_min_training_samples', (string)AI_MIN_TRAINING_SAMPLES);

    $payload = [
        'min_samples' => $minSamples,
        'training_rows' => $trainingRows,
        'target' => [
            'category_id' => $categoryId,
            'category_name' => $categoryName,
            'material_subtype' => $subtype !== '' ? $subtype : 'Standard',
            'reference_price' => $refPrice,
            'material_condition' => $condition,
            'quantity' => $quantity,
            'age_months' => $ageMonths,
            'location_city' => $city,
            'seller_price' => $sellerPrice,
        ],
    ];

    $python = find_python_bin();
    $script = ROOT_PATH . DIRECTORY_SEPARATOR . 'ai' . DIRECTORY_SEPARATOR . 'price_predictor.py';
    $cmd = escapeshellarg($python) . ' ' . escapeshellarg($script);

    $descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
    $proc = proc_open($cmd, $descriptors, $pipes, ROOT_PATH);
    $result = null;

    if (is_resource($proc)) {
        fwrite($pipes[0], json_encode($payload));
        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($proc);
        $result = json_decode((string)$stdout, true);
    }

    if (!is_array($result) || empty($result['status'])) {
        return ['status' => 'unavailable', 'message' => 'ML Price Predictor is currently unavailable.'];
    }

    $result['unit'] = $defaultUnit;
    $result['category_name'] = $categoryName;
    $result['condition_used'] = $condition;

    if ($saveRecord) {
        $status = ($result['status'] === 'predicted') ? 'predicted' : 'insufficient_data';
        $stmt = $pdo->prepare(
            'INSERT INTO price_predictions (user_id, material_id, category_id, reference_price, material_condition, quantity, age_months, location_city, predicted_price, min_price, max_price, seller_price, training_samples_count, model_r2_score, status, details_json)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $userId,
            $materialId,
            $categoryId,
            $refPrice,
            $condition,
            $quantity,
            $ageMonths,
            $city ?: null,
            $result['predicted_price'] ?? null,
            $result['min_price'] ?? null,
            $result['max_price'] ?? null,
            $sellerPrice,
            (int)($result['training_samples_count'] ?? count($trainingRows)),
            $result['model_r2_score'] ?? null,
            $status,
            json_encode($result),
        ]);
    }

    return $result;
}
