<?php
// ============================================
// SPICE BLAZE - PHP BACKEND API
// File: api.php
// ============================================

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

// ---- DATABASE CONFIG ----
define('DB_HOST', 'localhost');
define('DB_USER', 'root');          // Change to your MySQL user
define('DB_PASS', '');              // Change to your MySQL password
define('DB_NAME', 'spiceblaze_db');
define('SITE_NAME', 'Spice Blaze');
define('WHATSAPP_NUMBER', '94771234567'); // Change to your WhatsApp number

// ---- DB CONNECTION ----
function getDB() {
    static $pdo = null;
    if ($pdo === null) {
        try {
            $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4";
            $pdo = new PDO($dsn, DB_USER, DB_PASS, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
            ]);
        } catch (PDOException $e) {
            respond(500, ['error' => 'Database connection failed: ' . $e->getMessage()]);
        }
    }
    return $pdo;
}

function respond($code, $data) {
    http_response_code($code);
    echo json_encode($data);
    exit();
}

function generateOrderId() {
    $prefix = 'SB';
    $date = date('ymd');
    $rand = strtoupper(substr(md5(uniqid(rand(), true)), 0, 4));
    return $prefix . $date . $rand;
}

function getAuthUser() {
    $headers = getallheaders();
    $token = null;
    if (isset($headers['Authorization'])) {
        $token = str_replace('Bearer ', '', $headers['Authorization']);
    }
    if (!$token) return null;
    $db = getDB();
    $stmt = $db->prepare("SELECT u.* FROM users u JOIN sessions s ON u.id = s.user_id WHERE s.token = ? AND s.expires_at > NOW()");
    $stmt->execute([$token]);
    return $stmt->fetch();
}

// ---- ROUTER ----
$action = $_GET['action'] ?? '';
$method = $_SERVER['REQUEST_METHOD'];
$body   = json_decode(file_get_contents('php://input'), true) ?? [];

