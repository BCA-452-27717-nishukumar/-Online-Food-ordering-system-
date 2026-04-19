<?php
// 1. Silent Debugging: Errors record honge par JSON ko kharab nahi karenge
error_reporting(E_ALL); 
ini_set('display_errors', 0); 

// 2. Session aur Headers
session_start();
include 'db.php';
header('Content-Type: application/json');

// 3. Data Extraction
$input = json_decode(file_get_contents('php://input'), true);
$action = $_GET['action'] ?? '';

switch ($action) {

    case 'check_auth':
        echo json_encode([
            "isLoggedIn" => isset($_SESSION['user_id']),
            "user" => $_SESSION['user_data'] ?? null
        ]);
        break;

    case 'register':
        $name = $conn->real_escape_string($input['name']);
        $email = $conn->real_escape_string($input['email']);
        $pass = password_hash($input['password'], PASSWORD_DEFAULT);
        $sql = "INSERT INTO users (name, email, password) VALUES ('$name', '$email', '$pass')";
        if ($conn->query($sql)) {
            echo json_encode(["status" => "success", "message" => "Registration Successful"]);
        } else {
            echo json_encode(["status" => "error", "message" => "Email already exists"]);
        }
        break;

    case 'login':
        $email = $conn->real_escape_string($input['email']);
        $res = $conn->query("SELECT * FROM users WHERE email='$email'");
        $user = $res->fetch_assoc();
        if ($user && password_verify($input['password'], $user['password'])) {
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['user_role'] = $user['role'] ?? 'user';
            $_SESSION['user_data'] = ["name" => $user['name'], "email" => $user['email'], "role" => $_SESSION['user_role']];
            echo json_encode(["status" => "success", "user" => $_SESSION['user_data']]);
        } else {
            echo json_encode(["status" => "error", "message" => "Invalid Email or Password"]);
        }
        break;

    case 'forgot_password':
        $email = $conn->real_escape_string($input['email']);
        $res = $conn->query("SELECT id FROM users WHERE email='$email'");
        if ($res->num_rows > 0) {
            $token = rand(100000, 999999);
            $conn->query("UPDATE users SET reset_token='$token' WHERE email='$email'");
            echo json_encode(["status" => "success", "token" => $token]);
        } else {
            echo json_encode(["status" => "error", "message" => "Email not found"]);
        }
        break;

    case 'reset_password':
        $email = $conn->real_escape_string($input['email']);
        $token = $conn->real_escape_string($input['token']);
        $new_pass = password_hash($input['password'], PASSWORD_DEFAULT);
        $res = $conn->query("SELECT id FROM users WHERE email='$email' AND reset_token='$token'");
        if ($res->num_rows > 0) {
            $conn->query("UPDATE users SET password='$new_pass', reset_token=NULL WHERE email='$email'");
            echo json_encode(["status" => "success", "message" => "Password updated!"]);
        } else {
            echo json_encode(["status" => "error", "message" => "Invalid Token"]);
        }
        break;

    case 'recover_email':
        $name = $conn->real_escape_string($input['name']);
        $res = $conn->query("SELECT email FROM users WHERE name = '$name' LIMIT 1");
        if ($user = $res->fetch_assoc()) {
            echo json_encode(["status" => "success", "email" => $user['email']]);
        } else {
            echo json_encode(["status" => "error", "message" => "No account found"]);
        }
        break;

    case 'get_menu':
        $res = $conn->query("SELECT * FROM products ORDER BY id DESC");
        echo json_encode($res->fetch_all(MYSQLI_ASSOC));
        break;

    case 'add_to_cart':
        if (!isset($_SESSION['user_id'])) {
            echo json_encode(["status" => "error", "message" => "Login First!"]);
            exit;
        }
        $uid = $_SESSION['user_id'];
        $pid = $input['product_id'] ?? 0; 
        $check = $conn->query("SELECT id FROM cart WHERE user_id = $uid AND product_id = $pid");
        if ($check->num_rows > 0) {
            echo json_encode(["status" => "success", "message" => "Already in cart!"]);
        } else {
            $sql = "INSERT INTO cart (user_id, product_id) VALUES ($uid, $pid)";
            if ($conn->query($sql)) {
                echo json_encode(["status" => "success", "message" => "Added!"]);
            }
        }
        break;

    case 'get_cart':
        if (!isset($_SESSION['user_id'])) { echo json_encode([]); exit; }
        $uid = $_SESSION['user_id'];
        $res = $conn->query("SELECT p.name, p.price, c.id FROM cart c JOIN products p ON c.product_id = p.id WHERE c.user_id = $uid");
        echo json_encode($res->fetch_all(MYSQLI_ASSOC));
        break;

    // --- UPDATED PLACE ORDER WITH DELIVERY DATE ---
    case 'place_order':
    if (!isset($_SESSION['user_id'])) { echo json_encode(["status" => "error", "message" => "Login First!"]); exit; }

    // 1. Timezone fix karein (India ke liye)
    date_default_timezone_set('Asia/Kolkata');

    $uid = $_SESSION['user_id'];
    $method = $input['payment_method'] ?? 'COD';
    
    // Frontend se payment_id (Razorpay ID) uthayein
    $pay_id = $input['payment_id'] ?? 'Pending'; 
    if($method == "COD") { $pay_id = "COD_Pending"; } else { $pay_id = "Paid: " . $pay_id; }

    $res = $conn->query("SELECT p.name, p.price FROM cart c JOIN products p ON c.product_id = p.id WHERE c.user_id = $uid");
    $items = $res->fetch_all(MYSQLI_ASSOC);

    if (count($items) > 0) {
        $total = array_sum(array_column($items, 'price'));
        $details = $conn->real_escape_string(json_encode($items));
        
        // 2. Delivery date current time se 30 min aage
        $delivery_date = date('Y-m-d H:i:s', strtotime('+2 minutes'));

        // 3. Query mein payment_status ko update karein
        $sql = "INSERT INTO orders (user_id, order_details, total_amount, payment_method, payment_status, delivery_date) 
                VALUES ($uid, '$details', $total, '$method', '$pay_id', '$delivery_date')";
        
        if ($conn->query($sql)) {
            $conn->query("DELETE FROM cart WHERE user_id = $uid");
            echo json_encode([
                "status" => "success", 
                "total" => $total, 
                "items" => $items,
                "message" => "Order Placed Successfully!"
            ]);
        } else {
            echo json_encode(["status" => "error", "message" => $conn->error]);
        }
    }
    break;

    case 'get_orders':
        if (!isset($_SESSION['user_id'])) { echo json_encode([]); exit; }
        $uid = $_SESSION['user_id'];
        $res = $conn->query("SELECT * FROM orders WHERE user_id = $uid ORDER BY order_date DESC");
        echo json_encode($res->fetch_all(MYSQLI_ASSOC));
        break;

    case 'admin_get_orders':
        $res = $conn->query("SELECT o.*, u.name as user_name FROM orders o JOIN users u ON o.user_id = u.id ORDER BY o.order_date DESC");
        echo json_encode($res->fetch_all(MYSQLI_ASSOC));
        break;

    case 'admin_add_product':
        if (isset($_FILES['image'])) {
            $folder = 'img';
            if (!file_exists($folder)) mkdir($folder, 0777, true);
            $file = $_FILES['image'];
            $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            $new_name = time() . "_" . rand(1000, 9999) . "." . $ext;
            $upload_path = $folder . "/" . $new_name;

            if (move_uploaded_file($file['tmp_name'], $upload_path)) {
                $name = $conn->real_escape_string($_POST['name']);
                $price = $conn->real_escape_string($_POST['price']);
                $sql = "INSERT INTO products (name, price, image_url) VALUES ('$name', '$price', '$upload_path')";
                if ($conn->query($sql)) echo json_encode(["status" => "success", "message" => "Added!"]);
            }
        }
        break;

    case 'admin_delete_product':
        $pid = $input['product_id'] ?? 0;
        if($conn->query("DELETE FROM products WHERE id = $pid")) {
            echo json_encode(["status" => "success", "message" => "Deleted!"]);
        }
        break;

    case 'logout':
        session_destroy();
        echo json_encode(["status" => "success"]);
        break;

    default:
        echo json_encode(["status" => "error", "message" => "Invalid Action"]);
}
?>
