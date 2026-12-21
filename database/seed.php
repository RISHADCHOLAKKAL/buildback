<?php
/**
 * BuildBack Database Initializer & Seeder
 * Run via CLI: php database/seed.php
 * Or via browser once (admin/setup). Idempotent.
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

function run_schema(): void {
    $sql = file_get_contents(__DIR__ . '/schema.sql');
    $pdo = new PDO(
        sprintf('mysql:host=%s;charset=%s', DB_HOST, DB_CHARSET),
        DB_USER,
        DB_PASS,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );

    // Split statements cleanly
    $pdo->exec('CREATE DATABASE IF NOT EXISTS `' . DB_NAME . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    $pdo->exec('USE `' . DB_NAME . '`');

    $lines = explode("\n", $sql);
    $clean = [];
    foreach ($lines as $line) {
        $trimmed = trim($line);
        if ($trimmed === '' || str_starts_with($trimmed, '--')) {
            continue;
        }
        $clean[] = $line;
    }
    $statements = array_filter(array_map('trim', explode(";\n", implode("\n", $clean))));
    foreach ($statements as $stmt) {
        if ($stmt === '' || stripos($stmt, 'CREATE DATABASE') === 0 || stripos($stmt, 'USE ') === 0) {
            continue;
        }
        $pdo->exec($stmt);
    }
}

function generate_material_svg(string $filename, string $title, string $catName, string $bgHex, string $accentHex): string {
    $dir = ensure_upload_dir('materials');
    $path = $dir . DIRECTORY_SEPARATOR . $filename;
    $safeTitle = htmlspecialchars(mb_substr($title, 0, 28), ENT_QUOTES, 'UTF-8');
    $safeCat = htmlspecialchars(strtoupper($catName), ENT_QUOTES, 'UTF-8');

    $svg = <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" width="800" height="560" viewBox="0 0 800 560">
  <defs>
    <linearGradient id="g" x1="0" y1="0" x2="1" y2="1">
      <stop offset="0%" stop-color="{$bgHex}"/>
      <stop offset="100%" stop-color="#F9FAFB"/>
    </linearGradient>
  </defs>
  <rect width="800" height="560" fill="url(#g)"/>
  <circle cx="670" cy="110" r="95" fill="{$accentHex}" opacity="0.14"/>
  <circle cx="120" cy="450" r="120" fill="#6BAF5D" opacity="0.12"/>
  <g transform="translate(260,135)">
    <rect x="0" y="60" width="280" height="175" rx="22" fill="#FFFFFF" stroke="#E5E7EB" stroke-width="3"/>
    <rect x="28" y="92" width="105" height="44" rx="8" fill="{$accentHex}" opacity="0.88"/>
    <rect x="147" y="92" width="105" height="44" rx="8" fill="#6BAF5D" opacity="0.88"/>
    <rect x="28" y="148" width="150" height="44" rx="8" fill="#B57A4E" opacity="0.82"/>
    <rect x="192" y="148" width="60" height="44" rx="8" fill="#A7D8FF" opacity="0.9"/>
  </g>
  <text x="400" y="425" text-anchor="middle" font-family="Inter, Arial, sans-serif" font-size="18" font-weight="700" letter-spacing="3" fill="#6B7280">{$safeCat}</text>
  <text x="400" y="462" text-anchor="middle" font-family="Inter, Arial, sans-serif" font-size="26" font-weight="700" fill="#1F2937">{$safeTitle}</text>
</svg>
SVG;
    file_put_contents($path, $svg);
    return 'uploads/materials/' . $filename;
}

run_schema();
$pdo = db();

// 1. Seed 14 required categories
$categories = [
    ['Bricks', 'bricks', 'Clay, fly-ash, and concrete building bricks', 'brick', 'Pieces', 1],
    ['Cement', 'cement', 'OPC, PPC, and white cement bags', 'layers', 'Bags', 2],
    ['Tiles', 'tiles', 'Ceramic, vitrified, and stone floor/wall tiles', 'grid', 'Sq.Ft', 3],
    ['Steel', 'steel', 'TMT bars, structural beams, rods, and channels', 'wrench', 'Kg', 4],
    ['Sand', 'sand', 'River sand, M-sand, and plastering sand', 'mountain', 'Tons', 5],
    ['Gravel', 'gravel', 'Crushed aggregate, ballast, and stone chips', 'gem', 'Tons', 6],
    ['Wood', 'wood', 'Timber planks, plywood sheets, and shuttering wood', 'trees', 'Pieces', 7],
    ['Pipes', 'pipes', 'PVC, UPVC, GI, and HDPE plumbing/drainage pipes', 'cylinder', 'Pieces', 8],
    ['Doors', 'doors', 'Flush, teak, UPVC, and steel doors with frames', 'door', 'Units', 9],
    ['Windows', 'windows', 'UPVC, aluminum, and wooden window frames', 'window', 'Units', 10],
    ['Electrical Materials', 'electrical-materials', 'Cables, conduits, switches, and distribution boards', 'zap', 'Units', 11],
    ['Plumbing Materials', 'plumbing-materials', 'Valves, taps, tanks, fittings, and sanitaryware', 'droplet', 'Units', 12],
    ['Roofing Materials', 'roofing-materials', 'Metal sheets, polycarbonate panels, and clay roof tiles', 'home', 'Sheets', 13],
    ['Other Construction Materials', 'other-construction-materials', 'Scaffolding, glass panels, paints, and adhesives', 'package', 'Units', 14],
];

$catStmt = $pdo->prepare(
    'INSERT IGNORE INTO categories (name, slug, description, icon, default_unit, sort_order) VALUES (?, ?, ?, ?, ?, ?)'
);
foreach ($categories as $c) {
    $catStmt->execute($c);
}

// Fetch category map
$catMap = [];
foreach ($pdo->query('SELECT id, name FROM categories')->fetchAll() as $row) {
    $catMap[$row['name']] = (int)$row['id'];
}

// 2. Seed System Settings
$settings = [
    ['site_name', 'BuildBack', 'general', 'Platform display name'],
    ['currency_symbol', '₹', 'general', 'Default currency symbol'],
    ['offer_expiry_hours', '48', 'marketplace', 'Default expiration window for buyer/seller offers'],
    ['ai_min_training_samples', '15', 'ai', 'Minimum listings/transactions required to train Random Forest price predictor'],
    ['safety_notice', 'Always inspect structural integrity, moisture exposure, and batch dates on-site before finalizing payment.', 'safety', 'Marketplace buyer safety banner'],
    ['support_email', 'support@buildback.local', 'general', 'Platform support email'],
];
$setStmt = $pdo->prepare(
    'INSERT IGNORE INTO system_settings (setting_key, setting_value, setting_group, description) VALUES (?, ?, ?, ?)'
);
foreach ($settings as $s) {
    $setStmt->execute($s);
}

// 3. Seed Users if not already seeded
$existingAdmin = $pdo->query("SELECT id FROM users WHERE email = 'admin@buildback.local'")->fetchColumn();
if (!$existingAdmin) {
    $userInsert = $pdo->prepare(
        'INSERT INTO users (full_name, email, phone, password_hash, role, can_buy, can_sell, address, city, state, latitude, longitude, bio, account_status, email_verified, seller_verified, driver_verified)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );

    // Admin (Administrator only — not a buyer or seller)
    $userInsert->execute([
        'BuildBack Admin', 'admin@buildback.local', '+91 9800000001',
        password_hash('Admin@123', PASSWORD_DEFAULT), 'admin', 0, 0,
        'BuildBack HQ, Indiranagar', 'Bengaluru', 'Karnataka', 12.9716, 77.5946,
        'Platform administrator managing verifications, safety, and operations.', 'active', 1, 0, 0
    ]);

    // Seller / Buyer 1
    $userInsert->execute([
        'Arjun Infrastructure Ltd.', 'arjun@buildback.local', '+91 9845011223',
        password_hash('Builder@123', PASSWORD_DEFAULT), 'seller', 1, 1,
        'Plot 42, Whitefield Phase 2', 'Bengaluru', 'Karnataka', 12.9698, 77.7500,
        'Commercial contractor offering surplus structural steel, bricks, and tiles from completed projects.', 'active', 1, 1, 0
    ]);
    $arjunId = (int)$pdo->lastInsertId();

    // Buyer / Seller 2
    $userInsert->execute([
        'Meera EcoHomes', 'meera@buildback.local', '+91 9820144556',
        password_hash('Builder@123', PASSWORD_DEFAULT), 'buyer', 1, 1,
        'Sector 18, Wakad', 'Pune', 'Maharashtra', 18.5913, 73.7610,
        'Residential architect sourcing reclaimed wood, tiles, and doors for sustainable builds.', 'active', 1, 1, 0
    ]);
    $meeraId = (int)$pdo->lastInsertId();

    // Seller 3
    $userInsert->execute([
        'Vikram BuildMart', 'vikram@buildback.local', '+91 9811223344',
        password_hash('Builder@123', PASSWORD_DEFAULT), 'seller', 1, 1,
        'Gachibowli Industrial Corridor', 'Hyderabad', 'Telangana', 17.4401, 78.3489,
        'Verified bulk supplier of leftover cement, pipes, and roofing sheets.', 'active', 1, 1, 0
    ]);
    $vikramId = (int)$pdo->lastInsertId();

    // Driver 1
    $userInsert->execute([
        'Ramesh Transport Services', 'ramesh@buildback.local', '+91 9900112233',
        password_hash('Driver@123', PASSWORD_DEFAULT), 'driver', 0, 0,
        'Yeshwanthpur Transport Hub', 'Bengaluru', 'Karnataka', 13.0285, 77.5409,
        'Experienced heavy material carrier with tipper and mini-truck fleet.', 'active', 1, 0, 1
    ]);
    $rameshUserId = (int)$pdo->lastInsertId();

    // Driver 2
    $userInsert->execute([
        'Suresh Logistics', 'suresh@buildback.local', '+91 9765432109',
        password_hash('Driver@123', PASSWORD_DEFAULT), 'driver', 0, 0,
        'Hinjewadi Logistics Park', 'Pune', 'Maharashtra', 18.5912, 73.7389,
        'Fast pickup van & mini truck deliveries for tiles, doors, and bags.', 'active', 1, 0, 1
    ]);
    $sureshUserId = (int)$pdo->lastInsertId();

    // Seed Drivers
    $drvStmt = $pdo->prepare(
        'INSERT INTO drivers (user_id, license_number, license_expiry, vehicle_type, vehicle_registration, vehicle_capacity, vehicle_images, base_rate, service_area, availability_status, rating_avg, total_deliveries)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $drvStmt->execute([
        $rameshUserId, 'KA01-2021-889123', '2029-08-31', 'Tipper', 'KA-01-MG-4521', '6 Tons',
        json_encode([]), 1200.00, 'Bengaluru Metro & Whitefield', 'Available', 4.80, 24
    ]);
    $rameshDrvId = (int)$pdo->lastInsertId();

    $drvStmt->execute([
        $sureshUserId, 'MH12-2020-445512', '2028-11-15', 'Mini Truck', 'MH-12-PQ-7810', '2.5 Tons',
        json_encode([]), 850.00, 'Pune & Pimpri-Chinchwad', 'Available', 4.65, 16
    ]);

    // Seed 18 realistic materials for immediate Marketplace + Map + ML Random Forest training
    $materialsData = [
        [$arjunId, 'Bricks', 'Red Clay Wire-Cut Bricks (Batch of 2500)', 'Unused surplus wire-cut clay bricks from commercial boundary wall project. Dry stacked on pallets.', 2500, 'Pieces', 16500, 22500, 2, 'New', 'Whitefield Phase 2', 'Bengaluru', 'Karnataka', 12.9698, 77.7500, 1],
        [$arjunId, 'Steel', 'Fe-550D TMT Steel Rebars 12mm', 'Leftover 12mm Fe-550D TMT bars (12m length), stored under tarpaulin cover with minimal surface dust.', 850, 'Kg', 49300, 59500, 3, 'Good', 'Electronic City Phase 1', 'Bengaluru', 'Karnataka', 12.8452, 77.6602, 1],
        [$vikramId, 'Cement', 'OPC 53 Grade Cement Bags (Fresh Batch)', 'Unopened moisture-sealed 50kg bags from excess site order. Stored on elevated wooden pallets.', 60, 'Bags', 19800, 24000, 1, 'New', 'Gachibowli Corridor', 'Hyderabad', 'Telangana', 17.4401, 78.3489, 1],
        [$meeraId, 'Tiles', 'Vitrified Matte Grey Floor Tiles 600x600mm', 'Surplus boxed vitrified matte porcelain tiles from apartment lobby renovation.', 420, 'Sq.Ft', 18900, 27300, 2, 'New', 'Wakad Sector 18', 'Pune', 'Maharashtra', 18.5913, 73.7610, 1],
        [$arjunId, 'Wood', 'Reclaimed Burma Teak Timber Planks', 'Seasoned structural teak planks salvaged cleanly from heritage villa remodel. Zero termite damage.', 35, 'Pieces', 28000, 42000, 18, 'Good', 'Indiranagar 100ft Rd', 'Bengaluru', 'Karnataka', 12.9784, 77.6408, 0],
        [$vikramId, 'Pipes', 'Astral CPVC 1.5-inch Plumbing Pipes (3m)', 'Unused CPVC hot & cold water pipes with original factory markings.', 48, 'Pieces', 11520, 15800, 4, 'New', 'Madhapur Main Rd', 'Hyderabad', 'Telangana', 17.4483, 78.3915, 0],
        [$meeraId, 'Doors', 'Solid Flush Main Doors with Veneer Finish', 'Standard 7ft x 3ft engineered flush doors with minor edge scuff from storage.', 6, 'Units', 16200, 27000, 6, 'Good', 'Baner High Street', 'Pune', 'Maharashtra', 18.5590, 73.7868, 0],
        [$arjunId, 'Roofing Materials', 'Galvanized Corrugated Roofing Sheets 10ft', 'Coated GI corrugated sheets from temporary site shed. Some bolt holes near edges.', 40, 'Sheets', 14800, 24000, 10, 'Average', 'Yelahanka New Town', 'Bengaluru', 'Karnataka', 13.1007, 77.5963, 0],
        [$vikramId, 'Windows', 'UPVC Double-Glazed Sliding Window Frames', 'Three-track UPVC frames with clear toughened glass intact.', 8, 'Units', 29600, 44000, 5, 'Good', 'Kondapur', 'Hyderabad', 'Telangana', 17.4600, 78.3600, 0],
        [$arjunId, 'Sand', 'Washed M-Sand (Plastering Grade)', 'Clean leftover manufactured sand from foundation phase.', 12, 'Tons', 9600, 13200, 1, 'Good', 'Sarjapur Road', 'Bengaluru', 'Karnataka', 12.9102, 77.6745, 0],
        [$vikramId, 'Gravel', '20mm Crushed Stone Aggregate', 'Leftover 20mm blue metal aggregate suitable for concrete mix and driveways.', 15, 'Tons', 11250, 15000, 2, 'New', 'Miyapur', 'Hyderabad', 'Telangana', 17.4968, 78.3614, 0],
        [$meeraId, 'Electrical Materials', 'Finolex 2.5 sq.mm Copper Armoured Cable Rolls', 'Three unopened 90m coils + one partial 60m coil.', 4, 'Units', 9200, 12800, 3, 'New', 'Kothrud', 'Pune', 'Maharashtra', 18.5074, 73.8077, 0],
        [$arjunId, 'Plumbing Materials', 'Heavy Duty Cast Iron Gate Valves & Fittings', 'Lot of brass/cast-iron valves, slightly weathered exterior, threads clean.', 22, 'Units', 6600, 11000, 14, 'Average', 'Peenya Industrial Area', 'Bengaluru', 'Karnataka', 13.0285, 77.5197, 0],
        [$vikramId, 'Steel', 'Mild Steel I-Beam Structural Sections (6m)', 'Used temporary shoring I-beams with minor surface rust on flanges.', 1200, 'Kg', 48000, 84000, 24, 'Average', 'Banjara Hills', 'Hyderabad', 'Telangana', 17.4156, 78.4347, 0],
        [$meeraId, 'Tiles', 'Terracotta Exterior Cladding Tiles (Seconds)', 'Slightly chipped corners on ~10% of batch; ideal for rustic garden walls.', 250, 'Sq.Ft', 5500, 12500, 9, 'Damaged', 'Viman Nagar', 'Pune', 'Maharashtra', 18.5679, 73.9143, 0],
        [$arjunId, 'Bricks', 'AAC Lightweight Concrete Blocks 600x200x150mm', 'Surplus AAC blocks stored indoors, dry and chip-free.', 450, 'Pieces', 20250, 27000, 2, 'New', 'Hebbal Ring Road', 'Bengaluru', 'Karnataka', 13.0358, 77.5970, 0],
        [$vikramId, 'Other Construction Materials', 'Modular Steel Scaffolding H-Frames Set', 'Used scaffolding frames with cross-braces; structurally sound with paint wear.', 18, 'Units', 23400, 39600, 20, 'Average', 'Kukatpally', 'Hyderabad', 'Telangana', 17.4948, 78.3996, 0],
        [$meeraId, 'Wood', 'Waterproof Marine Plywood Sheets 18mm', 'Surplus 8x4ft BWR marine ply sheets from formwork.', 14, 'Pieces', 17500, 26600, 5, 'Good', 'Aundh', 'Pune', 'Maharashtra', 18.5580, 73.8075, 0],
    ];

    $matInsert = $pdo->prepare(
        'INSERT INTO materials (seller_id, category_id, title, slug, description, quantity, available_stock, unit, expected_price, original_price, material_age_months, material_condition, status, location_address, city, state, latitude, longitude, views_count, is_featured)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $imgInsert = $pdo->prepare('INSERT INTO material_images (material_id, image_path, is_primary, sort_order) VALUES (?, ?, 1, 0)');

    $palettePairs = [
        ['#F5E6D3', '#B57A4E'],
        ['#EAF4E7', '#6BAF5D'],
        ['#EBF5FF', '#A7D8FF'],
        ['#F3EFEA', '#8C6239'],
    ];

    foreach ($materialsData as $idx => $m) {
        [$sellerId, $catName, $title, $desc, $qty, $unit, $price, $origPrice, $age, $cond, $addr, $city, $state, $lat, $lng, $feat] = $m;
        $catId = $catMap[$catName];
        $slug = slugify($title) . '-' . ($idx + 101);
        $views = 18 + ($idx * 7);
        $matInsert->execute([
            $sellerId, $catId, $title, $slug, $desc, $qty, $qty, $unit,
            $price, $origPrice, $age, $cond, 'Available', $addr, $city, $state, $lat, $lng, $views, $feat
        ]);
        $matId = (int)$pdo->lastInsertId();
        $localJpg = __DIR__ . '/../uploads/materials/seed_mat_' . ($idx + 1) . '.jpg';
        if (is_file($localJpg)) {
            $imgPath = 'uploads/materials/seed_mat_' . ($idx + 1) . '.jpg';
        } else {
            $pair = $palettePairs[$idx % count($palettePairs)];
            $imgPath = generate_material_svg('seed_mat_' . $matId . '.svg', $title, $catName, $pair[0], $pair[1]);
        }
        $imgInsert->execute([$matId, $imgPath]);
    }

    // Seed 2 completed transactions & reviews for realistic analytics
    $firstMatId = (int)$pdo->query('SELECT id FROM materials ORDER BY id ASC LIMIT 1')->fetchColumn();
    $secondMatId = (int)$pdo->query('SELECT id FROM materials ORDER BY id ASC LIMIT 1 OFFSET 1')->fetchColumn();

    $txInsert = $pdo->prepare(
        'INSERT INTO transactions (transaction_code, material_id, buyer_id, seller_id, agreed_quantity, agreed_unit_price, total_amount, buyer_confirmed, seller_confirmed, status, confirmed_at, completed_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, 1, 1, ?, NOW(), NOW())'
    );
    $txInsert->execute(['TX-BB-1001', $firstMatId, $meeraId, $arjunId, 500, 6.40, 3200.00, 'completed']);
    $tx1Id = (int)$pdo->lastInsertId();
    $txInsert->execute(['TX-BB-1002', $secondMatId, $meeraId, $vikramId, 200, 56.00, 11200.00, 'completed']);

    $revInsert = $pdo->prepare(
        'INSERT INTO reviews (reviewer_id, target_user_id, review_type, transaction_id, rating, comment) VALUES (?, ?, ?, ?, ?, ?)'
    );
    $revInsert->execute([$meeraId, $arjunId, 'seller', $tx1Id, 5, 'Clean palletized bricks, exact count and smooth site pickup.']);

    create_notification(
        $arjunId,
        'welcome',
        'Welcome to BuildBack!',
        'Your seller account is verified. Manage listings or check AI resale price predictions anytime.',
        BASE_URL . '/seller/dashboard.php'
    );
}

echo "BuildBack database initialized and seeded successfully.\n";