switch ($action) {

    // =====================
    // AUTH: REGISTER
    // =====================
    case 'register':
        if ($method !== 'POST') respond(405, ['error' => 'Method not allowed']);
        $name  = trim($body['name'] ?? '');
        $email = trim($body['email'] ?? '');
        $phone = trim($body['phone'] ?? '');
        $pass  = $body['password'] ?? '';
        if (!$name || !$email || !$pass) respond(400, ['error' => 'Name, email and password are required']);
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) respond(400, ['error' => 'Invalid email address']);
        if (strlen($pass) < 6) respond(400, ['error' => 'Password must be at least 6 characters']);
        $db = getDB();
        $stmt = $db->prepare("SELECT id FROM users WHERE email = ?");
        $stmt->execute([$email]);
        if ($stmt->fetch()) respond(409, ['error' => 'Email already registered']);
        $hash = password_hash($pass, PASSWORD_BCRYPT, ['cost' => 12]);
        $stmt = $db->prepare("INSERT INTO users (name, email, phone, password_hash, role) VALUES (?, ?, ?, ?, 'customer')");
        $stmt->execute([$name, $email, $phone, $hash]);
        $userId = $db->lastInsertId();
        $token = bin2hex(random_bytes(32));
        $expires = date('Y-m-d H:i:s', strtotime('+30 days'));
        $db->prepare("INSERT INTO sessions (user_id, token, expires_at) VALUES (?, ?, ?)")->execute([$userId, $token, $expires]);
        respond(201, ['success' => true, 'token' => $token, 'user' => ['id' => $userId, 'name' => $name, 'email' => $email, 'role' => 'customer']]);
        break;

    // =====================
    // AUTH: LOGIN
    // =====================
    case 'login':
        if ($method !== 'POST') respond(405, ['error' => 'Method not allowed']);
        $email = trim($body['email'] ?? '');
        $pass  = $body['password'] ?? '';
        if (!$email || !$pass) respond(400, ['error' => 'Email and password required']);
        $db = getDB();
        $stmt = $db->prepare("SELECT * FROM users WHERE email = ?");
        $stmt->execute([$email]);
        $user = $stmt->fetch();
        if (!$user || !password_verify($pass, $user['password_hash'])) {
            respond(401, ['error' => 'Invalid email or password']);
        }
        $token = bin2hex(random_bytes(32));
        $expires = date('Y-m-d H:i:s', strtotime('+30 days'));
        $db->prepare("INSERT INTO sessions (user_id, token, expires_at) VALUES (?, ?, ?)")->execute([$user['id'], $token, $expires]);
        respond(200, ['success' => true, 'token' => $token, 'user' => ['id' => $user['id'], 'name' => $user['name'], 'email' => $user['email'], 'role' => $user['role']]]);
        break;

    // =====================
    // AUTH: LOGOUT
    // =====================
    case 'logout':
        $user = getAuthUser();
        if (!$user) respond(401, ['error' => 'Not authenticated']);
        $headers = getallheaders();
        $token = str_replace('Bearer ', '', $headers['Authorization'] ?? '');
        getDB()->prepare("DELETE FROM sessions WHERE token = ?")->execute([$token]);
        respond(200, ['success' => true]);
        break;

    // =====================
    // PRODUCTS: LIST
    // =====================
    case 'get_products':
        $db = getDB();
        $stmt = $db->query("SELECT * FROM products WHERE is_active = 1 ORDER BY id");
        respond(200, ['products' => $stmt->fetchAll()]);
        break;

    // =====================
    // PRODUCTS: UPDATE (Admin)
    // =====================
    case 'update_product':
        $user = getAuthUser();
        if (!$user || $user['role'] !== 'admin') respond(403, ['error' => 'Admin only']);
        $id    = intval($body['id'] ?? 0);
        $price = floatval($body['price'] ?? 0);
        $stock = intval($body['stock_qty'] ?? 0);
        $active = intval($body['is_active'] ?? 1);
        $db = getDB();
        $db->prepare("UPDATE products SET price=?, stock_qty=?, is_active=? WHERE id=?")->execute([$price, $stock, $active, $id]);
        respond(200, ['success' => true]);
        break;

    // =====================
    // ORDERS: CREATE
    // =====================
    case 'create_order':
        if ($method !== 'POST') respond(405, ['error' => 'Method not allowed']);
        $name    = trim($body['customer_name'] ?? '');
        $email   = trim($body['customer_email'] ?? '');
        $phone   = trim($body['customer_phone'] ?? '');
        $address = trim($body['customer_address'] ?? '');
        $items   = $body['items'] ?? [];
        $notes   = trim($body['notes'] ?? '');
        if (!$name || !$phone || empty($items)) respond(400, ['error' => 'Customer name, phone and items are required']);
        $db = getDB();
        // Generate unique order ID
        do {
            $orderId = generateOrderId();
            $stmt = $db->prepare("SELECT id FROM orders WHERE order_id = ?");
            $stmt->execute([$orderId]);
        } while ($stmt->fetch());

        $subtotal = 0;
        $lineItems = [];
        foreach ($items as $item) {
            $pid = intval($item['product_id']);
            $qty = intval($item['quantity']);
            $stmt = $db->prepare("SELECT * FROM products WHERE id = ? AND is_active = 1");
            $stmt->execute([$pid]);
            $prod = $stmt->fetch();
            if (!$prod) continue;
            $lineTotal = $prod['price'] * $qty;
            $subtotal += $lineTotal;
            $lineItems[] = ['order_id' => $orderId, 'product_id' => $pid, 'product_name' => $prod['name'], 'quantity' => $qty, 'unit_price' => $prod['price'], 'line_total' => $lineTotal];
        }
        $deliveryFee = $subtotal >= 1500 ? 0 : 200;
        $total = $subtotal + $deliveryFee;
        $userId = null;
        $authUser = getAuthUser();
        if ($authUser) $userId = $authUser['id'];
        $db->prepare("INSERT INTO orders (order_id, user_id, customer_name, customer_email, customer_phone, customer_address, subtotal, delivery_fee, total, notes) VALUES (?,?,?,?,?,?,?,?,?,?)")
           ->execute([$orderId, $userId, $name, $email, $phone, $address, $subtotal, $deliveryFee, $total, $notes]);
        $stmt = $db->prepare("INSERT INTO order_items (order_id, product_id, product_name, quantity, unit_price, line_total) VALUES (?,?,?,?,?,?)");
        foreach ($lineItems as $li) {
            $stmt->execute([$li['order_id'], $li['product_id'], $li['product_name'], $li['quantity'], $li['unit_price'], $li['line_total']]);
        }
        // Build WhatsApp message
        $waMsg = "🌶️ *New Order - " . SITE_NAME . "*\n";
        $waMsg .= "━━━━━━━━━━━━━━━━━━━\n";
        $waMsg .= "📦 Order ID: *$orderId*\n";
        $waMsg .= "👤 Name: $name\n";
        $waMsg .= "📞 Phone: $phone\n";
        $waMsg .= "📍 Address: $address\n";
        $waMsg .= "━━━━━━━━━━━━━━━━━━━\n";
        foreach ($lineItems as $li) {
            $waMsg .= "• {$li['product_name']} x{$li['quantity']} = LKR " . number_format($li['line_total'], 2) . "\n";
        }
        $waMsg .= "━━━━━━━━━━━━━━━━━━━\n";
        $waMsg .= "Subtotal: LKR " . number_format($subtotal, 2) . "\n";
        $waMsg .= "Delivery: LKR " . number_format($deliveryFee, 2) . "\n";
        $waMsg .= "💰 *Total: LKR " . number_format($total, 2) . "*\n";
        if ($notes) $waMsg .= "📝 Notes: $notes\n";
        $waUrl = "https://wa.me/" . WHATSAPP_NUMBER . "?text=" . urlencode($waMsg);
        respond(201, ['success' => true, 'order_id' => $orderId, 'total' => $total, 'subtotal' => $subtotal, 'delivery_fee' => $deliveryFee, 'items' => $lineItems, 'whatsapp_url' => $waUrl]);
        break;

    // =====================
    // ORDERS: GET ONE
    // =====================
    case 'get_order':
        $orderId = $_GET['order_id'] ?? '';
        if (!$orderId) respond(400, ['error' => 'Order ID required']);
        $db = getDB();
        $stmt = $db->prepare("SELECT * FROM orders WHERE order_id = ?");
        $stmt->execute([$orderId]);
        $order = $stmt->fetch();
        if (!$order) respond(404, ['error' => 'Order not found']);
        $stmt = $db->prepare("SELECT * FROM order_items WHERE order_id = ?");
        $stmt->execute([$orderId]);
        $order['items'] = $stmt->fetchAll();
        respond(200, ['order' => $order]);
        break;

    // =====================
    // ORDERS: LIST ALL (Admin)
    // =====================
    case 'get_orders':
        $user = getAuthUser();
        if (!$user || $user['role'] !== 'admin') respond(403, ['error' => 'Admin only']);
        $db = getDB();
        $stmt = $db->query("SELECT o.*, COUNT(oi.id) as item_count FROM orders o LEFT JOIN order_items oi ON o.order_id = oi.order_id GROUP BY o.id ORDER BY o.created_at DESC");
        respond(200, ['orders' => $stmt->fetchAll()]);
        break;

    // =====================
    // ORDERS: MY ORDERS (Customer)
    // =====================
    case 'my_orders':
        $user = getAuthUser();
        if (!$user) respond(401, ['error' => 'Not authenticated']);
        $db = getDB();
        $stmt = $db->prepare("SELECT * FROM orders WHERE user_id = ? ORDER BY created_at DESC");
        $stmt->execute([$user['id']]);
        $orders = $stmt->fetchAll();
        foreach ($orders as &$o) {
            $s2 = $db->prepare("SELECT * FROM order_items WHERE order_id = ?");
            $s2->execute([$o['order_id']]);
            $o['items'] = $s2->fetchAll();
        }
        respond(200, ['orders' => $orders]);
        break;

    // =====================
    // ORDERS: UPDATE STATUS & PACKED QTY (Admin)
    // =====================
    case 'update_order':
        $user = getAuthUser();
        if (!$user || $user['role'] !== 'admin') respond(403, ['error' => 'Admin only']);
        $orderId = $body['order_id'] ?? '';
        $status  = $body['status'] ?? null;
        $db = getDB();
        if ($status) {
            $db->prepare("UPDATE orders SET status=? WHERE order_id=?")->execute([$status, $orderId]);
        }
        // Update packed qty per item
        if (!empty($body['packed_items'])) {
            foreach ($body['packed_items'] as $itemId => $packedQty) {
                $db->prepare("UPDATE order_items SET packed_qty=? WHERE id=? AND order_id=?")->execute([intval($packedQty), intval($itemId), $orderId]);
            }
        }
        respond(200, ['success' => true]);
        break;

    // =====================
    // REVIEWS: SUBMIT
    // =====================
    case 'submit_review':
        if ($method !== 'POST') respond(405, ['error' => 'Method not allowed']);
        $name    = trim($body['customer_name'] ?? '');
        $email   = trim($body['customer_email'] ?? '');
        $rating  = intval($body['rating'] ?? 0);
        $title   = trim($body['title'] ?? '');
        $text    = trim($body['review_text'] ?? '');
        $orderId = trim($body['order_id'] ?? '') ?: null;
        if (!$name || !$rating || !$text) respond(400, ['error' => 'Name, rating and review text required']);
        if ($rating < 1 || $rating > 5) respond(400, ['error' => 'Rating must be 1-5']);
        $db = getDB();
        $userId = null;
        $authUser = getAuthUser();
        if ($authUser) $userId = $authUser['id'];
        $db->prepare("INSERT INTO reviews (user_id, order_id, customer_name, customer_email, rating, title, review_text, is_approved) VALUES (?,?,?,?,?,?,?,0)")
           ->execute([$userId, $orderId, $name, $email, $rating, $title, $text]);
        respond(201, ['success' => true, 'message' => 'Review submitted for approval']);
        break;

    // =====================
    // REVIEWS: GET APPROVED
    // =====================
    case 'get_reviews':
        $db = getDB();
        $stmt = $db->query("SELECT id, customer_name, rating, title, review_text, created_at FROM reviews WHERE is_approved = 1 AND is_visible = 1 ORDER BY created_at DESC");
        respond(200, ['reviews' => $stmt->fetchAll()]);
        break;

    // =====================
    // REVIEWS: ALL (Admin)
    // =====================
    case 'admin_reviews':
        $user = getAuthUser();
        if (!$user || $user['role'] !== 'admin') respond(403, ['error' => 'Admin only']);
        $db = getDB();
        $stmt = $db->query("SELECT * FROM reviews ORDER BY created_at DESC");
        respond(200, ['reviews' => $stmt->fetchAll()]);
        break;

    // =====================
    // REVIEWS: APPROVE/HIDE (Admin)
    // =====================
    case 'update_review':
        $user = getAuthUser();
        if (!$user || $user['role'] !== 'admin') respond(403, ['error' => 'Admin only']);
        $id       = intval($body['id'] ?? 0);
        $approved = intval($body['is_approved'] ?? 0);
        $visible  = intval($body['is_visible'] ?? 1);
        getDB()->prepare("UPDATE reviews SET is_approved=?, is_visible=? WHERE id=?")->execute([$approved, $visible, $id]);
        respond(200, ['success' => true]);
        break;

    // =====================
    // ADMIN: DASHBOARD STATS
    // =====================
    case 'admin_stats':
        $user = getAuthUser();
        if (!$user || $user['role'] !== 'admin') respond(403, ['error' => 'Admin only']);
        $db = getDB();
        $stats = [];
        $stats['total_orders']    = $db->query("SELECT COUNT(*) FROM orders")->fetchColumn();
        $stats['total_revenue']   = $db->query("SELECT COALESCE(SUM(total),0) FROM orders WHERE status != 'cancelled'")->fetchColumn();
        $stats['pending_orders']  = $db->query("SELECT COUNT(*) FROM orders WHERE status = 'pending'")->fetchColumn();
        $stats['total_customers'] = $db->query("SELECT COUNT(*) FROM users WHERE role = 'customer'")->fetchColumn();
        $stats['total_reviews']   = $db->query("SELECT COUNT(*) FROM reviews")->fetchColumn();
        $stats['pending_reviews'] = $db->query("SELECT COUNT(*) FROM reviews WHERE is_approved = 0")->fetchColumn();
        // Recent orders
        $stmt = $db->query("SELECT order_id, customer_name, total, status, created_at FROM orders ORDER BY created_at DESC LIMIT 10");
        $stats['recent_orders'] = $stmt->fetchAll();
        respond(200, ['stats' => $stats]);
        break;

    // =====================
    // AUTH: ME
    // =====================
    case 'me':
        $user = getAuthUser();
        if (!$user) respond(401, ['error' => 'Not authenticated']);
        respond(200, ['user' => ['id' => $user['id'], 'name' => $user['name'], 'email' => $user['email'], 'phone' => $user['phone'], 'role' => $user['role']]]);
        break;

    default:
        respond(404, ['error' => 'Action not found']);
}
?>
