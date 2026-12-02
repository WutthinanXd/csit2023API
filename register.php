<?php
/*
 * CSIT Family - Register API (XAMPP & Flutter Web Compatible)
 */

// --------------------------------------------------
// 1. CORS and JSON response
// --------------------------------------------------
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, GET, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Accept, Authorization, X-Requested-With");
header("Content-Type: application/json; charset=utf-8");

ini_set("display_errors", "0");
ini_set("log_errors", "1");
error_reporting(E_ALL & ~E_NOTICE);

function responseJson($status, $message, $data = array())
{
    if (!is_array($data)) {
        $data = array();
    }
    $response = array(
        "status" => $status,
        "message" => $message
    );
    $response = array_merge($response, $data);
    echo json_encode($response);
    exit;
}

// จัดการ Preflight Request (OPTIONS) ของ Browser
if (isset($_SERVER["REQUEST_METHOD"]) && $_SERVER["REQUEST_METHOD"] == "OPTIONS") {
    http_response_code(200);
    exit();
}

if (!isset($_SERVER["REQUEST_METHOD"]) || $_SERVER["REQUEST_METHOD"] != "POST") {
    responseJson("error", "Invalid request method");
}

// --------------------------------------------------
// 2. Load database connection
// --------------------------------------------------
require_once(dirname(__FILE__) . "/db_conn.php");

if (!isset($conn) || !$conn) {
    responseJson("error", "Database connection failed");
}

if (!mysqli_query($conn, "SET NAMES utf8")) {
    error_log("CSIT Register: SET NAMES utf8 failed: " . mysqli_error($conn));
    responseJson("error", "ไม่สามารถตั้งค่าการเชื่อมต่อฐานข้อมูลได้");
}

// --------------------------------------------------
// 3. Server secret and password hashing functions
// --------------------------------------------------
$serverSecret = "174dec889eadc80fcb18151b4ee942770bf7c82fa35dcab0da8b123b9a1f5b3f";

function createUserSalt($userid, $secret)
{
    if (!function_exists("hash_hmac")) {
        return false;
    }
    return hash_hmac("sha256", "csit2023-user-salt:" . $userid, $secret);
}

function createPasswordHash($password, $salt, $iterations)
{
    if (!function_exists("hash_hmac") || $iterations < 1) {
        return false;
    }
    $u = pack("H*", hash_hmac("sha256", $salt . pack("N", 1), $password));
    $result = $u;
    for ($i = 1; $i < $iterations; $i++) {
        $u = pack("H*", hash_hmac("sha256", $u, $password));
        $result = $result ^ $u;
    }
    return bin2hex($result);
}

// --------------------------------------------------
// 4. Read submitted form fields
// --------------------------------------------------
$first_name  = isset($_POST["first_name"]) ? trim($_POST["first_name"]) : "";
$last_name   = isset($_POST["last_name"]) ? trim($_POST["last_name"]) : "";
$user_status = isset($_POST["user_status"]) ? trim($_POST["user_status"]) : "";
$email       = isset($_POST["email"]) ? strtolower(trim($_POST["email"])) : "";
$password    = isset($_POST["password"]) ? $_POST["password"] : "";

// --------------------------------------------------
// 5. Validate submitted fields
// --------------------------------------------------
if ($first_name == "" || $last_name == "" || $user_status == "" || $email == "" || $password == "") {
    responseJson("error", "กรุณากรอกข้อมูลให้ครบถ้วน");
}

$nameLength = preg_match_all("/./us", $first_name, $matches1);
$lastNameLength = preg_match_all("/./us", $last_name, $matches2);

if ($nameLength === false || $lastNameLength === false) {
    responseJson("error", "รูปแบบชื่อหรือนามสกุลไม่ถูกต้อง");
}

if ($nameLength > 30 || $lastNameLength > 30) {
    responseJson("error", "ชื่อหรือนามสกุลยาวเกิน 30 ตัวอักษร");
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    responseJson("error", "รูปแบบ Email ไม่ถูกต้อง");
}

if (strlen($email) > 30) {
    responseJson("error", "Email ต้องไม่เกิน 30 ตัวอักษร");
}

if (strlen($password) < 8) {
    responseJson("error", "Password ต้องมีอย่างน้อย 8 ตัวอักษร");
}

if (!function_exists("hash_hmac")) {
    responseJson("error", "PHP ยังไม่รองรับ hash_hmac กรุณาตรวจสอบ Hash Extension");
}

// --------------------------------------------------
// 6. Map user type
// --------------------------------------------------
$statusMap = array(
    "นักศึกษา" => 1,
    "อาจารย์" => 2
);

if (!isset($statusMap[$user_status])) {
    responseJson("error", "ประเภทผู้ใช้งานไม่ถูกต้อง");
}

