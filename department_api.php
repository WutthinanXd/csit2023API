<?php
header("Content-Type: application/json; charset=utf-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");
if ($_SERVER["REQUEST_METHOD"] == "OPTIONS") {
    exit;
}
if ($_SERVER["REQUEST_METHOD"] != "GET") {
    http_response_code(405);
    echo json_encode(array(
        "status" => "error",
        "message" => "Method not allowed"
    ));
    exit;
}
require_once(dirname(__FILE__) . "/db_conn.php");
mysqli_query($conn, "SET NAMES utf8");
$sql = "SELECT depart_id, depart_name
FROM departments
ORDER BY depart_id ASC";
$result = mysqli_query($conn, $sql);
if (!$result) {
    http_response_code(500);
    echo json_encode(array(

        "status" => "error",
        "message" => "ไม่สามารถอ่านข้อมูลสาขาวิชาได้"
    ));
    mysqli_close($conn);
    exit;
}
$departments = array();
while ($row = mysqli_fetch_assoc($result)) {
    $departments[] = $row;
}
echo json_encode(array(
    "status" => "success",
    "total" => count($departments),
    "departments" => $departments
));
mysqli_free_result($result);
mysqli_close($conn);
