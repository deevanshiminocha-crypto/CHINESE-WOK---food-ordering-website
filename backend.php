<?php
/**
 * backend.php
 * Single-file PHP backend for China Wok / Foodie Delight project.
 *
 * Features:
 * - CORS + Session bootstrap
 * - DB connection using PDO
 * - Actions:
 *   - auth: signup / login / logout / me
 *   - menu: GET list
 *   - orders: POST place order / GET user orders
 *   - admin: GET all orders (admin only) / POST update order status
 *   - coupons: GET validate coupon
 *   - init: OPTIONAL - initialize database and sample data (run once)
 *
 * IMPORTANT:
 * - Update $CONFIG['db'] and $CONFIG['ALLOW_ORIGIN'] as needed
 * - Use HTTPS in production and secure session cookies
 * - Remove or protect 'init' action after use
 */

/* =========================
   Configuration - edit these
   ========================= */
$CONFIG = [
    'db' => [
        'host' => '127.0.0.1',
        'name' => 'foodiedb',
        'user' => 'root',
        'pass' => '',
        'charset' => 'utf8mb4'
    ],
    // set to your frontend origin, e.g. 'http://localhost:5500'
    'ALLOW_ORIGIN' => '*',
    // session name
    'SESSION_NAME' => 'foodie_sid'
];
/* ========================= */

// --- CORS + preflight
header("Access-Control-Allow-Origin: {$CONFIG['ALLOW_ORIGIN']}");
header('Access-Control-Allow-Credentials: true');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

// start session
session_name($CONFIG['SESSION_NAME']);
session_start();

// set JSON response header
header('Content-Type: application/json; charset=utf-8');

// PDO connection
$dsn = "mysql:host={$CONFIG['db']['host']};charset={$CONFIG['db']['charset']}";
try {
    $pdo = new PDO($dsn, $CONFIG['db']['user'], $CONFIG['db']['pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
    ]);
    // ensure database exists and use it
    $pdo->exec("CREATE DATABASE IF NOT EXISTS `{$CONFIG['db']['name']}` CHARACTER SET {$CONFIG['db']['charset']} COLLATE {$CONFIG['db']['charset']}_general_ci");
    $pdo->exec("USE `{$CONFIG['db']['name']}`");
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['error' => 'DB connection failed', 'msg' => $e->getMessage()]);
    exit;
}

/* ------------------------------
   Utility helpers
   ------------------------------ */
function jsonErr($message, $code = 400) {
    http_response_code($code);
    echo json_encode(['error' => $message]);
    exit;
}

function jsonOK($data = []) {
    echo json_encode(array_merge(['ok' => true], $data));
    exit;
}

function getJSONInput() {
    $d = file_get_contents('php://input');
    if (!$d) return [];
    $j = json_decode($d, true);
    return $j ?: [];
}

/* ------------------------------
   Router: choose action by query param "action"
   ------------------------------ */
$action = $_REQUEST['action'] ?? null;

/* ------------------------------
   ACTION: init -> create tables + sample data (run once)
   ------------------------------ */