$typeuser = $statusMap[$user_status];

// --------------------------------------------------
// 7. Check duplicate email
// --------------------------------------------------
$sqlCheck = "SELECT userid FROM users WHERE email = ? LIMIT 1";
$stmtCheck = mysqli_prepare($conn, $sqlCheck);

if (!$stmtCheck) {
    error_log("CSIT Register: prepare duplicate-email query failed: " . mysqli_error($conn));
    responseJson("error", "ไม่สามารถตรวจสอบอีเมลได้: " . mysqli_error($conn));
}

mysqli_stmt_bind_param($stmtCheck, "s", $email);

if (!mysqli_stmt_execute($stmtCheck)) {
    error_log("CSIT Register: execute duplicate-email query failed: " . mysqli_stmt_error($stmtCheck));
    mysqli_stmt_close($stmtCheck);
    responseJson("error", "ไม่สามารถตรวจสอบอีเมลได้");
}

mysqli_stmt_store_result($stmtCheck);

if (mysqli_stmt_num_rows($stmtCheck) > 0) {
    mysqli_stmt_close($stmtCheck);
    responseJson("error", "Email นี้มีผู้ใช้งานแล้ว");
}

mysqli_stmt_close($stmtCheck);

// --------------------------------------------------
// 8. Generate four-digit userid
// --------------------------------------------------
$sqlMax = "SELECT MAX(CAST(userid AS UNSIGNED)) FROM users";
$resultMax = mysqli_query($conn, $sqlMax);

if (!$resultMax) {
    error_log("CSIT Register: userid query failed: " . mysqli_error($conn));
    responseJson("error", "ไม่สามารถสร้างรหัสสมาชิกได้");
}

$rowMax = mysqli_fetch_row($resultMax);
$nextNumber = 1;

if (isset($rowMax[0]) && $rowMax[0] !== NULL && $rowMax[0] !== "") {
    $nextNumber = intval($rowMax[0]) + 1;
}

mysqli_free_result($resultMax);

if ($nextNumber > 9999) {
    responseJson("error", "รหัสสมาชิกเต็มแล้ว");
}

$userid = sprintf("%04d", $nextNumber);

// --------------------------------------------------
// 9. Derive per-user salt and hash password
// --------------------------------------------------
$salt = createUserSalt($userid, $serverSecret);

if ($salt === false) {
    responseJson("error", "ไม่สามารถสร้างค่า Salt ได้");
}

$iterations = 10000;
$passwordHash = createPasswordHash($password, $salt, $iterations);

if ($passwordHash === false) {
    responseJson("error", "ไม่สามารถเข้ารหัสรหัสผ่านได้");
}

$storedPassword = "pbkdf2_sha256$" . $iterations . "$" . $salt . "$" . $passwordHash;

// --------------------------------------------------
// 10. Insert user record
// --------------------------------------------------
$sqlInsert = "INSERT INTO users (userid, firstname, lastname, typeuser, email, password) VALUES (?, ?, ?, ?, ?, ?)";
$stmt = mysqli_prepare($conn, $sqlInsert);

if (!$stmt) {
    error_log("CSIT Register: prepare insert failed: " . mysqli_error($conn));
    responseJson("error", "ไม่สามารถเตรียมบันทึกข้อมูลได้: " . mysqli_error($conn));
}

mysqli_stmt_bind_param($stmt, "sssiss", $userid, $first_name, $last_name, $typeuser, $email, $storedPassword);

if (mysqli_stmt_execute($stmt)) {
    mysqli_stmt_close($stmt);
    mysqli_close($conn);
    responseJson(
        "success",
        "สมัครสมาชิกเรียบร้อยแล้ว",
        array(
            "userid"    => $userid,
            "firstname" => $first_name,
            "lastname"  => $last_name,
            "typeuser"  => $typeuser,
            "email"     => $email
        )
    );
} else {
    $dbError = mysqli_stmt_error($stmt);
    error_log("CSIT Register: insert failed: " . $dbError);
    mysqli_stmt_close($stmt);
    responseJson("error", "ไม่สามารถบันทึกข้อมูลได้: " . $dbError);
}
?>
```[cite: 8, 9, 10, 11, 12, 13, 14, 15]

---

### ขั้นตอนการทดสอบ
1. เซฟไฟล์ `register.php`[cite: 8]
2. สลับไปที่หน้าเว็บ Flutter แล้วกด **Refresh หน้าเว็บ (F5)** 1 ครั้ง
3. กรอกข้อมูลสมัครสมาชิก แล้วกดปุ่ม **"ยืนยัน"** อีกครั้งได้เลยครับ[cite: 4, 19]