<?php
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Accept");
header("Content-Type: application/json; charset=utf-8");
ini_set("display_errors", "0");
ini_set("log_errors", "1");
error_reporting(E_ALL & ~E_NOTICE);
function loginResponse($status, $message, $data)
{
    if (!is_array($data)) $data = array();
    $response = array("status" => $status, "message" => $message);

    $response = array_merge($response, $data);
    echo json_encode($response);
    exit;
}
function loginCreatePasswordHash($password, $salt, $iterations)
{
    if (!function_exists("hash_hmac") || $iterations < 1) return false;
    $u = pack("H*", hash_hmac("sha256", $salt . pack("N", 1), $password));
    $result = $u;
    for ($i = 1; $i < $iterations; $i++) {
        $u = pack("H*", hash_hmac("sha256", $u, $password));
        $result = $result ^ $u;
    }
    return bin2hex($result);
}
function loginSafeEquals($known, $given)
{
    if (!is_string($known) || !is_string($given)) return false;
    $knownLength = strlen($known);
    if ($knownLength != strlen($given)) return false;
    $result = 0;
    for ($i = 0; $i < $knownLength; $i++) {
        $result = $result | (ord($known[$i]) ^ ord($given[$i]));
    }
    return ($result === 0);
}
if (isset($_SERVER["REQUEST_METHOD"]) && $_SERVER["REQUEST_METHOD"] == "OPTIONS") {
    exit;
}
if (!isset($_SERVER["REQUEST_METHOD"]) || $_SERVER["REQUEST_METHOD"] != "POST") {
    loginResponse("error", "Invalid request method", array());
}
$email = isset($_POST["email"]) ? strtolower(trim($_POST["email"])) : "";
$password = isset($_POST["password"]) ? $_POST["password"] : "";

if (function_exists("get_magic_quotes_gpc") && get_magic_quotes_gpc()) {
    $email = stripslashes($email);
    $password = stripslashes($password);
}
if ($email == "" || $password == "") {
    loginResponse("error", "กรุณากรอก Email และ Password", array());
}
if (!function_exists("hash_hmac")) {
    loginResponse("error", "Server ไม่รองรับ hash_hmac", array());
}
require_once(dirname(__FILE__) . "/db_conn.php");
if (!isset($conn) || !$conn) {
    loginResponse("error", "Database connection failed", array());
}
if (!mysqli_query($conn, "SET NAMES utf8")) {
    error_log("CSIT Login: SET NAMES utf8 failed: " . mysqli_error($conn));
    loginResponse("error", "ไม่สามารถเชื่อมต่อฐานข้อมูลได้", array());
}
/* identical to the secret */
$serverSecret = "174dec889eadc80fcb18151b4ee942770bf7c82fa35dcab0da8b123b9a1f5b3f";
$sql = "SELECT userid, firstname, lastname, email, password
FROM users WHERE email = ? LIMIT 1";
$stmt = mysqli_prepare($conn, $sql);
if (!$stmt) {
    error_log("CSIT Login: prepare failed: " . mysqli_error($conn));
    loginResponse("error", "ไม่สามารถตรวจสอบข้อมูลได้", array());
}
mysqli_stmt_bind_param($stmt, "s", $email);
if (!mysqli_stmt_execute($stmt)) {
    error_log("CSIT Login: execute failed: " . mysqli_stmt_error($stmt));
    mysqli_stmt_close($stmt);
    loginResponse("error", "ไม่สามารถตรวจสอบข้อมูลได้", array());
}
mysqli_stmt_bind_result($stmt, $userid, $firstname, $lastname, $dbEmail, $storedPassword);
$found = mysqli_stmt_fetch($stmt);
mysqli_stmt_close($stmt);
if (!$found) {
    mysqli_close($conn);
    loginResponse("not_found", "ไม่พบข้อมูล", array());
}
$parts = explode("$", $storedPassword);
if (count($parts) != 4 || $parts[0] != "pbkdf2_sha256") {
    error_log("CSIT Login: invalid password hash format for userid " . $userid);
    mysqli_close($conn);
    loginResponse("error", "รูปแบบรหัสผ่านในฐานข้อมูลไม่ถูกต้อง", array());
}
$iterations = intval($parts[1]);
$salt = $parts[2];
$storedHash = $parts[3];
if ($iterations < 1 || $iterations > 1000000 || $salt == "" || $storedHash == "") {
    mysqli_close($conn);
    loginResponse("error", "ข้อมูลรหัสผ่านในฐานข้อมูลไม่ถูกต้อง", array());
}

$expectedSalt = hash_hmac("sha256", "csit2023-user-salt:" . $userid, $serverSecret);
if (!loginSafeEquals($expectedSalt, $salt)) {
    error_log("CSIT Login: salt mismatch for userid " . $userid);
    mysqli_close($conn);
    loginResponse("error", "ไม่สามารถตรวจสอบรหัสผ่านได้", array());
}
$calculatedHash = loginCreatePasswordHash($password, $salt, $iterations);
if ($calculatedHash === false || !loginSafeEquals($storedHash, $calculatedHash)) {
    mysqli_close($conn);
    loginResponse("not_found", "ไม่พบข้อมูล", array());
}

mysqli_close($conn);
loginResponse("success", "ยินดีต้อนรับ", array(
    "userid" => $userid,
    "firstname" => $firstname,
    "lastname" => $lastname,
    "email" => $dbEmail
));