if ($action === 'init') {
    // WARNING: keep protected in production
    try {
        $pdo->beginTransaction();

        // users
        $pdo->exec("
CREATE TABLE IF NOT EXISTS users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  email VARCHAR(255) NOT NULL UNIQUE,
  phone VARCHAR(32),
  password_hash VARCHAR(255) NOT NULL,
  is_admin TINYINT(1) DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;
        ");

        // menu_items
        $pdo->exec("
CREATE TABLE IF NOT EXISTS menu_items (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(255) NOT NULL,
  description TEXT,
  image_url VARCHAR(1000),
  price_half DECIMAL(8,2) DEFAULT 0,
  price_full DECIMAL(8,2) DEFAULT 0,
  calories INT DEFAULT 0,
  rating DECIMAL(2,1) DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;
        ");

        // orders
        $pdo->exec("
CREATE TABLE IF NOT EXISTS orders (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  total_amount DECIMAL(10,2) NOT NULL,
  gst DECIMAL(10,2) DEFAULT 0,
  delivery_fee DECIMAL(8,2) DEFAULT 0,
  tip DECIMAL(10,2) DEFAULT 0,
  cutlery_fee DECIMAL(8,2) DEFAULT 0,
  coupon_code VARCHAR(100),
  coupon_discount DECIMAL(10,2) DEFAULT 0,
  delivery_address JSON,
  instructions TEXT,
  status VARCHAR(50) DEFAULT 'pending',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;
        ");

        // order_items
        $pdo->exec("
CREATE TABLE IF NOT EXISTS order_items (
  id INT AUTO_INCREMENT PRIMARY KEY,
  order_id INT NOT NULL,
  name VARCHAR(255) NOT NULL,
  unit_price DECIMAL(10,2) NOT NULL,
  quantity INT NOT NULL,
  line_total DECIMAL(10,2) NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE
) ENGINE=InnoDB;
        ");

        // delivery_tracking
        $pdo->exec("
CREATE TABLE IF NOT EXISTS delivery_tracking (
  id INT AUTO_INCREMENT PRIMARY KEY,
  order_id INT NOT NULL,
  driver_lat DOUBLE,
  driver_lng DOUBLE,
  eta_minutes INT DEFAULT NULL,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE
) ENGINE=InnoDB;
        ");

        // insert sample menu items if table empty
        $cnt = $pdo->query("SELECT COUNT(*) as c FROM menu_items")->fetchColumn();
        if ($cnt == 0) {
            $stmt = $pdo->prepare("INSERT INTO menu_items (name, description, image_url, price_half, price_full, calories, rating) VALUES (?, ?, ?, ?, ?, ?, ?)");
            $items = [
                ['Wonton Soup','Light broth with wontons','https://i.pinimg.com/736x/e9/e7/eb/e9e7eb5cea75d1045c32a43faf07361c.jpg',120,200,180,4.6],
                ['Dumplings (6 pcs)','Steamed/fried dumplings','https://i.pinimg.com/1200x/db/fd/a4/dbfda4943873fad8d84b595282db2bca.jpg',140,240,220,4.8],
                ['Hakka Noodles','Stir-fried noodles','https://i.pinimg.com/1200x/c5/8f/d1/c58fd12b65ef692f88fc641a42eabc6c.jpg',130,200,350,4.7]
            ];
            foreach ($items as $it) $stmt->execute($it);
        }

        // create an admin user if not exists (password: admin123)
        $adminEmail = 'admin@foodie.local'
        $exists = $pdo->prepare("SELECT id FROM users WHERE email = ?");
        $exists->execute([$adminEmail]);
        if (!$exists->fetch()) {
            $hash = password_hash('admin123', PASSWORD_DEFAULT);
            $pdo->prepare("INSERT INTO users (name,email,phone,password_hash,is_admin) VALUES (?,?,?,?,1)")->execute(['Admin','admin@foodie.local','0000000000',$hash]);
        }

        $pdo->commit();
        jsonOK(['msg' => 'Initialization complete']);
    } catch (Exception $e) {
        $pdo->rollBack();
        jsonErr('Init failed: ' . $e->getMessage(), 500);
    }
}

/* ------------------------------
   AUTH ROUTES: action=auth
   Methods:
     - POST action=auth&do=signup
     - POST action=auth&do=login
     - POST action=auth&do=logout
     - GET  action=auth&do=me
   ------------------------------ */
if ($action === 'auth') {
    $do = $_REQUEST['do'] ?? null;

    if ($do === 'signup' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $data = getJSONInput();
        $name = trim($data['name'] ?? '');
        $email = trim($data['email'] ?? '');
        $phone = trim($data['phone'] ?? '');
        $password = $data['password'] ?? '';

        if (!$name || !$email || !$password) jsonErr('Missing fields', 400);

        // check exist
        $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
        $stmt->execute([$email]);
        if ($stmt->fetch()) jsonErr('Email already registered', 409);

        $hash = password_hash($password, PASSWORD_DEFAULT);
        $stmt = $pdo->prepare("INSERT INTO users (name, email, phone, password_hash) VALUES (?, ?, ?, ?)");
        $stmt->execute([$name, $email, $phone, $hash]);

        $_SESSION['user_id'] = $pdo->lastInsertId();
        $_SESSION['name'] = $name;
        $_SESSION['is_admin'] = 0;

        jsonOK(['user' => ['id' => $_SESSION['user_id'], 'name' => $name]]);
    }

    if ($do === 'login' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $data = getJSONInput();
        $email = trim($data['email'] ?? '');
        $password = $data['password'] ?? '';

        if (!$email || !$password) jsonErr('Missing fields', 400);

        $stmt = $pdo->prepare("SELECT id, name, password_hash, is_admin FROM users WHERE email = ?");
        $stmt->execute([$email]);
        $user = $stmt->fetch();
        if (!$user || !password_verify($password, $user['password_hash'])) jsonErr('Invalid credentials', 401);

        $_SESSION['user_id'] = $user['id'];
        $_SESSION['name'] = $user['name'];
        $_SESSION['is_admin'] = (int)$user['is_admin'];

        jsonOK(['user' => ['id' => $user['id'], 'name' => $user['name'], 'is_admin' => (int)$user['is_admin']]]);
    }

    if ($do === 'logout' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        session_unset();
        session_destroy();
        setcookie(session_name(), '', time() - 3600, '/');
        jsonOK(['msg' => 'Logged out']);
    }

    if ($do === 'me' && $_SERVER['REQUEST_METHOD'] === 'GET') {
        if (isset($_SESSION['user_id'])) {
            jsonOK(['user' => ['id' => $_SESSION['user_id'], 'name' => $_SESSION['name'], 'is_admin' => (int)($_SESSION['is_admin'] ?? 0)]]);
        } else {
            jsonOK(['user' => null]);
        }
    }

    jsonErr('Auth: unknown operation', 400);
}

/* ------------------------------
   MENU: action=menu (GET)
   ------------------------------ */
if ($action === 'menu') {
    if ($_SERVER['REQUEST_METHOD'] !== 'GET') jsonErr('Method not allowed', 405);
    $stmt = $pdo->query("SELECT id, name, description, image_url, price_half, price_full, calories, rating FROM menu_items ORDER BY id");
    $items = $stmt->fetchAll();
    echo json_encode(['items' => $items]);
    exit;
}

/* ------------------------------
   COUPONS: action=coupons&code=FOOD10 (GET)
   (simple server-side validation)
   ------------------------------ */
if ($action === 'coupons') {
    $code = strtoupper(trim($_GET['code'] ?? ''));
    $coupons = [
        'FOOD10' => ['type'=>'pct','value'=>10],
        'FLAT50' => ['type'=>'flat','value'=>50,'min'=>300]
    ];
    if (!$code || !isset($coupons[$code])) {
        echo json_encode(['valid' => false]);
        exit;
    }
    echo json_encode(['valid' => true, 'coupon' => $coupons[$code]]);
    exit;
}

/* ------------------------------
   ORDERS: action=orders
   - POST: place order (auth required)
   - GET: list user's orders (auth required)
   ------------------------------ */
if ($action === 'orders') {
    if (!isset($_SESSION['user_id'])) jsonErr('Not authenticated', 401);

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $data = getJSONInput();
        if (!isset($data['items']) || !is_array($data['items']) || empty($data['items'])) jsonErr('Invalid items', 400);

        // expected summary keys: subtotal, delivery, gst, tip, cutlery, coupon, couponDisc, total
        $summary = $data['summary'] ?? [];
        $address = $data['address'] ?? null;
        $instructions = $data['instructions'] ?? '';

        try {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare("INSERT INTO orders (user_id, total_amount, gst, delivery_fee, tip, cutlery_fee, coupon_code, coupon_discount, delivery_address, instructions, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([
                $_SESSION['user_id'],
                $summary['total'] ?? 0,
                $summary['gst'] ?? 0,
                $summary['delivery'] ?? 0,
                $summary['tip'] ?? 0,
                $summary['cutlery'] ?? 0,
                $summary['coupon'] ?? null,
                $summary['couponDisc'] ?? 0,
                json_encode($address),
                $instructions,
                'pending'
            ]);
            $orderId = $pdo->lastInsertId();

            $itemStmt = $pdo->prepare("INSERT INTO order_items (order_id, name, unit_price, quantity, line_total) VALUES (?, ?, ?, ?, ?)");
            foreach ($data['items'] as $it) {
                $name = $it['item'] ?? ($it['name'] ?? 'Item');
                $price = floatval($it['price'] ?? 0);
                $qty = intval($it['qty'] ?? 1);
                $line = $price * $qty;
                $itemStmt->execute([$orderId, $name, $price, $qty, $line]);
            }

            // create initial tracking row (optional)
            $pdo->prepare("INSERT INTO delivery_tracking (order_id, driver_lat, driver_lng, eta_minutes) VALUES (?, NULL, NULL, NULL)")->execute([$orderId]);

            $pdo->commit();
            jsonOK(['order_id' => $orderId]);
        } catch (Exception $e) {
            $pdo->rollBack();
            jsonErr('Order placement failed', 500);
        }
    }

    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $stmt = $pdo->prepare("SELECT * FROM orders WHERE user_id = ? ORDER BY created_at DESC");
        $stmt->execute([$_SESSION['user_id']]);
        $orders = $stmt->fetchAll();
        foreach ($orders as &$o) {
            $itStmt = $pdo->prepare("SELECT name, unit_price, quantity, line_total FROM order_items WHERE order_id = ?");
            $itStmt->execute([$o['id']]);
            $o['items'] = $itStmt->fetchAll();
            $o['delivery_address'] = json_decode($o['delivery_address'], true);
        }
        echo json_encode(['orders' => $orders]);
        exit;
    }

    jsonErr('Orders: method not allowed', 405);
}

/* ------------------------------
   ADMIN: action=admin
   - GET: list all orders (admin only)
   - POST: update order status {order_id, status}
   ------------------------------ */
if ($action === 'admin') {
    if (!isset($_SESSION['user_id']) || !($_SESSION['is_admin'] ?? 0)) jsonErr('Admin only', 403);

    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $stmt = $pdo->query("SELECT o.*, u.name as customer_name, u.email as customer_email FROM orders o JOIN users u ON o.user_id = u.id ORDER BY o.created_at DESC");
        $orders = $stmt->fetchAll();
        foreach ($orders as &$o) {
            $itStmt = $pdo->prepare("SELECT name, unit_price, quantity, line_total FROM order_items WHERE order_id = ?");
            $itStmt->execute([$o['id']]);
            $o['items'] = $itStmt->fetchAll();
            $o['delivery_address'] = json_decode($o['delivery_address'], true);
        }
        echo json_encode(['orders' => $orders]);
        exit;
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $data = getJSONInput();
        if (!isset($data['order_id']) || !isset($data['status'])) jsonErr('Missing fields', 400);

        $stmt = $pdo->prepare("UPDATE orders SET status = ? WHERE id = ?");
        $stmt->execute([$data['status'], $data['order_id']]);
        jsonOK();
    }

    jsonErr('Admin: method not allowed', 405);
}

/* ------------------------------
   DELIVERY TRACKING: action=track
   - GET: /backend.php?action=track&order_id=123  -> returns latest driver location & eta
   - POST: admin/delivery can update driver coords {order_id, lat, lng, eta}
   ------------------------------ */
if ($action === 'track') {
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $orderId = intval($_GET['order_id'] ?? 0);
        if (!$orderId) jsonErr('Missing order_id', 400);
        $stmt = $pdo->prepare("SELECT * FROM delivery_tracking WHERE order_id = ? ORDER BY updated_at DESC LIMIT 1");
        $stmt->execute([$orderId]);
        $tr = $stmt->fetch();
        if (!$tr) echo json_encode(['tracking' => null]);
        else echo json_encode(['tracking' => $tr]);
        exit;
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        // update tracking (admin/delivery)
        $data = getJSONInput();
        if (!isset($data['order_id'])) jsonErr('Missing order_id', 400);
        $orderId = intval($data['order_id']);
        $lat = isset($data['lat']) ? floatval($data['lat']) : null;
        $lng = isset($data['lng']) ? floatval($data['lng']) : null;
        $eta = isset($data['eta']) ? intval($data['eta']) : null;

        // upsert: insert new row
        $stmt = $pdo->prepare("INSERT INTO delivery_tracking (order_id, driver_lat, driver_lng, eta_minutes) VALUES (?, ?, ?, ?)");
        $stmt->execute([$orderId, $lat, $lng, $eta]);
        jsonOK();
    }
}

/* ------------------------------
   If no matching route
   ------------------------------ */
jsonErr('Unknown action', 400);
